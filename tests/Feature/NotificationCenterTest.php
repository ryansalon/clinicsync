<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Physician;
use App\Models\User;
use App\Notifications\AppointmentCancelledNotification;
use App\Notifications\AppointmentConfirmedNotification;
use App\Notifications\AppointmentRescheduledNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    private function sendTestNotification(User $user, string $message = 'Your appointment is confirmed.'): void
    {
        $user->notify(new class($message) extends Notification
        {
            public function __construct(private readonly string $message) {}

            public function via(object $notifiable): array
            {
                return ['database'];
            }

            public function toArray(object $notifiable): array
            {
                return ['type' => 'appointment_status', 'message' => $this->message];
            }
        });
    }

    public function test_guest_is_redirected_from_notification_routes(): void
    {
        $this->post('notifications/read-all')->assertRedirect(route('login'));
    }

    public function test_user_can_mark_their_own_notification_as_read(): void
    {
        $user = User::factory()->create();
        $this->sendTestNotification($user);

        $notification = $user->fresh()->notifications()->first();
        $this->assertNull($notification->read_at);

        $this->actingAs($user)
            ->post(route('notifications.read', $notification))
            ->assertRedirect();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_user_cannot_mark_someone_elses_notification_as_read(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $this->sendTestNotification($owner);

        $notification = $owner->fresh()->notifications()->first();

        $this->actingAs($intruder)
            ->post(route('notifications.read', $notification))
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_user_can_mark_all_notifications_as_read(): void
    {
        $user = User::factory()->create();
        $this->sendTestNotification($user, 'First message');
        $this->sendTestNotification($user, 'Second message');

        $this->assertSame(2, $user->fresh()->unreadNotifications()->count());

        $this->actingAs($user)
            ->post(route('notifications.read-all'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(0, $user->fresh()->unreadNotifications()->count());
    }

    public function test_in_app_database_notification_is_stored_immediately_even_with_database_queue_driver(): void
    {
        config(['queue.default' => 'database']);

        $patientUser = $this->createUserWithRole('patient', ['phone' => '09171234567']);
        $this->makePatientProfile($patientUser);
        $physician = $this->openPhysician();

        $this->actingAs($patientUser)
            ->post(route('patient.appointments.store'), [
                'physician_id' => $physician->id,
                'appointment_date' => now()->addDay()->toDateString(),
                'start_time' => '09:00',
            ])
            ->assertRedirect();

        $this->assertSame(1, $patientUser->fresh()->unreadNotifications()->count());
        $this->assertDatabaseCount('jobs', 2);
    }

    public function test_walk_in_without_real_email_or_phone_only_writes_in_app_notification(): void
    {
        config(['queue.default' => 'database']);
        Role::findOrCreate('patient', 'web');

        $receptionist = $this->createUserWithRole('receptionist');
        $physician = $this->openPhysician();

        $this->actingAs($receptionist)
            ->post(route('admin.queue.store'), [
                'patient_name' => 'Walk In Guest',
                'date_of_birth' => '2000-01-15',
                'sex' => 'male',
                'physician_id' => $physician->id,
                'appointment_date' => now()->toDateString(),
                'start_time' => '09:00',
            ])
            ->assertRedirect();

        $patient = Patient::with('user')->firstOrFail();

        $this->assertSame(1, $patient->user->unreadNotifications()->count());
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_reception_cancelling_appointment_from_queue_notifies_patient_once(): void
    {
        NotificationFacade::fake();

        [$receptionist, $patientUser, $appointment] = $this->queuedAppointment(Appointment::STATUS_CONFIRMED);

        $this->actingAs($receptionist)
            ->patch(route('admin.queue.update', $appointment), [
                'status' => Appointment::STATUS_CANCELLED,
            ])
            ->assertRedirect();

        $this->actingAs($receptionist)
            ->patch(route('admin.queue.update', $appointment), [
                'status' => Appointment::STATUS_CANCELLED,
            ])
            ->assertRedirect();

        NotificationFacade::assertSentToTimes($patientUser, AppointmentCancelledNotification::class, 1);
    }

    public function test_reception_confirming_pending_appointment_from_queue_notifies_patient_once(): void
    {
        NotificationFacade::fake();

        [$receptionist, $patientUser, $appointment] = $this->queuedAppointment(Appointment::STATUS_PENDING);

        $this->actingAs($receptionist)
            ->patch(route('admin.queue.update', $appointment), [
                'status' => Appointment::STATUS_CONFIRMED,
            ])
            ->assertRedirect();

        $this->actingAs($receptionist)
            ->patch(route('admin.queue.update', $appointment), [
                'status' => Appointment::STATUS_CONFIRMED,
            ])
            ->assertRedirect();

        NotificationFacade::assertSentToTimes($patientUser, AppointmentConfirmedNotification::class, 1);
    }

    public function test_calling_a_patient_forward_notifies_patient_with_queue_call_message(): void
    {
        [$receptionist, $patientUser, $appointment] = $this->queuedAppointment(Appointment::STATUS_PENDING);

        $this->actingAs($receptionist)
            ->patch(route('admin.queue.call', $appointment))
            ->assertRedirect();

        $notification = $patientUser->fresh()->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('Queue #1', (string) ($notification->data['message'] ?? ''));
        $this->assertStringContainsString('called', strtolower((string) ($notification->data['message'] ?? '')));
    }

    public function test_rescheduled_notification_displays_rescheduled_title_in_notification_bell(): void
    {
        [, $patientUser, $appointment] = $this->queuedAppointment(Appointment::STATUS_PENDING);

        $patientUser->notify(new AppointmentRescheduledNotification($appointment));

        $this->actingAs($patientUser)
            ->get(route('patient.dashboard'))
            ->assertOk()
            ->assertSee('Appointment rescheduled');
    }

    public function test_opening_a_notification_marks_it_read_and_redirects_to_target(): void
    {
        [, $patientUser, $appointment] = $this->queuedAppointment(Appointment::STATUS_CONFIRMED);
        $intruder = $this->createUserWithRole('patient');
        $this->makePatientProfile($intruder);

        $patientUser->notify(new AppointmentConfirmedNotification($appointment));
        $notification = $patientUser->fresh()->notifications()->firstOrFail();

        $this->assertNull($notification->read_at);

        $this->actingAs($intruder)
            ->get(route('notifications.open', $notification))
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);

        $this->actingAs($patientUser)
            ->get(route('notifications.open', $notification))
            ->assertRedirect(route('patient.appointments.show', $appointment));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    private function openPhysician(): Physician
    {
        $physician = $this->makePhysicianProfile($this->createUserWithRole('physician'));
        $this->openPhysicianSchedule($physician);

        return $physician;
    }

    /**
     * @return array{0: User, 1: User, 2: Appointment}
     */
    private function queuedAppointment(string $status): array
    {
        $receptionist = $this->createUserWithRole('receptionist');
        $patientUser = $this->createUserWithRole('patient');
        $patient = $this->makePatientProfile($patientUser);
        $physician = $this->openPhysician();

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'appointment_date' => now()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'queue_number' => 1,
            'status' => $status,
            'source' => 'online',
        ]);

        return [$receptionist, $patientUser, $appointment];
    }
}
