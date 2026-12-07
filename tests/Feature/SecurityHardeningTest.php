<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Encounter;
use App\Services\AppointmentService;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_receptionists_cannot_view_clinical_diagnoses_on_daily_census_while_admins_can(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $receptionist = $this->createUserWithRole('receptionist');
        $patientUser = $this->createUserWithRole('patient');
        $patient = $this->makePatientProfile($patientUser);
        $physicianUser = $this->createUserWithRole('physician');
        $physician = $this->makePhysicianProfile($physicianUser);

        $today = now()->toDateString();

        Encounter::create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'encounter_number' => 'ENC-000501',
            'encountered_at' => now(),
            'chief_complaint' => 'Chest tightness',
            'diagnosis' => 'Confidential Pulmonary Diagnosis',
            'status' => Encounter::STATUS_COMPLETED,
        ]);

        // Prime cache as administrator first to confirm front-desk requests do not read admin cache.
        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['date' => $today]))
            ->assertOk()
            ->assertSee('Confidential Pulmonary Diagnosis')
            ->assertSee('ENC-000501');

        $this->actingAs($receptionist)
            ->get(route('admin.reports.index', ['date' => $today]))
            ->assertOk()
            ->assertDontSee('Confidential Pulmonary Diagnosis')
            ->assertDontSee('ENC-000501');
    }

    public function test_password_reset_rotates_remember_token_purges_sessions_and_blocks_suspended_login(): void
    {
        $activeUser = $this->createUserWithRole('patient', ['remember_token' => 'old-remember-token']);
        $this->makePatientProfile($activeUser);

        config(['session.driver' => 'database']);

        DB::table('sessions')->insert([
            'id' => 'stolen-session-id',
            'user_id' => $activeUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Attacker',
            'payload' => 'serialized',
            'last_activity' => time(),
        ]);

        $token = Password::broker()->createToken($activeUser);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $activeUser->email,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertRedirect();

        $this->assertNotSame('old-remember-token', $activeUser->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'stolen-session-id']);

        $this->post(route('logout'));

        // Suspended accounts must not be authenticated after resetting a password.
        $suspendedUser = $this->createUserWithRole('patient', ['is_active' => false]);
        $this->makePatientProfile($suspendedUser);
        $suspendedToken = Password::broker()->createToken($suspendedUser);

        $this->post(route('password.store'), [
            'token' => $suspendedToken,
            'email' => $suspendedUser->email,
            'password' => 'another-secure-password',
            'password_confirmation' => 'another-secure-password',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_appointment_service_blocks_double_booking_inside_the_transaction(): void
    {
        Notification::fake();

        $firstPatient = $this->makePatientProfile($this->createUserWithRole('patient'));
        $secondPatient = $this->makePatientProfile($this->createUserWithRole('patient'));
        $physician = $this->makePhysicianProfile($this->createUserWithRole('physician'), [
            'daily_patient_limit' => 20,
        ]);
        $this->openPhysicianSchedule($physician);

        $date = now()->addDay()->toDateString();
        $service = app(AppointmentService::class);

        $service->book($firstPatient, $physician, [
            'appointment_date' => $date,
            'start_time' => '09:00',
        ]);

        try {
            $service->book($secondPatient, $physician, [
                'appointment_date' => $date,
                'start_time' => '09:00',
            ]);
            $this->fail('Expected ValidationException for conflicting slot.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('start_time', $exception->errors());
        }

        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_partial_admin_reschedule_validates_target_slot_conflicts(): void
    {
        Notification::fake();

        $admin = $this->createUserWithRole('administrator');
        $firstPatient = $this->makePatientProfile($this->createUserWithRole('patient'));
        $secondPatient = $this->makePatientProfile($this->createUserWithRole('patient'));
        $physician = $this->makePhysicianProfile($this->createUserWithRole('physician'));
        $this->openPhysicianSchedule($physician);

        $dayOne = now()->addDay()->toDateString();
        $dayTwo = now()->addDays(2)->toDateString();

        Appointment::create([
            'patient_id' => $firstPatient->id,
            'physician_id' => $physician->id,
            'appointment_date' => $dayTwo,
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'status' => Appointment::STATUS_CONFIRMED,
            'queue_number' => 1,
        ]);

        $movable = Appointment::create([
            'patient_id' => $secondPatient->id,
            'physician_id' => $physician->id,
            'appointment_date' => $dayOne,
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'status' => Appointment::STATUS_CONFIRMED,
            'queue_number' => 1,
        ]);

        // Move only the date (omitting start_time) onto an occupied 09:00 slot.
        $this->actingAs($admin)
            ->from(route('admin.queue.index'))
            ->patch(route('admin.queue.update', $movable), [
                'appointment_date' => $dayTwo,
            ])
            ->assertRedirect(route('admin.queue.index'))
            ->assertSessionHasErrors('start_time');

        $this->assertSame($dayOne, $movable->fresh()->appointment_date->toDateString());
    }

    public function test_audit_logger_redacts_nested_and_clinical_phi_and_records_failed_logins_and_exports(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $physician = $this->createUserWithRole('physician');

        AuditLogger::log($physician, 'allergy.recorded', null, null, [
            'allergen' => 'Penicillin',
            'condition_name' => 'Asthma',
            'medication_name' => 'Amoxicillin',
            'patient' => [
                'blood_type' => 'O+',
                'address' => '123 Clinic St',
                'emergency_contact_phone' => '09171234567',
            ],
            'status' => 'active',
        ]);

        $phiLog = AuditLog::latest('id')->firstOrFail();
        $this->assertSame('[redacted]', $phiLog->new_values['allergen']);
        $this->assertSame('[redacted]', $phiLog->new_values['condition_name']);
        $this->assertSame('[redacted]', $phiLog->new_values['medication_name']);
        $this->assertSame('[redacted]', $phiLog->new_values['patient']['blood_type']);
        $this->assertSame('[redacted]', $phiLog->new_values['patient']['address']);
        $this->assertSame('[redacted]', $phiLog->new_values['patient']['emergency_contact_phone']);
        $this->assertSame('active', $phiLog->new_values['status']);

        // Failed login writes an audit entry with hashed email.
        $this->post(route('login'), [
            'email' => 'missing@clinicsync.test',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $failedLogin = AuditLog::where('action', 'user.login_failed')->first();
        $this->assertNotNull($failedLogin);
        $this->assertNull($failedLogin->user_id);
        $this->assertSame(hash('sha256', 'missing@clinicsync.test'), $failedLogin->new_values['email_hash']);

        // CSV census export records an audit entry.
        $this->actingAs($admin)
            ->get(route('admin.reports.export', ['date' => now()->toDateString()]))
            ->assertOk();

        $this->assertTrue(AuditLog::where('action', 'report.census_exported')->where('user_id', $admin->id)->exists());
    }

    public function test_invalid_role_filter_does_not_crash_admin_users_index(): void
    {
        $admin = $this->createUserWithRole('administrator');

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['role' => 'nonexistent_role']))
            ->assertOk();
    }

    public function test_booking_an_elapsed_slot_today_is_rejected(): void
    {
        Carbon::setTestNow(now()->setTime(14, 0));

        try {
            $patientUser = $this->createUserWithRole('patient');
            $this->makePatientProfile($patientUser);
            $physician = $this->makePhysicianProfile($this->createUserWithRole('physician'));
            $this->openPhysicianSchedule($physician);

            $this->actingAs($patientUser)
                ->post(route('patient.appointments.store'), [
                    'physician_id' => $physician->id,
                    'appointment_date' => now()->toDateString(),
                    'start_time' => '09:00',
                ])
                ->assertSessionHasErrors('start_time');

            $this->assertDatabaseCount('appointments', 0);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_encounter_cannot_be_created_for_cancelled_appointment_and_duplicate_does_not_relog(): void
    {
        $patient = $this->makePatientProfile($this->createUserWithRole('patient'));
        $physicianUser = $this->createUserWithRole('physician');
        $physician = $this->makePhysicianProfile($physicianUser);

        $cancelled = Appointment::create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'appointment_date' => now()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'status' => Appointment::STATUS_CANCELLED,
            'queue_number' => 1,
        ]);

        $this->actingAs($physicianUser)
            ->post(route('physician.encounters.store', $cancelled), [
                'diagnosis' => 'Should be rejected',
                'mark_completed' => 1,
            ])
            ->assertSessionHasErrors('appointment');

        $this->assertDatabaseCount('encounters', 0);
        $this->assertSame(Appointment::STATUS_CANCELLED, $cancelled->fresh()->status);

        $active = Appointment::create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'appointment_date' => now()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '10:15:00',
            'status' => Appointment::STATUS_CONFIRMED,
            'queue_number' => 2,
        ]);

        $this->actingAs($physicianUser)
            ->post(route('physician.encounters.store', $active), ['diagnosis' => 'Initial visit'])
            ->assertRedirect();

        $this->actingAs($physicianUser)
            ->post(route('physician.encounters.store', $active), ['diagnosis' => 'Duplicate submit'])
            ->assertRedirect();

        $this->assertSame(1, AuditLog::where('action', 'encounter.created')->count());
    }

    public function test_security_headers_and_photo_nosniff_and_same_day_cancellability(): void
    {
        Storage::fake('local');

        $response = $this->get(route('login'));
        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("script-src 'self' 'nonce-", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);

        $patientUser = $this->createUserWithRole('patient');
        $patient = $this->makePatientProfile($patientUser);

        $this->actingAs($patientUser)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $patientUser->name,
                'photo' => UploadedFile::fake()->image('oversized.png', 4500, 10),
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('photo');

        $this->actingAs($patientUser)
            ->patch(route('profile.update'), [
                'name' => $patientUser->name,
                'photo' => UploadedFile::fake()->image('avatar.jpg', 120, 120),
            ])
            ->assertRedirect(route('profile.edit'));

        $this->actingAs($patientUser)
            ->get(route('profile.photo'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        Carbon::setTestNow(now()->setTime(9, 0));

        try {
            $physician = $this->makePhysicianProfile($this->createUserWithRole('physician'));

            $laterToday = Appointment::create([
                'patient_id' => $patient->id,
                'physician_id' => $physician->id,
                'appointment_date' => now()->toDateString(),
                'start_time' => '15:00:00',
                'end_time' => '15:15:00',
                'status' => Appointment::STATUS_CONFIRMED,
                'queue_number' => 1,
            ]);

            $earlierToday = Appointment::create([
                'patient_id' => $patient->id,
                'physician_id' => $physician->id,
                'appointment_date' => now()->toDateString(),
                'start_time' => '08:00:00',
                'end_time' => '08:15:00',
                'status' => Appointment::STATUS_CONFIRMED,
                'queue_number' => 2,
            ]);

            $this->assertTrue($laterToday->isCancellable());
            $this->assertFalse($earlierToday->isCancellable());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_suspending_user_clears_remember_token_and_closed_visits_cannot_be_called_and_availability_hides_missing_ids(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $patientUser = $this->createUserWithRole('patient', ['remember_token' => 'active-remember-token']);
        $patient = $this->makePatientProfile($patientUser);
        $physician = $this->makePhysicianProfile($this->createUserWithRole('physician'));
        $this->openPhysicianSchedule($physician);

        // VULN-013: suspending clears remember_token.
        $this->actingAs($admin)
            ->patch(route('admin.users.status', $patientUser))
            ->assertRedirect();

        $this->assertFalse($patientUser->fresh()->is_active);
        $this->assertNull($patientUser->fresh()->remember_token);

        // VULN-015: calling a cancelled appointment is rejected without stamping called_at.
        $cancelled = Appointment::create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'appointment_date' => now()->toDateString(),
            'start_time' => '11:00:00',
            'end_time' => '11:15:00',
            'status' => Appointment::STATUS_CANCELLED,
            'queue_number' => 1,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.queue.call', $cancelled))
            ->assertRedirect()
            ->assertSessionHasErrors('appointment');

        $this->assertNull($cancelled->fresh()->called_at);

        // VULN-015: non-existent appointment_id returns 403 (same as another patient's ID, no 422 oracle).
        $patientUser->update(['is_active' => true]);

        $this->actingAs($patientUser->fresh())
            ->getJson(route('patient.appointments.availability', [
                'physician_id' => $physician->id,
                'date' => now()->addDay()->toDateString(),
                'appointment_id' => 999999,
            ]))
            ->assertForbidden();
    }
}
