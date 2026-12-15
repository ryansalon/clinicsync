<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\PatientAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PatientHealthProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_can_save_medical_family_and_personal_social_history_on_profile(): void
    {
        $patientUser = $this->createUserWithRole('patient');
        $patient = $this->makePatientProfile($patientUser);

        $this->actingAs($patientUser)
            ->patch(route('profile.health-history.update'), [
                'medical_conditions' => ['chickenpox', 'asthma', 'others'],
                'medical_others' => 'Mild seasonal rhinitis',
                'family_conditions' => ['high_blood_pressure', 'diabetes'],
                'family_others' => '',
                'personal_social' => [
                    'alcohol' => [
                        'enabled' => '1',
                        'details' => 'Only on birthdays, 2-3 drinks',
                    ],
                    'immunizations' => [
                        'enabled' => '1',
                        'details' => 'COVID-19 vaccine (Pfizer - 1st booster)',
                    ],
                    'tobacco' => [
                        'enabled' => '0',
                        'details' => 'Should be cleared when disabled',
                    ],
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('patient.profile'));

        $patient->refresh();

        $this->assertSame(['chickenpox', 'asthma', 'others'], $patient->medical_history_intake['conditions']);
        $this->assertSame('Mild seasonal rhinitis', $patient->medical_history_intake['others']);
        $this->assertSame(['high_blood_pressure', 'diabetes'], $patient->family_history_intake['conditions']);
        $this->assertTrue($patient->personal_social_history['alcohol']['enabled']);
        $this->assertSame('Only on birthdays, 2-3 drinks', $patient->personal_social_history['alcohol']['details']);
        $this->assertFalse($patient->personal_social_history['tobacco']['enabled']);
        $this->assertNull($patient->personal_social_history['tobacco']['details']);
        $this->assertTrue(AuditLog::where('action', 'patient.health_history_updated')->exists());

        $this->actingAs($patientUser)
            ->get(route('patient.profile'))
            ->assertOk()
            ->assertSee('Profile information')
            ->assertSee('Mild seasonal rhinitis')
            ->assertSee('Only on birthdays, 2-3 drinks');
    }

    public function test_patient_has_dedicated_profile_information_page_in_navigation(): void
    {
        $patientUser = $this->createUserWithRole('patient');
        $patient = $this->makePatientProfile($patientUser);
        $physicianUser = $this->createUserWithRole('physician');
        $this->makePhysicianProfile($physicianUser);

        $this->actingAs($patientUser)
            ->get(route('patient.dashboard'))
            ->assertOk()
            ->assertSee('Profile information')
            ->assertSee(route('patient.profile'), false);

        $this->actingAs($patientUser)
            ->get(route('patient.profile'))
            ->assertOk()
            ->assertSee('Basic information')
            ->assertSee('Health history')
            ->assertSee('Reference files');

        $this->actingAs($patientUser)
            ->patch(route('profile.update'), [
                'redirect_to' => 'patient.profile',
                'first_name' => 'Joseph',
                'middle_name' => 'Feniza',
                'last_name' => 'Paderanga',
                'date_of_birth' => '2003-10-18',
                'sex' => 'male',
                'phone' => '09669349092',
                'nationality' => 'Filipino',
                'civil_status' => 'single',
                'religion' => 'Roman Catholic',
                'person_type' => 'student',
                'designation_year_level' => '4th Year',
                'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
                'department' => 'IEIT - B.S. in Information Technology (BSIT)',
                'brothers_count' => 0,
                'sisters_count' => 2,
                'last_school_attended' => "Columbia Saint Michael's Parish High School",
                'last_school_address' => 'Poblacion Mahinog Camiguin',
                'blood_type' => 'A+',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('patient.profile'));

        $patient->refresh();
        $patientUser->refresh();

        $this->assertSame('Joseph Feniza Paderanga', $patientUser->name);
        $this->assertSame('Joseph', $patient->first_name);
        $this->assertSame('Feniza', $patient->middle_name);
        $this->assertSame('Paderanga', $patient->last_name);
        $this->assertSame('2003-10-18', $patient->date_of_birth->toDateString());
        $this->assertSame('male', $patient->sex);
        $this->assertSame('Filipino', $patient->nationality);
        $this->assertSame('Roman Catholic', $patient->religion);
        $this->assertSame('student', $patient->person_type);
        $this->assertSame('4th Year', $patient->designation_year_level);
        $this->assertSame('CPSC Main Campus (Balbagon, Mambajao)', $patient->campus);
        $this->assertSame('IEIT - B.S. in Information Technology (BSIT)', $patient->department);
        $this->assertSame(0, $patient->brothers_count);
        $this->assertSame(2, $patient->sisters_count);
        $this->assertSame("Columbia Saint Michael's Parish High School", $patient->last_school_attended);
        $this->assertSame('Poblacion Mahinog Camiguin', $patient->last_school_address);
        $this->assertSame('A+', $patient->blood_type);

        $this->actingAs($physicianUser)
            ->get(route('patient.profile'))
            ->assertForbidden();
    }

    public function test_health_history_rejects_unknown_checklist_keys(): void
    {
        $patientUser = $this->createUserWithRole('patient');
        $this->makePatientProfile($patientUser);

        $this->actingAs($patientUser)
            ->from(route('patient.profile'))
            ->patch(route('profile.health-history.update'), [
                'medical_conditions' => ['not_a_real_condition'],
                'family_conditions' => ['bogus_family_key'],
            ])
            ->assertRedirect(route('patient.profile'))
            ->assertSessionHasErrors(['medical_conditions.0', 'family_conditions.0']);
    }

    public function test_patient_can_upload_view_and_delete_reference_attachments(): void
    {
        Storage::fake();

        $patientUser = $this->createUserWithRole('patient');
        $patient = $this->makePatientProfile($patientUser);

        $image = UploadedFile::fake()->image('xray.png', 400, 300);

        $this->actingAs($patientUser)
            ->post(route('profile.attachments.store'), [
                'title' => 'Chest X-Ray Result',
                'attachment' => $image,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('patient.profile'));

        $attachment = PatientAttachment::where('patient_id', $patient->id)->firstOrFail();

        $this->assertSame('Chest X-Ray Result', $attachment->title);
        Storage::disk()->assertExists($attachment->file_path);

        $this->actingAs($patientUser)
            ->get(route('profile.attachments.show', $attachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($patientUser)
            ->delete(route('profile.attachments.destroy', $attachment))
            ->assertRedirect(route('patient.profile'));

        $this->assertDatabaseMissing('patient_attachments', ['id' => $attachment->id]);
        Storage::disk()->assertMissing($attachment->file_path);
    }

    public function test_patient_cannot_upload_disallowed_file_types(): void
    {
        Storage::fake();

        $patientUser = $this->createUserWithRole('patient');
        $this->makePatientProfile($patientUser);

        $script = UploadedFile::fake()->create('exploit.php', 10, 'application/x-httpd-php');

        $this->actingAs($patientUser)
            ->from(route('patient.profile'))
            ->post(route('profile.attachments.store'), [
                'attachment' => $script,
            ])
            ->assertRedirect(route('patient.profile'))
            ->assertSessionHasErrors('attachment');

        $this->assertDatabaseCount('patient_attachments', 0);
    }

    public function test_patient_cannot_view_or_delete_another_patients_attachment(): void
    {
        Storage::fake();

        $ownerUser = $this->createUserWithRole('patient');
        $owner = $this->makePatientProfile($ownerUser);
        $intruderUser = $this->createUserWithRole('patient');
        $this->makePatientProfile($intruderUser);

        $path = 'patient-attachments/'.$owner->id.'/secret.pdf';
        Storage::disk()->put($path, '%PDF-1.4 test');

        $attachment = $owner->attachments()->create([
            'uploaded_by' => $ownerUser->id,
            'title' => 'Private Lab Report',
            'original_name' => 'secret.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'file_size' => 13,
        ]);

        $this->actingAs($intruderUser)
            ->get(route('profile.attachments.show', $attachment))
            ->assertNotFound();

        $this->actingAs($intruderUser)
            ->delete(route('profile.attachments.destroy', $attachment))
            ->assertNotFound();

        $this->assertDatabaseHas('patient_attachments', ['id' => $attachment->id]);
    }

    public function test_assigned_physician_can_view_patient_intake_history_and_attachments(): void
    {
        Storage::fake();

        $patientUser = $this->createUserWithRole('patient');
        $patient = $this->makePatientProfile($patientUser, [
            'medical_history_intake' => [
                'conditions' => ['chickenpox', 'others'],
                'others' => 'Childhood ear infection',
            ],
            'family_history_intake' => [
                'conditions' => ['high_blood_pressure', 'diabetes'],
                'others' => null,
            ],
            'personal_social_history' => [
                'alcohol' => ['enabled' => true, 'details' => 'Occasional social drinker'],
                'regular_medications' => ['enabled' => true, 'details' => 'Cetirizine 10mg PRN'],
            ],
        ]);

        $path = 'patient-attachments/'.$patient->id.'/cbc.pdf';
        Storage::disk()->put($path, '%PDF-1.4 cbc');

        $attachment = $patient->attachments()->create([
            'uploaded_by' => $patientUser->id,
            'title' => 'CBC Lab Result',
            'original_name' => 'cbc.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'file_size' => 12,
        ]);

        $physicianUser = $this->createUserWithRole('physician');
        $physician = $this->makePhysicianProfile($physicianUser);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'appointment_date' => now()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'queue_number' => 1,
            'status' => Appointment::STATUS_CONFIRMED,
            'source' => 'online',
        ]);

        $this->actingAs($physicianUser)
            ->get(route('physician.patients.show', $patient))
            ->assertOk()
            ->assertSee('Chickenpox')
            ->assertSee('Others: Childhood ear infection')
            ->assertSee('High Blood Pressure')
            ->assertSee('Diabetes')
            ->assertSee('Occasional social drinker')
            ->assertSee('Cetirizine 10mg PRN')
            ->assertSee('CBC Lab Result');

        $this->actingAs($physicianUser)
            ->get(route('physician.consultation', $appointment))
            ->assertOk()
            ->assertSee('Chickenpox')
            ->assertSee('High Blood Pressure')
            ->assertSee('Cetirizine 10mg PRN')
            ->assertSee('CBC Lab Result');

        $this->actingAs($physicianUser)
            ->get(route('physician.patients.attachments.show', [$patient, $attachment]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_unassigned_physician_cannot_view_another_patients_attachments(): void
    {
        Storage::fake();

        $patientUser = $this->createUserWithRole('patient');
        $patient = $this->makePatientProfile($patientUser);

        $path = 'patient-attachments/'.$patient->id.'/private.pdf';
        Storage::disk()->put($path, '%PDF-1.4 private');

        $attachment = $patient->attachments()->create([
            'uploaded_by' => $patientUser->id,
            'title' => 'Private Imaging',
            'original_name' => 'private.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'file_size' => 16,
        ]);

        $otherPhysician = $this->createUserWithRole('physician');
        $this->makePhysicianProfile($otherPhysician);

        $this->actingAs($otherPhysician)
            ->get(route('physician.patients.attachments.show', [$patient, $attachment]))
            ->assertForbidden();
    }

    public function test_patient_declared_allergy_shows_prominent_alert_on_physician_screens(): void
    {
        $patientUser = $this->createUserWithRole('patient');
        $patient = $this->makePatientProfile($patientUser, [
            'personal_social_history' => [
                'allergies' => ['enabled' => true, 'details' => 'Penicillin and shrimp'],
            ],
        ]);

        $physicianUser = $this->createUserWithRole('physician');
        $physician = $this->makePhysicianProfile($physicianUser);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'physician_id' => $physician->id,
            'appointment_date' => now()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'queue_number' => 1,
            'status' => Appointment::STATUS_CONFIRMED,
            'source' => 'online',
        ]);

        $this->actingAs($physicianUser)
            ->get(route('physician.patients.show', $patient))
            ->assertOk()
            ->assertSee('Patient-reported food / drug allergy')
            ->assertSee('Penicillin and shrimp');

        $this->actingAs($physicianUser)
            ->get(route('physician.consultation', $appointment))
            ->assertOk()
            ->assertSee('Patient-reported food / drug allergy')
            ->assertSee('Penicillin and shrimp');
    }

    public function test_patient_registration_populates_structured_name_fields(): void
    {
        Role::findOrCreate('patient', 'web');

        $this->post(route('register'), [
            'name' => 'Maria Clara Santos',
            'email' => 'maria.clara@clinicsync.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'date_of_birth' => '2001-05-10',
            'sex' => 'female',
        ])->assertRedirect(route('patient.dashboard'));

        $patient = Patient::firstOrFail();

        $this->assertSame('Maria', $patient->first_name);
        $this->assertSame('Clara', $patient->middle_name);
        $this->assertSame('Santos', $patient->last_name);
    }

    public function test_patient_printable_records_include_basic_info_and_health_history_intake(): void
    {
        $patientUser = $this->createUserWithRole('patient');
        $this->makePatientProfile($patientUser, [
            'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
            'department' => 'IEIT - B.S. in Information Technology (BSIT)',
            'medical_history_intake' => ['conditions' => ['asthma'], 'others' => null],
            'family_history_intake' => ['conditions' => ['diabetes'], 'others' => null],
            'personal_social_history' => [
                'immunizations' => ['enabled' => true, 'details' => 'Flu shot 2026'],
            ],
        ]);

        $this->actingAs($patientUser)
            ->get(route('patient.records'))
            ->assertOk()
            ->assertSee('CPSC Main Campus (Balbagon, Mambajao)')
            ->assertSee('IEIT - B.S. in Information Technology (BSIT)')
            ->assertSee('Asthma')
            ->assertSee('Diabetes')
            ->assertSee('Flu shot 2026');
    }
}
