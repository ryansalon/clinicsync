<?php

namespace Database\Factories;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => UserFactory::new(),
            'patient_number' => strtoupper('PT-'.fake()->unique()->numerify('######')),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'date_of_birth' => fake()->dateTimeBetween('-80 years', '-1 year')->format('Y-m-d'),
            'sex' => fake()->randomElement(['male', 'female']),
            'civil_status' => fake()->randomElement(['single', 'married', 'widowed']),
            'nationality' => 'Filipino',
            'religion' => 'Roman Catholic',
            'person_type' => 'student',
            'designation_year_level' => '3rd Year',
            'campus' => 'CPSC Main Campus (Balbagon, Mambajao)',
            'department' => 'IEIT - B.S. in Information Technology (BSIT)',
            'brothers_count' => 1,
            'sisters_count' => 1,
            'last_school_attended' => 'Mambajao National High School',
            'last_school_address' => 'Balbagon, Mambajao, Camiguin',
            'address' => fake()->address(),
            'blood_type' => fake()->randomElement(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']),
            'emergency_contact_name' => fake()->name(),
            'emergency_contact_phone' => fake()->numerify('09#########'),
            'emergency_contact_relationship' => fake()->randomElement(['Spouse', 'Parent', 'Sibling', 'Friend']),
            'medical_history_intake' => ['conditions' => [], 'others' => null],
            'family_history_intake' => ['conditions' => [], 'others' => null],
            'personal_social_history' => [
                'alcohol' => ['enabled' => false, 'details' => null],
                'tobacco' => ['enabled' => false, 'details' => null],
                'disability' => ['enabled' => false, 'details' => null],
                'immunizations' => ['enabled' => false, 'details' => null],
                'hospitalizations' => ['enabled' => false, 'details' => null],
                'allergies' => ['enabled' => false, 'details' => null],
                'regular_medications' => ['enabled' => false, 'details' => null],
            ],
        ];
    }

    /**
     * Simulate a newly registered patient who has not yet completed full intake.
     */
    public function incompleteProfile(): static
    {
        return $this->state(fn (array $attributes) => [
            'nationality' => null,
            'civil_status' => null,
            'religion' => null,
            'person_type' => null,
            'designation_year_level' => null,
            'campus' => null,
            'department' => null,
            'brothers_count' => null,
            'sisters_count' => null,
            'last_school_attended' => null,
            'last_school_address' => null,
            'address' => null,
            'blood_type' => null,
            'emergency_contact_name' => null,
            'emergency_contact_phone' => null,
            'emergency_contact_relationship' => null,
            'medical_history_intake' => null,
            'family_history_intake' => null,
            'personal_social_history' => null,
        ]);
    }
}
