<?php

namespace Tests\Feature;

use App\Models\Allergy;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Encounter;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\PatientAttachment;
use App\Models\Physician;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Vital;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_populates_all_clinic_modules_idempotently_and_renders_every_role_screen(): void
    {
        $clinicDay = now()->isSunday() ? now()->next('Monday') : now();
        $this->travelTo($clinicDay->copy()->setTime(9, 0));

        Storage::fake();

        // Seed twice to verify idempotency and preservation of non-demo accounts.
        $personalAccount = User::factory()->create([
            'name' => 'Personal Test User',
            'email' => 'personal@example.test',
        ]);

        $this->seed([RoleSeeder::class, DemoDataSeeder::class]);

        $firstCounts = [
            'users' => User::count(),
            'patients' => Patient::count(),
            'appointments' => Appointment::count(),
            'encounters' => Encounter::count(),
            'prescriptions' => Prescription::count(),
            'attachments' => PatientAttachment::count(),
            'audit_logs' => AuditLog::count(),
        ];

        $this->seed([DemoDataSeeder::class]);

        // Personal account preserved and counts stay identical on re-seed.
        $this->assertDatabaseHas('users', ['id' => $personalAccount->id, 'email' => 'personal@example.test']);
        $this->assertSame($firstCounts['users'], User::count());
        $this->assertSame($firstCounts['patients'], Patient::count());
        $this->assertSame($firstCounts['appointments'], Appointment::count());
        $this->assertSame($firstCounts['encounters'], Encounter::count());
        $this->assertSame($firstCounts['prescriptions'], Prescription::count());
        $this->assertSame($firstCounts['attachments'], PatientAttachment::count());
        $this->assertSame($firstCounts['audit_logs'], AuditLog::count());

        // Verify rich coverage across every domain table.
        $this->assertGreaterThanOrEqual(8, Patient::count());
        $this->assertSame(2, Physician::count());
        $this->assertGreaterThanOrEqual(20, Appointment::count());
        $this->assertGreaterThanOrEqual(8, Encounter::count());
        $this->assertGreaterThanOrEqual(8, Vital::count());
        $this->assertGreaterThanOrEqual(8, Prescription::count());
        $this->assertGreaterThanOrEqual(3, Allergy::count());
        $this->assertGreaterThanOrEqual(4, MedicalHistory::count());
        $this->assertGreaterThanOrEqual(3, PatientAttachment::count());
        $this->assertGreaterThanOrEqual(15, AuditLog::count());

        $admin = User::where('email', 'admin@clinicsync.test')->firstOrFail();
        $receptionist = User::where('email', 'receptionist@clinicsync.test')->firstOrFail();
        $physicianUser = User::where('email', 'physician1@clinicsync.test')->firstOrFail();
        $patientUser = User::where('email', 'patient1@clinicsync.test')->firstOrFail();
        $patient = $patientUser->patient()->firstOrFail();
        $attachment = $patient->attachments()->firstOrFail();

        Storage::disk()->assertExists($attachment->file_path);

        // Smoke-check every role's primary screens against seeded data.
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('7-day appointment volume');
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.audit-logs.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk();

        $this->flushSession();
        $this->actingAs($receptionist)
            ->get(route('admin.queue.index'))
            ->assertOk()
            ->assertSee('Daily capacity:')
            ->assertSee('Now calling:')
            ->assertSee('Upcoming schedules by month');

        $this->flushSession();
        $this->actingAs($physicianUser)
            ->get(route('physician.dashboard'))
            ->assertOk()
            ->assertSee('Upcoming schedules by month');

        $this->actingAs($physicianUser)
            ->get(route('physician.patients.show', $patient))
            ->assertOk()
            ->assertSee($attachment->displayLabel());

        $this->actingAs($physicianUser)
            ->get(route('physician.patients.attachments.show', [$patient, $attachment]))
            ->assertOk();

        $this->flushSession();
        $this->actingAs($patientUser)->get(route('patient.dashboard'))->assertOk();
        $this->actingAs($patientUser)->get(route('patient.profile'))->assertOk()->assertSee($attachment->displayLabel());
        $this->actingAs($patientUser)->get(route('patient.records'))->assertOk();
        $this->actingAs($patientUser)->get(route('profile.attachments.show', $attachment))->assertOk();
    }
}
