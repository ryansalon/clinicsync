<?php

namespace App\Support;

class PatientIntake
{
    /**
     * Person type options for clinic patients.
     *
     * @var array<string, string>
     */
    public const PERSON_TYPES = [
        'student' => 'Student',
        'faculty' => 'Faculty',
        'staff' => 'Staff',
        'visitor' => 'Visitor / Dependent',
    ];

    /**
     * Suggested CPSC campus options for the campus input.
     *
     * @var array<int, string>
     */
    public const CAMPUSES = [
        'CPSC Main Campus (Balbagon, Mambajao)',
        'CPSC Catarman Campus',
        'CPSC Tangaro Campus',
    ];

    /**
     * Suggested college / program options for the department input.
     *
     * @var array<int, string>
     */
    public const DEPARTMENTS = [
        'IEIT - B.S. in Information Technology (BSIT)',
        'IEIT - B.S. in Computer Science (BSCS)',
        'IEIT - B.S. in Electrical Engineering (BSEE)',
        'IAG - B.S. in Agriculture (BSA)',
        'ICJE - B.S. in Criminology (BSCRIM)',
        'ITEd - Bachelor of Elementary Education (BEEd)',
        'ITEd - Bachelor of Secondary Education (BSEd)',
        'IHM - B.S. in Hospitality Management (BSHM)',
        'Administration / Clinic / Support Staff',
    ];

