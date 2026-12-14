<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    /** Clinical narrative, PHI, and secret fields masked so audit logs record what changed without duplicating sensitive data. */
    private const REDACTED_FIELDS = [
        'chief_complaint',
        'reason',
        'diagnosis',
        'diagnosis_code',
        'assessment',
        'treatment_plan',
        'clinical_notes',
        'instructions',
        'allergen',
        'reaction',
        'condition_name',
        'medication_name',
        'strength',
        'dosage',
        'frequency',
        'duration',
        'notes',
        'blood_type',
        'address',
        'phone',
        'emergency_contact_name',
        'emergency_contact_phone',
        'emergency_contact_relationship',
        'last_school_address',
        'medical_history_intake',
        'family_history_intake',
        'personal_social_history',
        'details',
        'others',
        'password',
        'remember_token',
    ];

    public static function log(?User $user, string $action, ?Model $model = null, ?array $old = null, ?array $new = null): AuditLog
    {
        return AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'auditable_type' => $model?->getMorphClass(),
            'auditable_id' => $model?->getKey(),
            'old_values' => self::redact($old),
            'new_values' => self::redact($new),
            'ip_address' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 255),
        ]);
    }

    /**
     * Recursively redact sensitive clinical, PII, and secret keys from audit payloads.
     *
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private static function redact(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::redact($value);

                continue;
            }

            if (is_string($key) && in_array($key, self::REDACTED_FIELDS, true) && $value !== null && $value !== '') {
                $values[$key] = '[redacted]';
            }
        }

        return $values;
    }
}
