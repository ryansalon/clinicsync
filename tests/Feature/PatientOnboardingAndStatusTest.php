<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Encounter;
use App\Models\Patient;
use App\Models\Physician;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PatientOnboardingAndStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['administrator', 'receptionist', 'physician', 'patient'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function openPhysician(): Physician
    {
        $physicianUser = $this->createUserWithRole('physician');
        $physician = $this->makePhysicianProfile($physicianUser);
        $this->openPhysicianSchedule($physician);

        return $physician;
    }

    /**
     * @return array<string, mixed>
     */
    private function completeBasicInfoPayload(string $firstName = 'Ana', string $lastName = 'Reyes'): array
    {
        return [
            'redirect_to' => 'patient.profile',
            'first_name' => $firstName,
            'middle_name' => 'Cruz',
            'last_name' => $lastName,
            'date_of_birth' => '2003-05-14',
            'sex' => 'female',
            'phone' => '09171234599',
            'nationality' => 'Filipino',
            'civil_status' => 'single',
            'religion' => 'Roman Catholic',
            'person_type' => 'student',
            'designation_year_level' => '3rd Year',
            'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
            'department' => 'IEIT - B.S. in Information Technology (BSIT)',
            'brothers_count' => 0,
            'sisters_count' => 1,
            'last_school_attended' => 'Mambajao National High School',
            'last_school_address' => 'Balbagon, Mambajao, Camiguin',
            'blood_type' => 'O+',
            'address' => 'Balbagon, Mambajao, Camiguin',
            'emergency_contact_name' => 'Rosa Reyes',
            'emergency_contact_phone' => '09181234567',
            'emergency_contact_relationship' => 'Mother',
        ];
    }

    public function test_newly_registered_patient_must_complete_profile_before_booking(): void
    {
        $physician = $this->openPhysician();

        $this->post(route('register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana.reyes@clinicsync.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'date_of_birth' => '2003-05-14',
            'sex' => 'female',
        ])->assertRedirect(route('patient.dashboard'));

        $this->get(route('patient.dashboard'))
            ->assertOk()
            ->assertSee('Newcomer')
            ->assertSee('Complete your profile information before booking');

        $this->get(route('patient.appointments.create'))
            ->assertRedirect(route('patient.profile'))
            ->assertSessionHas('warning');

        $this->post(route('patient.appointments.store'), [
            'physician_id' => $physician->id,
            'appointment_date' => now()->addDay()->toDateString(),
            'start_time' => '09:00',
            'chief_complaint' => 'Mild fever',
        ])->assertRedirect(route('patient.profile'))
            ->assertSessionHas('warning');

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_new_patient_can_book_after_completing_basic_info_and_health_history(): void
    {
        Notification::fake();

        $physician = $this->openPhysician();

        $this->post(route('register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana.complete@clinicsync.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'date_of_birth' => '2003-05-14',
            'sex' => 'female',
        ])->assertRedirect(route('patient.dashboard'));

        // Filling only Basic Info is not enough until Health History is saved too.
        $this->patch(route('profile.update'), $this->completeBasicInfoPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('patient.profile'));

        $this->get(route('patient.appointments.create'))
            ->assertRedirect(route('patient.profile'))
            ->assertSessionHas('warning');

        // Saving Health History (even with no conditions checked) unlocks booking.
        $this->patch(route('profile.health-history.update'), [
            'medical_conditions' => [],
            'family_conditions' => [],
            'personal_social' => [],
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('patient.profile'));

        $this->get(route('patient.appointments.create'))
            ->assertOk()
            ->assertSee('Newcomer');

        $this->post(route('patient.appointments.store'), [
            'physician_id' => $physician->id,
            'appointment_date' => now()->addDay()->toDateString(),
            'start_time' => '09:00',
            'chief_complaint' => 'First clinic check-up',
        ])->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_returning_patient_can_book_directly_and_is_marked_returning(): void
    {
        Notification::fake();

        $physician = $this->openPhysician();
        $patientUser = $this->createUserWithRole('patient', ['phone' => null]);
        $patient = Patient::factory()->incompleteProfile()->create(['user_id' => $patientUser->id]);

        // Prior completed appointment makes this an existing/returning patient.
        Appointment::factory()->create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'appointment_date' => now()->subDays(5)->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'status' => Appointment::STATUS_COMPLETED,
        ]);

        $this->assertTrue($patient->fresh()->isReturning());
        $this->assertFalse($patient->fresh()->requiresProfileCompletionBeforeBooking());

        $this->actingAs($patientUser)
            ->get(route('patient.dashboard'))
            ->assertOk()
            ->assertSee('Returning');

        $this->actingAs($patientUser)
            ->get(route('patient.appointments.create'))
            ->assertOk()
            ->assertSee('Returning');

        $this->actingAs($patientUser)
            ->post(route('patient.appointments.store'), [
                'physician_id' => $physician->id,
                'appointment_date' => now()->addDay()->toDateString(),
                'start_time' => '10:00',
                'chief_complaint' => 'Follow-up consultation',
            ])->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseCount('appointments', 2);
    }

    public function test_receptionist_and_physician_views_display_newcomer_and_returning_indicators(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(9));

        $receptionist = $this->createUserWithRole('receptionist');
        $physicianUser = $this->createUserWithRole('physician');
        $physician = $this->makePhysicianProfile($physicianUser);
        $this->openPhysicianSchedule($physician);

        $newcomerUser = $this->createUserWithRole('patient', ['name' => 'Elena Cruz']);
        $newcomer = $this->makePatientProfile($newcomerUser);

        $returningUser = $this->createUserWithRole('patient', ['name' => 'Marco Diaz']);
        $returning = $this->makePatientProfile($returningUser);

        // Give the returning patient a completed prior visit + encounter.
        $priorVisit = Appointment::factory()->create([
            'patient_id' => $returning->id,
            'physician_id' => $physician->id,
            'appointment_date' => now()->subDays(3)->toDateString(),
            'start_time' => '08:30:00',
            'end_time' => '08:45:00',
            'status' => Appointment::STATUS_COMPLETED,
        ]);

        Encounter::factory()->create([
            'patient_id' => $returning->id,
            'physician_id' => $physician->id,
            'appointment_id' => $priorVisit->id,
        ]);

        $today = now()->toDateString();

        $newcomerAppointment = Appointment::factory()->create([
            'patient_id' => $newcomer->id,
            'physician_id' => $physician->id,
            'appointment_date' => $today,
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'queue_number' => 1,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        Appointment::factory()->create([
            'patient_id' => $returning->id,
            'physician_id' => $physician->id,
            'appointment_date' => $today,
            'start_time' => '09:15:00',
            'end_time' => '09:30:00',
            'queue_number' => 2,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        $this->actingAs($receptionist)
            ->get(route('admin.queue.index', ['date' => $today]))
            ->assertOk()
            ->assertSee('Newcomer')
            ->assertSee('Returning');

        $this->flushSession();

        $this->actingAs($physicianUser)
            ->get(route('physician.dashboard'))
            ->assertOk()
            ->assertSee('Newcomer')
            ->assertSee('Returning');

        $this->actingAs($physicianUser)
            ->get(route('physician.consultation', $newcomerAppointment))
            ->assertOk()
            ->assertSee('Newcomer');

        $this->actingAs($physicianUser)
            ->get(route('physician.patients.show', $returning))
            ->assertOk()
            ->assertSee('Returning');
    }
}