    /**
     * Split a combined display name into first, middle, and last parts for form prefill.
     *
     * @return array{first_name: string, middle_name: string, last_name: string}
     */
    public static function splitName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName)) ?: [];
        $count = count($parts);

        if ($count === 0) {
            return ['first_name' => '', 'middle_name' => '', 'last_name' => ''];
        }

        if ($count === 1) {
            return ['first_name' => $parts[0], 'middle_name' => '', 'last_name' => ''];
        }

        if ($count === 2) {
            return ['first_name' => $parts[0], 'middle_name' => '', 'last_name' => $parts[1]];
        }

        return [
            'first_name' => $parts[0],
            'middle_name' => implode(' ', array_slice($parts, 1, -1)),
            'last_name' => $parts[$count - 1],
        ];
    }

    /**
     * Patient-reported personal medical history checklist.
     *
     * @var array<string, string>
     */
    public const MEDICAL_CONDITIONS = [
        'anemia_blood_disorder' => 'Anemia/Blood Disorder',
        'asthma' => 'Asthma',
        'anxiety_depression_suicide_ideation' => 'Anxiety/Depression/Suicide Ideation',
        'alcohol_drug_problem_depression' => 'Alcohol/Drug Problem/Depression',
        'arthritis_joints_bone_injury' => 'Arthritis/Joints/Bone Injury Problem',
        'chickenpox' => 'Chickenpox',
        'convulsions_seizures' => 'Convulsions/Seizures',
        'cholesterol_problems' => 'Cholesterol Problems',
        'cancer' => 'Cancer',
        'depression_mood_disorders' => 'Depression/Mood Disorders',
        'diabetes' => 'Diabetes',
        'ent_problems' => 'Ear/Nose/Throat Problems',
        'eating_disorder' => 'Eating Disorder',
        'gallbladder_stones' => 'Gallbladder Stones',
        'hepatitis' => 'Hepatitis',
        'heart_disease' => 'Heart Disease',
        'high_blood_pressure' => 'High Blood Pressure',
        'hiv_aids_stds' => 'HIV/AIDS/STDs',
        'learning_disabilities' => 'Learning Disabilities',
        'kidney_stones_problems' => 'Kidney Stones/Kidney Problems',
        'measles' => 'Measles',
        'migraine_chronic_headaches' => 'Migraine/Chronic Headaches',
        'pneumonia' => 'Pneumonia',
        'poliomyelitis' => 'Poliomyelitis',
        'tuberculosis' => 'Tuberculosis',
        'lung_problems' => 'Lung Problems',
        'psychological_psychiatric' => 'Psychological/Psychiatric Problems',
        'sleep_difficulty' => 'Sleep Difficulty',
        'ulcer_stomach_intestinal' => 'Ulcer/Stomach/Intestinal Problems',
        'skin_disease' => 'Skin Disease',
        'stroke' => 'Stroke',
        'thyroid_disease' => 'Thyroid Disease',
        'others' => 'Others',
    ];

    /**
     * Family / blood relatives history checklist.
     *
     * @var array<string, string>
     */
    public const FAMILY_CONDITIONS = [
        'heart_disease' => 'Heart Disease',
        'asthma' => 'Asthma',
        'high_blood_pressure' => 'High Blood Pressure',
        'tuberculosis' => 'Tuberculosis',
        'kidney_disease' => 'Kidney Disease',
        'neurologic_problems' => 'Neurologic Problems',
        'diabetes' => 'Diabetes',
        'cancer' => 'Cancer',
        'bleeding_problems' => 'Bleeding Problems',
        'convulsions_seizures' => 'Convulsions/Seizures',
        'alcohol_drug_problem_depression' => 'Alcohol/Drug Problem/Depression',
        'others' => 'Others',
    ];

    /**
     * Personal & social history yes/no toggle questions with conditional detail prompt.
     *
     * @var array<string, array{label: string, short: string, placeholder: string}>
     */
    public const PERSONAL_SOCIAL_QUESTIONS = [
        'alcohol' => [
            'label' => 'Do you drink alcohol? (How often and how many drinks per occasion?)',
            'short' => 'Alcohol use',
            'placeholder' => 'e.g. Only on occasions, 2–3 drinks',
        ],
        'tobacco' => [
            'label' => 'Do you use cigarettes or smokeless tobacco products?',
            'short' => 'Tobacco / smoking',
            'placeholder' => 'e.g. Sticks per day and duration',
        ],
        'disability' => [
            'label' => 'Do you have any physical/special conditions that require special treatment? If yes, what disability do you have?',
            'short' => 'Physical / special conditions',
            'placeholder' => 'Specify condition or disability',
        ],
        'immunizations' => [
            'label' => 'Do you have any recent immunizations/vaccinations?',
            'short' => 'Recent immunizations',
            'placeholder' => 'e.g. COVID-19 vaccine (Pfizer), flu shot',
        ],
        'hospitalizations' => [
            'label' => 'Do you have any recent or past hospitalizations/surgical operations undergone? Specify:',
            'short' => 'Hospitalizations / surgeries',
            'placeholder' => 'Specify procedure or reason and year',
        ],
        'allergies' => [
            'label' => 'Do you have any food and drug allergies?',
            'short' => 'Reported food / drug allergies',
            'placeholder' => 'e.g. Seafood, penicillin, ibuprofen',
        ],
        'regular_medications' => [
            'label' => 'Do you take any medications on a regular basis?',
            'short' => 'Regular medications',
            'placeholder' => 'List medication names and schedule',
        ],
    ];

    /**
     * Return human-readable labels for ticked checklist entries.
     *
     * @param  array<string, mixed>|null  $intake
     * @param  array<string, string>  $catalog
     * @return array<int, string>
     */
    public static function selectedLabels(?array $intake, array $catalog): array
    {
        $conditions = is_array($intake['conditions'] ?? null) ? $intake['conditions'] : [];
        $others = trim((string) ($intake['others'] ?? ''));
        $labels = [];

        foreach ($conditions as $key) {
            if (! is_string($key) || ! isset($catalog[$key])) {
                continue;
            }

            if ($key === 'others' && $others !== '') {
                $labels[] = 'Others: '.$others;

                continue;
            }

            $labels[] = $catalog[$key];
        }

        return $labels;
    }

    /**
     * Return all switched-on personal & social history entries with their labels and details.
     *
     * @param  array<string, mixed>|null  $history
     * @return array<int, array{key: string, label: string, short: string, details: ?string}>
     */
    public static function activePersonalSocial(?array $history): array
    {
        $items = [];

        foreach (self::PERSONAL_SOCIAL_QUESTIONS as $key => $meta) {
            $entry = $history[$key] ?? null;

            if (! is_array($entry) || empty($entry['enabled'])) {
                continue;
            }

            $details = trim((string) ($entry['details'] ?? ''));

            $items[] = [
                'key' => $key,
                'label' => $meta['label'],
                'short' => $meta['short'],
                'details' => $details !== '' ? $details : null,
            ];
        }

        return $items;
    }

    /**
     * Determine whether any patient-reported intake data has been filled out.
     *
     * @param  array<string, mixed>|null  $medical
     * @param  array<string, mixed>|null  $family
     * @param  array<string, mixed>|null  $personalSocial
     */
    public static function hasAny(?array $medical, ?array $family, ?array $personalSocial): bool
    {
        return self::selectedLabels($medical, self::MEDICAL_CONDITIONS) !== []
            || self::selectedLabels($family, self::FAMILY_CONDITIONS) !== []
            || self::activePersonalSocial($personalSocial) !== [];
    }

    /**
     * Return patient-reported food/drug allergy text when switched on in personal/social intake.
     *
     * @param  array<string, mixed>|null  $personalSocial
     */
    public static function reportedAllergy(?array $personalSocial): ?string
    {
        $entry = $personalSocial['allergies'] ?? null;

        if (! is_array($entry) || empty($entry['enabled'])) {
            return null;
        }

        $details = trim((string) ($entry['details'] ?? ''));

        return $details !== '' ? $details : 'Patient reported food or drug allergies — confirm details during consultation.';
    }
}
