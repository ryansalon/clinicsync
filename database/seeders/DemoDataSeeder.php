<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Allergy;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Encounter;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\PatientAttachment;
use App\Models\Physician;
use App\Models\PhysicianSchedule;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Vital;
use App\Notifications\AppointmentCancelledNotification;
use App\Notifications\AppointmentConfirmedNotification;
use App\Notifications\AppointmentReminderNotification;
use App\Notifications\AppointmentRescheduledNotification;
use App\Services\AuditLogger;
use App\Services\PhysicianAvailability;
use App\Services\SequenceGenerator;
use App\Support\PatientIntake;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    /**
     * Seed a realistic, end-to-end CPSC outpatient clinic dataset covering every role:
     * staff, physicians (Mon-Sat schedules), 8 active + 1 suspended CPSC patients with
     * full basic info, intake checklists, private PDF/PNG attachments, 7-day history,
     * live today queue, multi-month upcoming bookings, encounters, vitals, prescriptions,
     * notifications, and a chronological audit trail.
     *
     * Idempotent and non-destructive: preserves any non-demo accounts (such as personal
     * test registrations) and refuses to run in production.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoDataSeeder is disabled in production. Use AdminSeeder for a real administrator.');

            return;
        }

        $administrator = $this->makeUser('Kurt Lynand M. Mier', 'admin@clinicsync.test', '09170000001', Role::Administrator);
        $receptionist = $this->makeUser('Mary Rose P. Abing', 'receptionist@clinicsync.test', '09170000002', Role::Receptionist);

        $physicianOne = $this->makePhysician('Elmer G. Santos', 'physician1@clinicsync.test', 'General Medicine', '09170000011');
        $physicianTwo = $this->makePhysician('Liza P. Delos Reyes', 'physician2@clinicsync.test', 'Pediatrics', '09170000012');

        $this->giveSchedules($physicianOne);
        $this->giveSchedules($physicianTwo);

        $patients = $this->seedPatients();
        $suspendedUser = $this->makeUser('Carlo R. Reyes', 'inactive.patient@clinicsync.test', '09170000099', Role::Patient, false);
        $this->ensurePatientShell($suspendedUser, '1999-03-14', 'male');

        $this->seedClinicalBackground($patients);
        $attachments = $this->seedAttachments($patients);

        $appointments = $this->seedAppointments($patients, $physicianOne, $physicianTwo, $receptionist);
        $encounters = $this->seedEncountersAndPrescriptions($appointments, $administrator);

        $this->seedNotifications($patients, $appointments);
        $this->seedAuditTrail($administrator, $receptionist, $physicianOne, $patients, $appointments, $encounters, $attachments, $suspendedUser);

        PhysicianAvailability::flushCalendarCache();
        Cache::forget('reports:daily:admin:'.now()->toDateString());
        Cache::forget('reports:daily:frontdesk:'.now()->toDateString());
    }

    private function makeUser(string $name, string $email, string $phone, Role $role, bool $isActive = true): User
    {
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'phone' => $phone,
                'password' => 'password',
                'is_active' => $isActive,
            ],
        );

        $user->syncRoles([$role->value]);

        return $user;
    }

    private function makePhysician(string $name, string $email, string $specialization, string $phone): Physician
    {
        $user = $this->makeUser($name, $email, $phone, Role::Physician);

        $physician = Physician::firstOrCreate(
            ['user_id' => $user->id],
            [
                'physician_number' => SequenceGenerator::next(
                    Physician::query()->orderByDesc('id')->value('physician_number'),
                    'DR-',
                ),
                'specialization' => $specialization,
                'license_number' => 'PRC-'.str_pad((string) ($user->id * 104729 % 9999999), 7, '0', STR_PAD_LEFT),
                'bio' => 'Attending physician at the Camiguin Polytechnic State College outpatient clinic.',
                'appointment_slot_minutes' => 15,
                'daily_patient_limit' => 30,
            ],
        );

        if ((int) $physician->daily_patient_limit <= 0) {
            $physician->update(['daily_patient_limit' => 30]);
        }

        return $physician;
    }

    /**
     * @return array<int, Patient>
     */
    private function seedPatients(): array
    {
        $profiles = [
            [
                'name' => 'Juan Dela Cruz',
                'email' => 'patient1@clinicsync.test',
                'phone' => '09171234501',
                'dob' => '2003-10-18',
                'sex' => 'male',
                'civil_status' => 'single',
                'blood_type' => 'O+',
                'nationality' => 'Filipino',
                'religion' => 'Roman Catholic',
                'person_type' => 'student',
                'designation_year_level' => '4th Year',
                'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
                'department' => 'IEIT - B.S. in Information Technology (BSIT)',
                'brothers_count' => 1,
                'sisters_count' => 2,
                'last_school_attended' => "Columbia Saint Michael's Parish High School",
                'last_school_address' => 'Poblacion, Mahinog, Camiguin',
                'address' => 'Balbagon, Mambajao, Camiguin',
                'emergency_contact_name' => 'Elena Dela Cruz',
                'emergency_contact_phone' => '09181112233',
                'emergency_contact_relationship' => 'Mother',
                'medical_history_intake' => [
                    'conditions' => ['asthma', 'chickenpox', 'others'],
                    'others' => 'Mild seasonal allergic rhinitis',
                ],
                'family_history_intake' => [
                    'conditions' => ['high_blood_pressure', 'diabetes'],
                    'others' => null,
                ],
                'personal_social_history' => [
                    'alcohol' => ['enabled' => true, 'details' => 'Occasional social drinker on birthdays (2-3 drinks)'],
                    'tobacco' => ['enabled' => false, 'details' => null],
                    'disability' => ['enabled' => false, 'details' => null],
                    'immunizations' => ['enabled' => true, 'details' => 'COVID-19 Vaccine (Pfizer - primary + 1st booster), Tetanus booster 2025'],
                    'hospitalizations' => ['enabled' => false, 'details' => null],
                    'allergies' => ['enabled' => true, 'details' => 'Shellfish (mild hives) and Penicillin sensitivity'],
                    'regular_medications' => ['enabled' => true, 'details' => 'Salbutamol inhaler PRN'],
                ],
            ],
            [
                'name' => 'Maria Clara Veloso',
                'email' => 'patient2@clinicsync.test',
                'phone' => '09171234502',
                'dob' => '2004-09-30',
                'sex' => 'female',
                'civil_status' => 'single',
                'blood_type' => 'A+',
                'nationality' => 'Filipino',
                'religion' => 'Roman Catholic',
                'person_type' => 'student',
                'designation_year_level' => '3rd Year',
                'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
                'department' => 'ITEd - Bachelor of Elementary Education (BEEd)',
                'brothers_count' => 0,
                'sisters_count' => 1,
                'last_school_attended' => 'Camiguin National High School',
                'last_school_address' => 'Poblacion, Catarman, Camiguin',
                'address' => 'Poblacion, Mambajao, Camiguin',
                'emergency_contact_name' => 'Nestor Veloso',
                'emergency_contact_phone' => '09182223344',
                'emergency_contact_relationship' => 'Father',
                'medical_history_intake' => [
                    'conditions' => ['migraine_chronic_headaches', 'anemia_blood_disorder'],
                    'others' => null,
                ],
                'family_history_intake' => [
                    'conditions' => ['asthma', 'cancer'],
                    'others' => null,
                ],
                'personal_social_history' => [
                    'alcohol' => ['enabled' => false, 'details' => null],
                    'tobacco' => ['enabled' => false, 'details' => null],
                    'disability' => ['enabled' => false, 'details' => null],
                    'immunizations' => ['enabled' => true, 'details' => 'Annual influenza vaccine (Oct 2026)'],
                    'hospitalizations' => ['enabled' => false, 'details' => null],
                    'allergies' => ['enabled' => false, 'details' => null],
                    'regular_medications' => ['enabled' => true, 'details' => 'Ferrous sulfate 325mg once daily'],
                ],
            ],
            [
                'name' => 'Roberto Mendoza Ombra',
                'email' => 'patient3@clinicsync.test',
                'phone' => '09171234503',
                'dob' => '1975-01-22',
                'sex' => 'male',
                'civil_status' => 'married',
                'blood_type' => 'B+',
                'nationality' => 'Filipino',
                'religion' => 'Roman Catholic',
                'person_type' => 'faculty',
                'designation_year_level' => 'Instructor II',
                'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
                'department' => 'IAG - B.S. in Agriculture (BSA)',
                'brothers_count' => 2,
                'sisters_count' => 1,
                'last_school_attended' => 'Central Mindanao University',
                'last_school_address' => 'Musuan, Maramag, Bukidnon',
                'address' => 'Yumbing, Mambajao, Camiguin',
                'emergency_contact_name' => 'Lorna Ombra',
                'emergency_contact_phone' => '09183334455',
                'emergency_contact_relationship' => 'Spouse',
                'medical_history_intake' => [
                    'conditions' => ['high_blood_pressure', 'cholesterol_problems'],
                    'others' => null,
                ],
                'family_history_intake' => [
                    'conditions' => ['heart_disease', 'high_blood_pressure'],
                    'others' => null,
                ],
                'personal_social_history' => [
                    'alcohol' => ['enabled' => false, 'details' => null],
                    'tobacco' => ['enabled' => false, 'details' => null],
                    'disability' => ['enabled' => false, 'details' => null],
                    'immunizations' => ['enabled' => true, 'details' => 'Pneumococcal & Flu vaccine 2026'],
                    'hospitalizations' => ['enabled' => true, 'details' => 'Appendectomy (2016) — uncomplicated'],
                    'allergies' => ['enabled' => false, 'details' => null],
                    'regular_medications' => ['enabled' => true, 'details' => 'Losartan 50mg OD, Atorvastatin 20mg ON'],
                ],
            ],
            [
                'name' => 'Angela Bautista Tambo',
                'email' => 'patient4@clinicsync.test',
                'phone' => '09171234504',
                'dob' => '2006-06-05',
                'sex' => 'female',
                'civil_status' => 'single',
                'blood_type' => 'AB+',
                'nationality' => 'Filipino',
                'religion' => 'Born Again Christian',
                'person_type' => 'student',
                'designation_year_level' => '2nd Year',
                'campus' => 'CPSC Catarman Campus',
                'department' => 'ICJE - B.S. in Criminology (BSCRIM)',
                'brothers_count' => 1,
                'sisters_count' => 1,
                'last_school_attended' => 'Fatima College of Camiguin',
                'last_school_address' => 'Poblacion, Mambajao, Camiguin',
                'address' => 'Compol, Catarman, Camiguin',
                'emergency_contact_name' => 'Maricel Tambo',
                'emergency_contact_phone' => '09184445566',
                'emergency_contact_relationship' => 'Mother',
                'medical_history_intake' => [
                    'conditions' => ['asthma', 'ent_problems'],
                    'others' => null,
                ],
                'family_history_intake' => [
                    'conditions' => ['asthma', 'high_blood_pressure'],
                    'others' => null,
                ],
                'personal_social_history' => [
                    'alcohol' => ['enabled' => false, 'details' => null],
                    'tobacco' => ['enabled' => false, 'details' => null],
                    'disability' => ['enabled' => false, 'details' => null],
                    'immunizations' => ['enabled' => true, 'details' => 'Hepatitis B series completed'],
                    'hospitalizations' => ['enabled' => false, 'details' => null],
                    'allergies' => ['enabled' => true, 'details' => 'Peanuts (severe anaphylaxis) and Amoxicillin rash'],
                    'regular_medications' => ['enabled' => false, 'details' => null],
                ],
            ],
            [
                'name' => 'Crisanto Lopez Uy',
                'email' => 'patient5@clinicsync.test',
                'phone' => '09171234505',
                'dob' => '1989-11-18',
                'sex' => 'male',
                'civil_status' => 'married',
                'blood_type' => 'O-',
                'nationality' => 'Filipino',
                'religion' => 'Roman Catholic',
                'person_type' => 'staff',
                'designation_year_level' => 'Administrative Aide IV',
                'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
                'department' => 'Administration / Clinic / Support Staff',
                'brothers_count' => 2,
                'sisters_count' => 0,
                'last_school_attended' => 'Camiguin Polytechnic State College',
                'last_school_address' => 'Balbagon, Mambajao, Camiguin',
                'address' => 'Agoho, Mambajao, Camiguin',
                'emergency_contact_name' => 'Grace Uy',
                'emergency_contact_phone' => '09185556677',
                'emergency_contact_relationship' => 'Spouse',
                'medical_history_intake' => [
                    'conditions' => ['ulcer_stomach_intestinal'],
                    'others' => null,
                ],
                'family_history_intake' => [
                    'conditions' => ['diabetes', 'kidney_disease'],
                    'others' => null,
                ],
                'personal_social_history' => [
                    'alcohol' => ['enabled' => true, 'details' => '1-2 bottles of beer on weekends'],
                    'tobacco' => ['enabled' => false, 'details' => null],
                    'disability' => ['enabled' => false, 'details' => null],
                    'immunizations' => ['enabled' => true, 'details' => 'Flu shot 2026'],
                    'hospitalizations' => ['enabled' => false, 'details' => null],
                    'allergies' => ['enabled' => false, 'details' => null],
                    'regular_medications' => ['enabled' => false, 'details' => null],
                ],
            ],
            [
                'name' => 'Clarisse Mae Quijano',
                'email' => 'patient6@clinicsync.test',
                'phone' => '09171234506',
                'dob' => '2004-02-11',
                'sex' => 'female',
                'civil_status' => 'single',
                'blood_type' => 'A-',
                'nationality' => 'Filipino',
                'religion' => 'Roman Catholic',
                'person_type' => 'student',
                'designation_year_level' => '3rd Year',
                'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
                'department' => 'IEIT - B.S. in Computer Science (BSCS)',
                'brothers_count' => 1,
                'sisters_count' => 0,
                'last_school_attended' => 'Mambajao National High School',
                'last_school_address' => 'Balbagon, Mambajao, Camiguin',
                'address' => 'Bug-ong, Mambajao, Camiguin',
                'emergency_contact_name' => 'Ramon Quijano',
                'emergency_contact_phone' => '09186667788',
                'emergency_contact_relationship' => 'Father',
                'medical_history_intake' => [
                    'conditions' => ['sleep_difficulty', 'migraine_chronic_headaches'],
                    'others' => null,
                ],
                'family_history_intake' => [
                    'conditions' => ['high_blood_pressure'],
                    'others' => null,
                ],
                'personal_social_history' => [
                    'alcohol' => ['enabled' => false, 'details' => null],
                    'tobacco' => ['enabled' => false, 'details' => null],
                    'disability' => ['enabled' => false, 'details' => null],
                    'immunizations' => ['enabled' => true, 'details' => 'COVID-19 primary + booster'],
                    'hospitalizations' => ['enabled' => false, 'details' => null],
                    'allergies' => ['enabled' => false, 'details' => null],
                    'regular_medications' => ['enabled' => false, 'details' => null],
                ],
            ],
            [
                'name' => 'Paolo Miguel Baculio',
                'email' => 'patient7@clinicsync.test',
                'phone' => '09171234507',
                'dob' => '2005-08-27',
                'sex' => 'male',
                'civil_status' => 'single',
                'blood_type' => 'B+',
                'nationality' => 'Filipino',
                'religion' => 'Roman Catholic',
                'person_type' => 'student',
                'designation_year_level' => '2nd Year',
                'campus' => 'CPSC Tangaro Campus',
                'department' => 'IHM - B.S. in Hospitality Management (BSHM)',
                'brothers_count' => 0,
                'sisters_count' => 3,
                'last_school_attended' => 'Mahinog National High School',
                'last_school_address' => 'Hubangon, Mahinog, Camiguin',
                'address' => 'Benoni, Mahinog, Camiguin',
                'emergency_contact_name' => 'Teresita Baculio',
                'emergency_contact_phone' => '09187778899',
                'emergency_contact_relationship' => 'Mother',
                'medical_history_intake' => [
                    'conditions' => ['arthritis_joints_bone_injury'],
                    'others' => null,
                ],
                'family_history_intake' => [
                    'conditions' => ['heart_disease', 'high_blood_pressure'],
                    'others' => null,
                ],
                'personal_social_history' => [
                    'alcohol' => ['enabled' => false, 'details' => null],
                    'tobacco' => ['enabled' => false, 'details' => null],
                    'disability' => ['enabled' => false, 'details' => null],
                    'immunizations' => ['enabled' => false, 'details' => null],
                    'hospitalizations' => ['enabled' => true, 'details' => 'Right ankle sprain clinic ER visit (2024)'],
                    'allergies' => ['enabled' => false, 'details' => null],
                    'regular_medications' => ['enabled' => false, 'details' => null],
                ],
            ],
            [
                'name' => 'Teresita Flores Navarro',
                'email' => 'patient8@clinicsync.test',
                'phone' => '09171234508',
                'dob' => '1981-05-09',
                'sex' => 'female',
                'civil_status' => 'married',
                'blood_type' => 'O+',
                'nationality' => 'Filipino',
                'religion' => 'Roman Catholic',
                'person_type' => 'faculty',
                'designation_year_level' => 'Assistant Professor I',
                'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
                'department' => 'ITEd - Bachelor of Secondary Education (BSEd)',
                'brothers_count' => 1,
                'sisters_count' => 2,
                'last_school_attended' => 'Xavier University - Ateneo de Cagayan',
                'last_school_address' => 'Corrales Ave, Cagayan de Oro City',
                'address' => 'Tupsan, Mambajao, Camiguin',
                'emergency_contact_name' => 'Arturo Navarro',
                'emergency_contact_phone' => '09188889900',
                'emergency_contact_relationship' => 'Spouse',
                'medical_history_intake' => [
                    'conditions' => ['diabetes', 'thyroid_disease'],
                    'others' => null,
                ],
                'family_history_intake' => [
                    'conditions' => ['diabetes', 'high_blood_pressure'],
                    'others' => null,
                ],
                'personal_social_history' => [
                    'alcohol' => ['enabled' => false, 'details' => null],
                    'tobacco' => ['enabled' => false, 'details' => null],
                    'disability' => ['enabled' => false, 'details' => null],
                    'immunizations' => ['enabled' => true, 'details' => 'Annual flu vaccine (2026)'],
                    'hospitalizations' => ['enabled' => false, 'details' => null],
                    'allergies' => ['enabled' => false, 'details' => null],
                    'regular_medications' => ['enabled' => true, 'details' => 'Metformin 500mg BID with meals'],
                ],
            ],
        ];

        $patients = [];

        foreach ($profiles as $profile) {
            $user = $this->makeUser($profile['name'], $profile['email'], $profile['phone'], Role::Patient);
            $split = PatientIntake::splitName($profile['name']);

            $patient = Patient::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'patient_number' => SequenceGenerator::next(
                        Patient::query()->orderByDesc('id')->value('patient_number'),
                        'PT-',
                    ),
                    'date_of_birth' => $profile['dob'],
                    'sex' => $profile['sex'],
                ],
            );

            $patient->update([
                'first_name' => $split['first_name'],
                'middle_name' => $split['middle_name'] !== '' ? $split['middle_name'] : null,
                'last_name' => $split['last_name'],
                'date_of_birth' => $profile['dob'],
                'sex' => $profile['sex'],
                'civil_status' => $profile['civil_status'],
                'blood_type' => $profile['blood_type'],
                'nationality' => $profile['nationality'],
                'religion' => $profile['religion'],
                'person_type' => $profile['person_type'],
                'designation_year_level' => $profile['designation_year_level'],
                'campus' => $profile['campus'],
                'department' => $profile['department'],
                'brothers_count' => $profile['brothers_count'],
                'sisters_count' => $profile['sisters_count'],
                'last_school_attended' => $profile['last_school_attended'],
                'last_school_address' => $profile['last_school_address'],
                'address' => $profile['address'],
                'emergency_contact_name' => $profile['emergency_contact_name'],
                'emergency_contact_phone' => $profile['emergency_contact_phone'],
                'emergency_contact_relationship' => $profile['emergency_contact_relationship'],
                'medical_history_intake' => $profile['medical_history_intake'],
                'family_history_intake' => $profile['family_history_intake'],
                'personal_social_history' => $profile['personal_social_history'],
            ]);

            $patients[] = $patient->load('user');
        }

        return $patients;
    }

    private function ensurePatientShell(User $user, string $dob, string $sex): Patient
    {
        $split = PatientIntake::splitName($user->name);

        return Patient::firstOrCreate(
            ['user_id' => $user->id],
            [
                'patient_number' => SequenceGenerator::next(
                    Patient::query()->orderByDesc('id')->value('patient_number'),
                    'PT-',
                ),
                'first_name' => $split['first_name'],
                'middle_name' => $split['middle_name'] !== '' ? $split['middle_name'] : null,
                'last_name' => $split['last_name'],
                'date_of_birth' => $dob,
                'sex' => $sex,
                'civil_status' => 'single',
                'address' => 'Mambajao, Camiguin',
            ],
        );
    }

    private function giveSchedules(Physician $physician): void
    {
        foreach ([1, 2, 3, 4, 5, 6] as $day) {
            PhysicianSchedule::firstOrCreate([
                'physician_id' => $physician->id,
                'day_of_week' => $day,
                'start_time' => '08:00',
                'end_time' => '12:00',
            ], ['is_active' => true]);

            PhysicianSchedule::firstOrCreate([
                'physician_id' => $physician->id,
                'day_of_week' => $day,
                'start_time' => '13:00',
                'end_time' => '17:00',
            ], ['is_active' => true]);
        }
    }

    /**
     * @param  array<int, Patient>  $patients
     */
    private function seedClinicalBackground(array $patients): void
    {
        MedicalHistory::firstOrCreate(
            ['patient_id' => $patients[0]->id, 'condition_name' => 'Intermittent Bronchial Asthma'],
            ['type' => 'past_medical', 'year_diagnosed' => 2018, 'status' => 'chronic', 'notes' => 'Mild intermittent; carries rescue inhaler.'],
        );

        MedicalHistory::firstOrCreate(
            ['patient_id' => $patients[2]->id, 'condition_name' => 'Essential Hypertension'],
            ['type' => 'past_medical', 'year_diagnosed' => 2019, 'status' => 'chronic', 'notes' => 'Well-controlled on Losartan 50 mg daily.'],
        );

        MedicalHistory::firstOrCreate(
            ['patient_id' => $patients[2]->id, 'condition_name' => 'Appendectomy'],
            ['type' => 'past_surgical', 'year_diagnosed' => 2016, 'status' => 'resolved', 'notes' => 'Uncomplicated laparoscopic recovery.'],
        );

        MedicalHistory::firstOrCreate(
            ['patient_id' => $patients[7]->id, 'condition_name' => 'Type 2 Diabetes Mellitus'],
            ['type' => 'past_medical', 'year_diagnosed' => 2021, 'status' => 'chronic', 'notes' => 'Maintained on Metformin 500 mg BID + diet.'],
        );

        MedicalHistory::firstOrCreate(
            ['patient_id' => $patients[3]->id, 'condition_name' => 'Childhood Asthma'],
            ['type' => 'past_medical', 'year_diagnosed' => 2014, 'status' => 'resolved', 'notes' => 'No recent exacerbations in past 2 years.'],
        );

        Allergy::firstOrCreate(
            ['patient_id' => $patients[0]->id, 'allergen' => 'Penicillin'],
            ['reaction' => 'Maculopapular skin rash', 'severity' => 'moderate', 'is_active' => true],
        );

        Allergy::firstOrCreate(
            ['patient_id' => $patients[3]->id, 'allergen' => 'Amoxicillin'],
            ['reaction' => 'Skin rash and itching', 'severity' => 'moderate', 'is_active' => true],
        );

        Allergy::firstOrCreate(
            ['patient_id' => $patients[3]->id, 'allergen' => 'Peanuts'],
            ['reaction' => 'Anaphylaxis / airway swelling', 'severity' => 'severe', 'is_active' => true],
        );

        Allergy::firstOrCreate(
            ['patient_id' => $patients[1]->id, 'allergen' => 'Dust mites'],
            ['reaction' => 'Sneezing and watery eyes', 'severity' => 'mild', 'is_active' => false],
        );
    }

    /**
     * Create real viewable PDF and PNG reference files in private storage.
     *
     * @param  array<int, Patient>  $patients
     * @return array<int, PatientAttachment>
     */
    private function seedAttachments(array $patients): array
    {
        $disk = Storage::disk();
        $created = [];

        $specs = [
            [
                'patient' => $patients[0],
                'title' => 'CBC Lab Result — Dec 2026',
                'original_name' => 'cbc-lab-result-dec-2026.pdf',
                'mime_type' => 'application/pdf',
                'content' => $this->buildMinimalPdf('CPSC Outpatient Clinic - CBC Laboratory Summary', [
                    'Patient: Juan Dela Cruz (BSIT 4th Year)',
                    'Hemoglobin: 14.8 g/dL (Normal: 13.5 - 17.5)',
                    'WBC Count: 7.4 x10^9/L (Normal: 4.5 - 11.0)',
                    'Platelets: 248 x10^9/L (Normal: 150 - 450)',
                    'Remarks: Within normal reference limits.',
                ]),
            ],
            [
                'patient' => $patients[0],
                'title' => 'Home Blood Pressure Log',
                'original_name' => 'bp-monitoring-chart.png',
                'mime_type' => 'image/png',
                'content' => $this->buildMinimalPng(),
            ],
            [
                'patient' => $patients[1],
                'title' => 'Annual Physical Clearance Form',
                'original_name' => 'medical-clearance-2026.pdf',
                'mime_type' => 'application/pdf',
                'content' => $this->buildMinimalPdf('Camiguin Polytechnic State College - Medical Clearance', [
                    'Patient: Maria Clara Veloso (BEEd 3rd Year)',
                    'Vision & Hearing: Normal | BP: 112/72 mmHg',
                    'Assessment: Medically fit for academic activities.',
                ]),
            ],
            [
                'patient' => $patients[7],
                'title' => 'Fasting Blood Sugar & HbA1c Report',
                'original_name' => 'fbs-hba1c-report.pdf',
                'mime_type' => 'application/pdf',
                'content' => $this->buildMinimalPdf('Clinical Chemistry - Glycemic Monitoring', [
                    'Patient: Teresita Flores Navarro (Faculty)',
                    'Fasting Blood Sugar: 114 mg/dL',
                    'HbA1c: 6.4% (Good glycemic control on Metformin)',
                ]),
            ],
        ];

        foreach ($specs as $spec) {
            /** @var Patient $patient */
            $patient = $spec['patient'];
            $path = 'patient-attachments/'.$patient->id.'/'.$spec['original_name'];

            if (! $disk->exists($path)) {
                $disk->put($path, $spec['content']);
            }

            $created[] = PatientAttachment::firstOrCreate(
                ['patient_id' => $patient->id, 'original_name' => $spec['original_name']],
                [
                    'uploaded_by' => $patient->user_id,
                    'title' => $spec['title'],
                    'file_path' => $path,
                    'mime_type' => $spec['mime_type'],
                    'file_size' => strlen($spec['content']),
                ],
            );
        }

        return $created;
    }

    /**
     * Seed appointments spanning past 6 days, today's live queue, and upcoming months.
     *
     * @param  array<int, Patient>  $patients
     * @return array<string, Appointment>
     */
    private function seedAppointments(array $patients, Physician $physicianOne, Physician $physicianTwo, User $receptionist): array
    {
        $today = now()->toDateString();
        $nextMonthDay1 = $this->clinicWeekday(now()->addMonthNoOverflow()->startOfMonth()->addDays(4));
        $nextMonthDay2 = $this->clinicWeekday(now()->addMonthNoOverflow()->startOfMonth()->addDays(11));
        $twoMonthsDay1 = $this->clinicWeekday(now()->addMonthsNoOverflow(2)->startOfMonth()->addDays(3));
        $twoMonthsDay2 = $this->clinicWeekday(now()->addMonthsNoOverflow(2)->startOfMonth()->addDays(14));
        $laterThisWeek = $this->clinicWeekday(now()->addDays(2));

        $definitions = [
            // Past 6 days (populates 7-day trend chart & historical Daily Census)
            'past_1' => [$patients[0], $physicianOne, now()->subDays(6)->toDateString(), '09:00', 'online', Appointment::STATUS_COMPLETED, 'Sore throat and low-grade fever'],
            'past_2' => [$patients[1], $physicianTwo, now()->subDays(6)->toDateString(), '10:00', 'walk_in', Appointment::STATUS_COMPLETED, 'Recurring tension headache'],
            'past_3' => [$patients[2], $physicianOne, now()->subDays(5)->toDateString(), '08:30', 'online', Appointment::STATUS_COMPLETED, 'Monthly hypertension follow-up'],
            'past_4' => [$patients[3], $physicianTwo, now()->subDays(5)->toDateString(), '14:00', 'online', Appointment::STATUS_NO_SHOW, 'Allergy clearance follow-up'],
            'past_5' => [$patients[4], $physicianOne, now()->subDays(4)->toDateString(), '09:15', 'walk_in', Appointment::STATUS_COMPLETED, 'Epigastric discomfort after meals'],
            'past_6' => [$patients[5], $physicianTwo, now()->subDays(3)->toDateString(), '11:00', 'online', Appointment::STATUS_COMPLETED, 'Seasonal sneezing and nasal congestion'],
            'past_7' => [$patients[6], $physicianOne, now()->subDays(3)->toDateString(), '13:30', 'online', Appointment::STATUS_CANCELLED, 'Ankle follow-up (rescheduled)'],
            'past_8' => [$patients[7], $physicianOne, now()->subDays(2)->toDateString(), '09:00', 'online', Appointment::STATUS_COMPLETED, 'Fasting blood sugar review'],
            'past_9' => [$patients[1], $physicianOne, now()->subDay()->toDateString(), '10:30', 'online', Appointment::STATUS_COMPLETED, 'Mild dizziness and fatigue'],
            'past_10' => [$patients[6], $physicianTwo, now()->subDay()->toDateString(), '14:30', 'walk_in', Appointment::STATUS_COMPLETED, 'Acute watery stools since morning'],

            // Today's live queue (populates Now calling, Daily capacity, KPIs, status tabs)
            'today_done_1' => [$patients[2], $physicianOne, $today, '08:30', 'online', Appointment::STATUS_COMPLETED, 'Routine BP monitoring & refill'],
            'today_called' => [$patients[0], $physicianOne, $today, '09:00', 'online', Appointment::STATUS_CONFIRMED, 'Recurring headache for three days'],
            'today_conf_1' => [$patients[1], $physicianOne, $today, '09:30', 'online', Appointment::STATUS_CONFIRMED, 'Follow-up on iron supplementation'],
            'today_pend_1' => [$patients[5], $physicianOne, $today, '10:00', 'online', Appointment::STATUS_PENDING, 'Persistent cough and insomnia'],
            'today_walkin' => [$patients[6], $physicianOne, $today, '10:30', 'walk_in', Appointment::STATUS_CONFIRMED, 'Walk-in: sprained right wrist during PE'],
            'today_noshow' => [$patients[7], $physicianTwo, $today, '08:45', 'online', Appointment::STATUS_NO_SHOW, 'Missed morning check-in'],
            'today_conf_2' => [$patients[3], $physicianTwo, $today, '09:15', 'online', Appointment::STATUS_CONFIRMED, 'PE clearance & asthma review'],
            'today_pend_2' => [$patients[4], $physicianTwo, $today, '09:45', 'online', Appointment::STATUS_PENDING, 'Annual physical examination'],

            // Upcoming multi-month schedules (populates "Upcoming schedules by month" cards)
            'up_soon' => [$patients[0], $physicianTwo, $laterThisWeek, '08:30', 'online', Appointment::STATUS_CONFIRMED, 'Laboratory result review'],
            'up_m1_a' => [$patients[1], $physicianOne, $nextMonthDay1, '09:00', 'online', Appointment::STATUS_CONFIRMED, 'Follow-up migraine management'],
            'up_m1_b' => [$patients[7], $physicianOne, $nextMonthDay1, '09:30', 'online', Appointment::STATUS_PENDING, 'Quarterly HbA1c & diabetes review'],
            'up_m1_c' => [$patients[3], $physicianTwo, $nextMonthDay2, '10:00', 'online', Appointment::STATUS_CONFIRMED, 'Immunization follow-up'],
            'up_m2_a' => [$patients[2], $physicianOne, $twoMonthsDay1, '08:30', 'online', Appointment::STATUS_PENDING, 'Quarterly hypertension check'],
            'up_m2_b' => [$patients[4], $physicianTwo, $twoMonthsDay2, '13:30', 'online', Appointment::STATUS_PENDING, 'Annual staff wellness screening'],
        ];

        $seeded = [];

        foreach ($definitions as $key => [$patient, $physician, $date, $time, $source, $status, $complaint]) {
            $startTime = Carbon::parse($time)->format('H:i:s');
            $endTime = Carbon::parse($time)->addMinutes(max(1, (int) $physician->appointment_slot_minutes))->format('H:i:s');

            $existing = Appointment::query()
                ->where('patient_id', $patient->id)
                ->where('physician_id', $physician->id)
                ->forDate($date)
                ->where('start_time', $startTime)
                ->first();

            if ($existing !== null) {
                $seeded[$key] = $existing;

                continue;
            }

            $nextQueue = ((int) Appointment::query()->withTrashed()->forDate($date)->max('queue_number')) + 1;

            $appointment = Appointment::create([
                'patient_id' => $patient->id,
                'physician_id' => $physician->id,
                'appointment_date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'source' => $source,
                'status' => $status,
                'chief_complaint' => $complaint,
                'reason' => $complaint,
                'queue_number' => $nextQueue,
                'booked_by' => $source === 'walk_in' ? $receptionist->id : $patient->user_id,
                'handled_by' => in_array($status, [Appointment::STATUS_COMPLETED, Appointment::STATUS_NO_SHOW, Appointment::STATUS_CANCELLED], true) || $key === 'today_called'
                    ? $receptionist->id
                    : null,
                'called_at' => $key === 'today_called'
                    ? now()->subMinutes(7)
                    : ($status === Appointment::STATUS_COMPLETED ? Carbon::parse($date.' '.$time)->subMinutes(5) : null),
                'started_at' => $status === Appointment::STATUS_COMPLETED ? Carbon::parse($date.' '.$time) : null,
                'finished_at' => $status === Appointment::STATUS_COMPLETED ? Carbon::parse($date.' '.$time)->addMinutes(15) : null,
            ]);

            $seeded[$key] = $appointment;
        }

        return $seeded;
    }

    /**
     * Create realistic clinical encounters, vitals, and e-prescriptions for completed appointments.
     *
     * @param  array<string, Appointment>  $appointments
     * @return array<string, Encounter>
     */
    private function seedEncountersAndPrescriptions(array $appointments, User $administrator): array
    {
        $clinicalCases = [
            'past_1' => [
                'diagnosis' => 'Acute upper respiratory tract infection',
                'code' => 'J06.9',
                'assessment' => 'Mild pharyngeal erythema without exudates; lungs clear bilaterally.',
                'plan' => 'Warm saline gargles, hydration, antipyretic as needed.',
                'notes' => 'Return if fever persists beyond 72 hours.',
                'vitals' => [37.9, 116, 74, 86, 18, 63.0, 170.0, 99],
                'rx' => ['Paracetamol', '500 mg', 'Tablet', '1 tablet', 'Every 6-8 hours PRN fever', 'oral', '5 days', 15, 'Take after meals. Do not exceed 4 tablets daily.'],
            ],
            'past_2' => [
                'diagnosis' => 'Tension-type headache',
                'code' => 'G44.209',
                'assessment' => 'Non-focal neurological exam; mild pericranial muscle tenderness.',
                'plan' => 'Sleep hygiene, screen breaks, oral analgesic PRN.',
                'notes' => 'Advised hydration and stress reduction.',
                'vitals' => [36.6, 110, 70, 76, 16, 54.5, 160.0, 99],
                'rx' => ['Ibuprofen', '400 mg', 'Tablet', '1 tablet', 'Every 8 hours PRN headache', 'oral', '3 days', 9, 'Take with food to avoid stomach upset.'],
            ],
            'past_3' => [
                'diagnosis' => 'Essential (primary) hypertension, controlled',
                'code' => 'I10',
                'assessment' => 'Home BP log averages 128/80 mmHg; no chest pain or edema.',
                'plan' => 'Continue Losartan 50 mg OD, low-sodium diet, brisk walking 30 min/day.',
                'notes' => 'Follow-up in 1 month with repeat BP diary.',
                'vitals' => [36.5, 130, 82, 74, 16, 74.2, 168.0, 98],
                'rx' => ['Losartan Potassium', '50 mg', 'Tablet', '1 tablet', 'Once daily every morning', 'oral', '30 days', 30, 'Monitor blood pressure twice weekly.'],
            ],
            'past_5' => [
                'diagnosis' => 'Acute gastritis without bleeding',
                'code' => 'K29.00',
                'assessment' => 'Mild epigastric tenderness on deep palpation; no rebound or guarding.',
                'plan' => 'Avoid spicy/acidic meals and caffeine; start PPI for 14 days.',
                'notes' => 'Seek urgent care if melena or severe pain develops.',
                'vitals' => [36.7, 122, 78, 80, 18, 68.5, 169.0, 99],
                'rx' => ['Omeprazole', '20 mg', 'Capsule', '1 capsule', 'Once daily before breakfast', 'oral', '14 days', 14, 'Take 30 minutes before first meal of the day.'],
            ],
            'past_6' => [
                'diagnosis' => 'Allergic rhinitis, unspecified',
                'code' => 'J30.9',
                'assessment' => 'Pale boggy nasal turbinates with clear rhinorrhea; clear chest.',
                'plan' => 'Second-generation antihistamine and saline nasal spray.',
                'notes' => 'Identify and minimize dust/pollen triggers.',
                'vitals' => [36.6, 112, 72, 78, 16, 51.0, 158.0, 99],
                'rx' => ['Cetirizine', '10 mg', 'Tablet', '1 tablet', 'Once daily at bedtime', 'oral', '10 days', 10, 'May cause mild drowsiness in some individuals.'],
            ],
            'past_8' => [
                'diagnosis' => 'Type 2 diabetes mellitus without complications',
                'code' => 'E11.9',
                'assessment' => 'HbA1c 6.4% and FBS 114 mg/dL indicate stable glycemic control.',
                'plan' => 'Maintain Metformin 500 mg BID, balanced low-GI meals, repeat labs in 3 months.',
                'notes' => 'Foot inspection normal.',
                'vitals' => [36.5, 126, 80, 76, 16, 61.8, 159.0, 98],
                'rx' => ['Metformin', '500 mg', 'Tablet', '1 tablet', 'Twice daily with meals', 'oral', '30 days', 60, 'Take with breakfast and dinner.'],
            ],
            'past_9' => [
                'diagnosis' => 'Iron deficiency anemia, mild',
                'code' => 'D50.9',
                'assessment' => 'Mild conjunctival pallor; hemodynamically stable.',
                'plan' => 'Continue oral iron with vitamin C to aid absorption; iron-rich diet.',
                'notes' => 'Repeat CBC after 6 weeks.',
                'vitals' => [36.7, 108, 68, 84, 17, 54.0, 160.0, 99],
                'rx' => ['Ferrous Sulfate', '325 mg', 'Tablet', '1 tablet', 'Once daily', 'oral', '30 days', 30, 'Take with orange juice or vitamin C; avoid tea/coffee within 1 hour.'],
            ],
            'past_10' => [
                'diagnosis' => 'Acute gastroenteritis, mild dehydration',
                'code' => 'A09',
                'assessment' => 'Hyperactive bowel sounds, moist mucous membranes, stable vitals.',
                'plan' => 'Oral rehydration salts after every loose stool, bland BRAT diet.',
                'notes' => 'Return immediately for persistent vomiting or high fever.',
                'vitals' => [37.4, 114, 72, 88, 18, 66.0, 171.0, 99],
                'rx' => ['Oral Rehydration Salts (ORS)', '20.5 g', 'Sachet', '1 sachet in 1 L water', 'Sip frequently after loose stools', 'oral', '3 days', 6, 'Discard unused mixed solution after 24 hours.'],
            ],
            'today_done_1' => [
                'diagnosis' => 'Essential hypertension — routine clinic check',
                'code' => 'I10',
                'assessment' => 'BP 124/78 mmHg today; adherent to maintenance antihypertensive.',
                'plan' => 'Continue current regimen and home BP monitoring.',
                'notes' => 'Cleared for regular faculty teaching load.',
                'vitals' => [36.6, 124, 78, 72, 16, 74.0, 168.0, 99],
                'rx' => ['Losartan Potassium', '50 mg', 'Tablet', '1 tablet', 'Once daily every morning', 'oral', '30 days', 30, 'Continue daily without skipping doses.'],
            ],
        ];

        $encounters = [];

        foreach ($clinicalCases as $key => $case) {
            if (! isset($appointments[$key])) {
                continue;
            }

            $appointment = $appointments[$key];
            $timestamp = Carbon::parse($appointment->appointment_date->toDateString().' '.$appointment->start_time);

            $encounter = Encounter::firstOrCreate(
                ['appointment_id' => $appointment->id],
                [
                    'patient_id' => $appointment->patient_id,
                    'physician_id' => $appointment->physician_id,
                    'encounter_number' => SequenceGenerator::next(
                        Encounter::query()->orderByDesc('id')->value('encounter_number'),
                        'ENC-',
                    ),
                    'encountered_at' => $timestamp,
                    'chief_complaint' => $appointment->chief_complaint,
                    'diagnosis' => $case['diagnosis'],
                    'diagnosis_code' => $case['code'],
                    'assessment' => $case['assessment'],
                    'treatment_plan' => $case['plan'],
                    'clinical_notes' => $case['notes'],
                    'status' => Encounter::STATUS_COMPLETED,
                ],
            );

            [$temp, $sys, $dia, $hr, $rr, $wt, $ht, $spo2] = $case['vitals'];

            Vital::firstOrCreate(
                ['encounter_id' => $encounter->id],
                [
                    'temperature_c' => $temp,
                    'systolic_bp' => $sys,
                    'diastolic_bp' => $dia,
                    'heart_rate' => $hr,
                    'respiratory_rate' => $rr,
                    'weight_kg' => $wt,
                    'height_cm' => $ht,
                    'spo2' => $spo2,
                ],
            );

            [$med, $strength, $form, $dosage, $freq, $route, $duration, $qty, $instructions] = $case['rx'];

            Prescription::firstOrCreate(
                ['encounter_id' => $encounter->id, 'medication_name' => $med],
                [
                    'patient_id' => $encounter->patient_id,
                    'physician_id' => $encounter->physician_id,
                    'prescription_number' => SequenceGenerator::next(
                        Prescription::query()->orderByDesc('id')->value('prescription_number'),
                        'RX-',
                    ),
                    'strength' => $strength,
                    'dosage_form' => $form,
                    'dosage' => $dosage,
                    'frequency' => $freq,
                    'route' => $route,
                    'duration' => $duration,
                    'quantity' => $qty,
                    'instructions' => $instructions,
                    'issued_at' => $timestamp->copy()->addMinutes(12),
                ],
            );

            $encounters[$key] = $encounter;
        }

        return $encounters;
    }

    /**
     * Seed realistic in-app notifications (unread and read) without queuing outbound mail/SMS.
     *
     * @param  array<int, Patient>  $patients
     * @param  array<string, Appointment>  $appointments
     */
    private function seedNotifications(array $patients, array $appointments): void
    {
        $entries = [
            [
                'user' => $patients[0]->user,
                'type' => AppointmentConfirmedNotification::class,
                'data' => [
                    'type' => 'appointment_status',
                    'appointment_id' => $appointments['today_called']->id,
                    'status' => Appointment::STATUS_CONFIRMED,
                    'message' => 'Queue #'.$appointments['today_called']->queue_number.' has been called. Please proceed to Dr. Elmer G. Santos.',
                ],
                'read_at' => null,
                'created_at' => now()->subMinutes(7),
            ],
            [
                'user' => $patients[0]->user,
                'type' => AppointmentReminderNotification::class,
                'data' => [
                    'type' => 'appointment_reminder',
                    'appointment_id' => $appointments['up_soon']->id,
                    'message' => 'Reminder: appointment on '.$appointments['up_soon']->appointment_date->isoFormat('MMM D').' at 8:30 AM.',
                ],
                'read_at' => null,
                'created_at' => now()->subHours(3),
            ],
            [
                'user' => $patients[0]->user,
                'type' => AppointmentRescheduledNotification::class,
                'data' => [
                    'type' => 'appointment_rescheduled',
                    'appointment_id' => $appointments['up_soon']->id,
                    'message' => 'Your appointment was moved to '.$appointments['up_soon']->appointment_date->isoFormat('MMM D').' at 8:30 AM. New queue number #'.$appointments['up_soon']->queue_number.'.',
                ],
                'read_at' => now()->subDay(),
                'created_at' => now()->subDays(2),
            ],
            [
                'user' => $patients[1]->user,
                'type' => AppointmentConfirmedNotification::class,
                'data' => [
                    'type' => 'appointment_status',
                    'appointment_id' => $appointments['today_conf_1']->id,
                    'status' => Appointment::STATUS_CONFIRMED,
                    'message' => 'Your appointment today at 9:30 AM is confirmed (Queue #'.$appointments['today_conf_1']->queue_number.').',
                ],
                'read_at' => null,
                'created_at' => now()->subHours(2),
            ],
            [
                'user' => $patients[3]->user,
                'type' => AppointmentConfirmedNotification::class,
                'data' => [
                    'type' => 'appointment_status',
                    'appointment_id' => $appointments['today_conf_2']->id,
                    'status' => Appointment::STATUS_CONFIRMED,
                    'message' => 'Your appointment today at 9:15 AM is confirmed (Queue #'.$appointments['today_conf_2']->queue_number.').',
                ],
                'read_at' => null,
                'created_at' => now()->subHours(1),
            ],
            [
                'user' => $patients[6]->user,
                'type' => AppointmentCancelledNotification::class,
                'data' => [
                    'type' => 'appointment_status',
                    'appointment_id' => $appointments['past_7']->id,
                    'message' => 'Your appointment on '.$appointments['past_7']->appointment_date->isoFormat('MMM D').' at 1:30 PM was cancelled.',
                ],
                'read_at' => now()->subDays(2),
                'created_at' => now()->subDays(3),
            ],
        ];

        foreach ($entries as $entry) {
            $user = $entry['user'];
            $message = $entry['data']['message'];

            $exists = DB::table('notifications')
                ->where('notifiable_type', $user->getMorphClass())
                ->where('notifiable_id', $user->id)
                ->where('type', $entry['type'])
                ->where('data', 'like', '%'.str_replace('"', '', $message).'%')
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => $entry['type'],
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id' => $user->id,
                'data' => json_encode($entry['data'], JSON_THROW_ON_ERROR),
                'read_at' => $entry['read_at'],
                'created_at' => $entry['created_at'],
                'updated_at' => $entry['created_at'],
            ]);
        }
    }

    /**
     * Populate a realistic chronological compliance audit log across all clinic workflows.
     *
     * @param  array<int, Patient>  $patients
     * @param  array<string, Appointment>  $appointments
     * @param  array<string, Encounter>  $encounters
     * @param  array<int, PatientAttachment>  $attachments
     */
    private function seedAuditTrail(
        User $administrator,
        User $receptionist,
        Physician $physicianOne,
        array $patients,
        array $appointments,
        array $encounters,
        array $attachments,
        User $suspendedUser,
    ): void {
        $events = [
            [$patients[0]->user, 'user.registered', $patients[0]->user, null, ['patient_number' => $patients[0]->patient_number], now()->subDays(6)->subHours(3)],
            [$patients[0]->user, 'patient.health_history_updated', $patients[0], null, ['medical_history_intake' => 'updated'], now()->subDays(6)->subHours(2)],
            [$patients[0]->user, 'patient.attachment_uploaded', $attachments[0], null, ['patient_id' => $patients[0]->id, 'mime_type' => 'application/pdf'], now()->subDays(6)->subHour()],
            [$patients[0]->user, 'appointment.booked', $appointments['past_1'], null, ['status' => Appointment::STATUS_PENDING], now()->subDays(6)],
            [$physicianOne->user, 'encounter.created', $encounters['past_1'], null, ['encounter_number' => $encounters['past_1']->encounter_number, 'status' => Encounter::STATUS_COMPLETED], now()->subDays(5)->subHours(4)],
            [$physicianOne->user, 'prescription.issued', $encounters['past_1'], null, ['medication_name' => 'Paracetamol'], now()->subDays(5)->subHours(3)],
            [$physicianOne->user, 'medical_history.recorded', $patients[2], null, ['condition_name' => 'Essential Hypertension'], now()->subDays(5)->subHours(2)],
            [$patients[6]->user, 'appointment.cancelled', $appointments['past_7'], ['status' => Appointment::STATUS_PENDING], ['status' => Appointment::STATUS_CANCELLED], now()->subDays(3)->subHours(2)],
            [$administrator, 'user.status_updated', $suspendedUser, ['is_active' => true], ['is_active' => false], now()->subDays(2)->subHours(5)],
            [$patients[7]->user, 'patient.attachment_uploaded', $attachments[3], null, ['patient_id' => $patients[7]->id, 'mime_type' => 'application/pdf'], now()->subDays(2)->subHours(2)],
            [$physicianOne->user, 'allergy.recorded', $patients[0], null, ['allergen' => 'Penicillin', 'severity' => 'moderate'], now()->subDay()->subHours(4)],
            [$administrator, 'report.census_exported', null, null, ['date' => now()->subDay()->toDateString(), 'row_count' => 2], now()->subDay()->subHour()],
            [$receptionist, 'user.login', $receptionist, null, null, now()->subHours(4)],
            [$physicianOne->user, 'user.login', $physicianOne->user, null, null, now()->subHours(3)->subMinutes(45)],
            [$physicianOne->user, 'encounter.created', $encounters['today_done_1'], null, ['encounter_number' => $encounters['today_done_1']->encounter_number, 'status' => Encounter::STATUS_COMPLETED], now()->subHours(2)],
            [$receptionist, 'appointment.walk_in_registered', $appointments['today_walkin'], null, ['source' => 'walk_in', 'queue_number' => $appointments['today_walkin']->queue_number], now()->subMinutes(35)],
            [$receptionist, 'appointment.called', $appointments['today_called'], null, ['queue_number' => $appointments['today_called']->queue_number], now()->subMinutes(7)],
            [$administrator, 'user.login', $administrator, null, null, now()->subMinutes(2)],
        ];

        foreach ($events as [$actor, $action, $model, $old, $new, $timestamp]) {
            $exists = AuditLog::query()
                ->where('user_id', $actor?->id)
                ->where('action', $action)
                ->where('auditable_type', $model?->getMorphClass())
                ->where('auditable_id', $model?->getKey())
                ->exists();

            if ($exists) {
                continue;
            }

            $log = AuditLogger::log($actor, $action, $model, $old, $new);
            $log->forceFill([
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])->saveQuietly();
        }
    }

    /**
     * Shift any Sunday date forward to Monday so demo bookings always land on clinic days (Mon-Sat).
     */
    private function clinicWeekday(Carbon $date): string
    {
        if ($date->isSunday()) {
            $date = $date->copy()->addDay();
        }

        return $date->toDateString();
    }

    /**
     * Build a lightweight, standards-compliant PDF document readable in any browser viewer.
     *
     * @param  array<int, string>  $lines
     */
    private function buildMinimalPdf(string $heading, array $lines): string
    {
        $escape = static fn (string $text): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);

        $streamLines = [
            'BT',
            '/F1 14 Tf',
            '50 760 Td',
            '('.$escape($heading).') Tj',
            '/F1 11 Tf',
            '0 -28 Td',
        ];

        foreach ($lines as $line) {
            $streamLines[] = '('.$escape($line).') Tj';
            $streamLines[] = '0 -18 Td';
        }

        $streamLines[] = 'ET';
        $stream = implode("\n", $streamLines)."\n";

        $objects = [
            1 => '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj',
            2 => '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj',
            3 => '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj',
            4 => '4 0 obj << /Length '.strlen($stream)." >> stream\n".$stream.'endstream endobj',
            5 => '5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $index => $object) {
            $offsets[$index] = strlen($pdf);
            $pdf .= $object."\n";
        }

        $xrefPos = strlen($pdf);
        $pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n".'0000000000 65535 f '."\n";

        foreach ($objects as $index => $_) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$index])."\n";
        }

        $pdf .= 'trailer << /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\n";
        $pdf .= 'startxref'."\n".$xrefPos."\n%%EOF\n";

        return $pdf;
    }

    /**
     * Build a clean PNG image (clinical BP monitoring sample) using GD when available.
     */
    private function buildMinimalPng(): string
    {
        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(640, 320);

            if ($img !== false) {
                $ivory = imagecolorallocate($img, 250, 248, 244);
                $border = imagecolorallocate($img, 223, 219, 208);
                $indigo = imagecolorallocate($img, 30, 73, 118);
                $ink = imagecolorallocate($img, 24, 32, 29);
                $muted = imagecolorallocate($img, 86, 94, 88);

                imagefilledrectangle($img, 0, 0, 640, 320, $ivory);
                imagerectangle($img, 16, 16, 623, 303, $border);
                imagestring($img, 5, 36, 36, 'CPSC Clinic - Home Blood Pressure Log', $indigo);
                imagestring($img, 3, 36, 66, 'Patient: Juan Dela Cruz (Sample Reference Attachment)', $muted);

                $readings = [
                    'Mon Dec 09  |  118 / 76 mmHg  |  HR 76 bpm  |  Normal',
                    'Wed Dec 11  |  120 / 78 mmHg  |  HR 78 bpm  |  Normal',
                    'Fri Dec 13  |  116 / 74 mmHg  |  HR 74 bpm  |  Normal',
                    'Sun Dec 15  |  118 / 76 mmHg  |  HR 75 bpm  |  Normal',
                ];

                $y = 112;
                foreach ($readings as $row) {
                    imagestring($img, 4, 40, $y, $row, $ink);
                    $y += 38;
                }

                ob_start();
                imagepng($img);
                $bytes = ob_get_clean();
                imagedestroy($img);

                if (is_string($bytes) && $bytes !== '') {
                    return $bytes;
                }
            }
        }

        // Valid 1x1 fallback PNG if GD is unavailable.
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X2dIAAAAASUVORK5CYII=');
    }
}
