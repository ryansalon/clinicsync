<?php

namespace Tests\Feature;

use App\Models\Appointment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ClinicHoursScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['administrator', 'receptionist', 'physician', 'patient'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    public function test_evening_after_clinic_hours_hides_live_queue_and_shows_only_upcoming_appointments(): void
    {
        // Tuesday, Dec 15, 2026 at 9:30 PM (after 8:00 AM - 5:00 PM clinic hours)
        $this->travelTo(Carbon::create(2026, 12, 15, 21, 30, 0));

        $receptionist = $this->createUserWithRole('receptionist');
        $physicianUser = $this->createUserWithRole('physician', ['name' => 'Elmer Santos']);
        $physician = $this->makePhysicianProfile($physicianUser);

        // Mon-Sat 08:00 - 17:00 schedule
        foreach ([1, 2, 3, 4, 5, 6] as $day) {
            $physician->schedules()->create([
                'day_of_week' => $day,
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'is_active' => true,
            ]);
        }

        $morningPatientUser = $this->createUserWithRole('patient', ['name' => 'Morning Expired Patient']);
        $morningPatient = $this->makePatientProfile($morningPatientUser);

        $tomorrowPatientUser = $this->createUserWithRole('patient', ['name' => 'Tomorrow Upcoming Patient']);
        $tomorrowPatient = $this->makePatientProfile($tomorrowPatientUser);

        // Morning appointment from earlier today (expired at 9:30 PM)
        Appointment::factory()->create([
            'patient_id' => $morningPatient->id,
            'physician_id' => $physician->id,
            'appointment_date' => '2026-12-15',
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'queue_number' => 1,
            'status' => Appointment::STATUS_CONFIRMED,
            'called_at' => Carbon::create(2026, 12, 15, 8, 55, 0),
            'chief_complaint' => 'Morning headache',
        ]);

        // Future appointment tomorrow
        Appointment::factory()->create([
            'patient_id' => $tomorrowPatient->id,
            'physician_id' => $physician->id,
            'appointment_date' => '2026-12-16',
            'start_time' => '09:30:00',
            'end_time' => '09:45:00',
            'queue_number' => 1,
            'status' => Appointment::STATUS_PENDING,
            'chief_complaint' => 'Follow-up check',
        ]);

        // Physician dashboard in the evening: no active queue or Next patient up, only Upcoming appointments.
        $this->actingAs($physicianUser)
            ->get(route('physician.dashboard'))
            ->assertOk()
            ->assertSee('No active schedule at this hour')
            ->assertDontSee('Next patient up')
            ->assertDontSee('Morning Expired Patient')
            ->assertSee('Tomorrow Upcoming Patient')
            ->assertSee('1 booked total');

        $this->flushSession();

        // Reception Daily Queue in the evening: off-hours notice, no Now calling, only tomorrow in Upcoming schedules.
        $this->actingAs($receptionist)
            ->get(route('admin.queue.index', ['date' => '2026-12-15']))
            ->assertOk()
            ->assertSee('No active clinic schedule at this hour')
            ->assertDontSee('Now calling:')
            ->assertSee('1 booked total');

        $this->flushSession();

        // Morning patient dashboard in the evening: expired morning visit is no longer in Upcoming or live queue pass.
        $this->actingAs($morningPatientUser)
            ->get(route('patient.dashboard'))
            ->assertOk()
            ->assertDontSee('You are next')
            ->assertDontSee('Called for consultation')
            ->assertSee('No upcoming appointments');

        // Calendar marks today unavailable (clinic hours passed), not falsely "full".
        $calendar = $this->actingAs($morningPatientUser)
            ->getJson(route('patient.availability.calendar', ['month' => '2026-12']))
            ->assertOk()
            ->json();

        $this->assertSame('none', $calendar['dates']['2026-12-15']['state']);
    }

    public function test_during_clinic_hours_live_queue_and_next_patient_are_active(): void
    {
        // Tuesday, Dec 15, 2026 at 8:45 AM (within 8:00 AM - 5:00 PM clinic hours)
        $this->travelTo(Carbon::create(2026, 12, 15, 8, 45, 0));

        $physicianUser = $this->createUserWithRole('physician', ['name' => 'Elmer Santos']);
        $physician = $this->makePhysicianProfile($physicianUser);

        foreach ([1, 2, 3, 4, 5, 6] as $day) {
            $physician->schedules()->create([
                'day_of_week' => $day,
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'is_active' => true,
            ]);
        }

        $patientUser = $this->createUserWithRole('patient', ['name' => 'Active Morning Patient']);
        $patient = $this->makePatientProfile($patientUser);

        Appointment::factory()->create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'appointment_date' => '2026-12-15',
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'queue_number' => 1,
            'status' => Appointment::STATUS_CONFIRMED,
            'chief_complaint' => 'Active fever',
        ]);

        $this->actingAs($physicianUser)
            ->get(route('physician.dashboard'))
            ->assertOk()
            ->assertSee('Next patient up')
            ->assertSee('Active Morning Patient')
            ->assertDontSee('No active schedule at this hour');
    }

    public function test_closed_day_shows_no_clinic_schedule_today_and_next_available_day(): void
    {
        // Sunday, Dec 20, 2026 at 10:00 AM (clinic operates Mon-Sat only)
        $this->travelTo(Carbon::create(2026, 12, 20, 10, 0, 0));

        $physicianUser = $this->createUserWithRole('physician', ['name' => 'Elmer Santos']);
        $physician = $this->makePhysicianProfile($physicianUser);

        foreach ([1, 2, 3, 4, 5, 6] as $day) {
            $physician->schedules()->create([
                'day_of_week' => $day,
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'is_active' => true,
            ]);
        }

        $this->actingAs($physicianUser)
            ->get(route('physician.dashboard'))
            ->assertOk()
            ->assertSee('No clinic schedule today')
            ->assertSee('Tomorrow');
    }

    public function test_admin_overview_includes_today_in_7_day_chart_and_zeros_waiting_after_hours(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 15, 21, 30, 0));

        $admin = $this->createUserWithRole('administrator');
        $physicianUser = $this->createUserWithRole('physician');
        $physician = $this->makePhysicianProfile($physicianUser);
        $physician->schedules()->create([
            'day_of_week' => 2,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);

        $patient = $this->makePatientProfile($this->createUserWithRole('patient'));

        Appointment::factory()->create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'appointment_date' => '2026-12-15',
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk();

        $trends = $response->viewData('trends');
        $todayBar = $trends->last();

        $this->assertSame(1, $todayBar['total']);
        $this->assertSame(0, $response->viewData('todayWaiting'));
    }

    public function test_updating_physician_limit_flushes_roster_cache_for_reception_capacity(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 15, 9, 0, 0));

        $receptionist = $this->createUserWithRole('receptionist');
        $physicianUser = $this->createUserWithRole('physician', ['name' => 'Elmer Santos']);
        $physician = $this->makePhysicianProfile($physicianUser, ['daily_patient_limit' => 30]);
        $this->openPhysicianSchedule($physician);

        // Warm the roster cache via Reception Daily Queue.
        $this->actingAs($receptionist)
            ->get(route('admin.queue.index', ['date' => '2026-12-15']))
            ->assertOk()
            ->assertSee('30 left');

        $this->flushSession();

        // Physician updates daily limit to 12.
        $this->actingAs($physicianUser)
            ->patch(route('physician.availability.limit'), ['daily_patient_limit' => 12])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('physician.availability.index'));

        $this->flushSession();

        // Reception immediately sees 12 left (no stale 30 left cache).
        $this->actingAs($receptionist)
            ->get(route('admin.queue.index', ['date' => '2026-12-15']))
            ->assertOk()
            ->assertSee('12 left')
            ->assertDontSee('30 left');
    }

    public function test_daily_census_csv_exports_in_queue_order_with_12_hour_time(): void
    {
        $receptionist = $this->createUserWithRole('receptionist');
        $physician = $this->makePhysicianProfile($this->createUserWithRole('physician'));
        $patientA = $this->makePatientProfile($this->createUserWithRole('patient', ['name' => 'Second Queue Patient']));
        $patientB = $this->makePatientProfile($this->createUserWithRole('patient', ['name' => 'First Queue Patient']));

        // Insert queue #2 before queue #1 to prove ordering is by queue_number, not ID.
        Appointment::factory()->create([
            'patient_id' => $patientA->id,
            'physician_id' => $physician->id,
            'appointment_date' => '2026-12-16',
            'start_time' => '13:30:00',
            'end_time' => '13:45:00',
            'queue_number' => 2,
        ]);

        Appointment::factory()->create([
            'patient_id' => $patientB->id,
            'physician_id' => $physician->id,
            'appointment_date' => '2026-12-16',
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'queue_number' => 1,
        ]);

        $response = $this->actingAs($receptionist)
            ->get(route('admin.reports.export', ['date' => '2026-12-16']))
            ->assertOk();

        $csv = $response->streamedContent();
        $firstPos = strpos($csv, 'First Queue Patient');
        $secondPos = strpos($csv, 'Second Queue Patient');

        $this->assertNotFalse($firstPos);
        $this->assertNotFalse($secondPos);
        $this->assertLessThan($secondPos, $firstPos);
        $this->assertStringContainsString('9:00 AM', $csv);
        $this->assertStringContainsString('1:30 PM', $csv);
    }
}
