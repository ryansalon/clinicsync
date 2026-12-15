<?php

namespace App\Models;

use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'patient_number',
        'first_name',
        'middle_name',
        'last_name',
        'date_of_birth',
        'sex',
        'civil_status',
        'nationality',
        'religion',
        'person_type',
        'designation_year_level',
        'campus',
        'department',
        'brothers_count',
        'sisters_count',
        'last_school_attended',
        'last_school_address',
        'address',
        'blood_type',
        'emergency_contact_name',
        'emergency_contact_phone',
        'emergency_contact_relationship',
        'guardian_name',
        'guardian_phone',
        'photo_path',
        'medical_history_intake',
        'family_history_intake',
        'personal_social_history',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'brothers_count' => 'integer',
            'sisters_count' => 'integer',
            'medical_history_intake' => 'array',
            'family_history_intake' => 'array',
            'personal_social_history' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function encounters(): HasMany
    {
        return $this->hasMany(Encounter::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function medicalHistories(): HasMany
    {
        return $this->hasMany(MedicalHistory::class);
    }

    public function allergies(): HasMany
    {
        return $this->hasMany(Allergy::class);
    }

    public function activeAllergies(): HasMany
    {
        return $this->allergies()->where('is_active', true);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PatientAttachment::class)->latest();
    }

    public function getAgeAttribute(): ?int
    {
        return $this->date_of_birth?->age;
    }

    /**
     * Required profile sections/fields that are still blank on the patient's intake record.
     *
     * @return list<string>
     */
    public function missingProfileFields(): array
    {
        $missing = [];
        $user = $this->relationLoaded('user') ? $this->user : $this->user()->first();

        $requiredFields = [
            'first_name' => 'First name',
            'last_name' => 'Last name',
            'date_of_birth' => 'Date of birth',
            'sex' => 'Gender',
            'nationality' => 'Nationality',
            'civil_status' => 'Civil status',
            'religion' => 'Religion',
            'person_type' => 'Person type',
            'designation_year_level' => 'Designation / Year level',
            'campus' => 'Campus',
            'department' => 'Department',
            'last_school_attended' => 'Name of school last attended',
            'last_school_address' => 'Address of school last attended',
            'blood_type' => 'Blood type',
            'address' => 'Residential address',
            'emergency_contact_name' => 'Emergency contact name',
            'emergency_contact_phone' => 'Emergency contact phone',
            'emergency_contact_relationship' => 'Emergency contact relationship',
        ];

        foreach ($requiredFields as $attribute => $label) {
            if (blank($this->{$attribute})) {
                $missing[] = $label;
            }
        }

        if (blank($user?->phone)) {
            $missing[] = 'Contact number';
        }

        if ($this->brothers_count === null) {
            $missing[] = 'No. of brothers';
        }

        if ($this->sisters_count === null) {
            $missing[] = 'No. of sisters';
        }

        if (! $this->hasCompletedHealthHistory()) {
            $missing[] = 'Health history (Medical, Family & Personal/Social)';
        }

        return $missing;
    }

    public function hasCompletedHealthHistory(): bool
    {
        return $this->medical_history_intake !== null
            && $this->family_history_intake !== null
            && $this->personal_social_history !== null;
    }

    public function hasCompletedBasicInfo(): bool
    {
        $missing = $this->missingProfileFields();

        return $missing === []
            || $missing === ['Health history (Medical, Family & Personal/Social)'];
    }

    public function hasCompletedProfile(): bool
    {
        return $this->missingProfileFields() === [];
    }

    /**
     * Whether the patient already has prior completed clinic visits or consultations.
     */
    public function isReturning(): bool
    {
        $encountersCount = $this->getAttribute('encounters_count');
        $completedCount = $this->getAttribute('completed_appointments_count');

        if ($encountersCount !== null || $completedCount !== null) {
            return ((int) $encountersCount) > 0 || ((int) $completedCount) > 0;
        }

        return $this->encounters()->exists()
            || $this->appointments()->where('status', Appointment::STATUS_COMPLETED)->exists();
    }

    /**
     * New patients must finish their full profile intake before booking their first appointment;
     * returning patients with prior visits can book directly.
     */
    public function requiresProfileCompletionBeforeBooking(): bool
    {
        if ($this->isReturning()) {
            return false;
        }

        return ! $this->hasCompletedProfile();
    }

    public function visitStatusLabel(): string
    {
        return $this->isReturning() ? 'Returning' : 'Newcomer';
    }
}
