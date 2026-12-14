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
}
