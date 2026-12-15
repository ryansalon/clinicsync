<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\PatientAttachment;
use App\Models\Physician;
use App\Services\AuditLogger;
use App\Support\PatientIntake;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    /**
     * Display the account settings page.
     */
    public function edit(Request $request): View
    {
        return view('settings.profile', [
            'user' => $request->user()->load(['patient', 'physician']),
        ]);
    }

    /**
     * Display the dedicated patient profile information, health history, and attachments page.
     */
    public function patientProfile(Request $request): View
    {
        $user = $request->user()->load(['patient.attachments']);

        abort_if($user->patient === null, 404);

        return view('patient.profile', [
            'user' => $user,
            'patient' => $user->patient,
        ]);
    }

    /**
     * Update the signed-in user's name, phone number, photo, and patient profile details.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user()->load(['patient', 'physician']);
        $usingSplitName = $user->patient !== null && ($request->exists('first_name') || $request->exists('last_name'));

        $rules = [
            'phone' => ['nullable', 'string', 'max:30'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
        ];

        if ($usingSplitName) {
            $rules += [
                'first_name' => ['required', 'string', 'max:100'],
                'middle_name' => ['nullable', 'string', 'max:100'],
                'last_name' => ['required', 'string', 'max:100'],
            ];
        } else {
            $rules['name'] = ['required', 'string', 'max:250'];
        }

        if ($user->patient !== null) {
            $rules += [
                'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
                'sex' => ['nullable', 'string', Rule::in(['male', 'female', 'other'])],
                'blood_type' => ['nullable', 'string', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
                'civil_status' => ['nullable', 'string', Rule::in(['single', 'married', 'widowed', 'separated'])],
                'nationality' => ['nullable', 'string', 'max:100'],
                'religion' => ['nullable', 'string', 'max:100'],
                'person_type' => ['nullable', 'string', Rule::in(array_keys(PatientIntake::PERSON_TYPES))],
                'designation_year_level' => ['nullable', 'string', 'max:100'],
                'campus' => ['nullable', 'string', 'max:150'],
                'department' => ['nullable', 'string', 'max:150'],
                'brothers_count' => ['nullable', 'integer', 'min:0', 'max:50'],
                'sisters_count' => ['nullable', 'integer', 'min:0', 'max:50'],
                'last_school_attended' => ['nullable', 'string', 'max:200'],
                'last_school_address' => ['nullable', 'string', 'max:255'],
                'address' => ['nullable', 'string', 'max:500'],
                'emergency_contact_name' => ['nullable', 'string', 'max:255'],
                'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
                'emergency_contact_relationship' => ['nullable', 'string', 'max:50'],
            ];
        }

        $data = $request->validate($rules, [
            'photo.image' => 'The photo must be a JPG, PNG or WebP image.',
            'photo.mimes' => 'The photo must be a JPG, PNG or WebP image.',
            'photo.max' => 'The photo may not be larger than 2 MB.',
        ]);

        $patientFields = [
            'first_name',
            'middle_name',
            'last_name',
            'date_of_birth',
            'sex',
            'blood_type',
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
            'emergency_contact_name',
            'emergency_contact_phone',
            'emergency_contact_relationship',
        ];

        $before = $user->only(['name', 'phone']);
        if ($user->patient !== null) {
            $before['patient'] = $user->patient->only($patientFields);
        }

        if ($usingSplitName) {
            $user->name = trim(implode(' ', array_filter([
                trim((string) $data['first_name']),
                trim((string) ($data['middle_name'] ?? '')),
                trim((string) $data['last_name']),
            ], static fn (string $part): bool => $part !== '')));
        } else {
            $user->name = $data['name'];
        }

        $user->phone = isset($data['phone']) && trim((string) $data['phone']) !== ''
            ? trim((string) $data['phone'])
            : null;

        if ($request->hasFile('photo')) {
            $this->storePhoto($request, $user);
        }

        $user->save();

        if ($user->physician !== null) {
            Physician::flushRosterCache();
        }

        if ($user->patient !== null) {
            $patientUpdates = [];
            foreach ($patientFields as $field) {
                if (! $request->exists($field)) {
                    continue;
                }

                $value = $data[$field] ?? null;

                if (in_array($field, ['brothers_count', 'sisters_count'], true)) {
                    $patientUpdates[$field] = ($value === null || $value === '') ? null : (int) $value;

                    continue;
                }

                $patientUpdates[$field] = is_string($value)
                    ? (trim($value) === '' ? null : trim($value))
                    : $value;
            }

            if ($patientUpdates !== []) {
                $user->patient->update($patientUpdates);
            }
        }

        $after = $user->fresh()->only(['name', 'phone']);
        if ($user->patient !== null) {
            $after['patient'] = $user->patient->fresh()->only($patientFields);
        }

        AuditLogger::log($user, 'user.profile_updated', $user, $before, $after);

        $returnRoute = $request->input('redirect_to') === 'patient.profile' && $user->patient !== null
            ? 'patient.profile'
            : 'profile.edit';

        return redirect()
            ->route($returnRoute)
            ->with('status', 'Your profile has been updated.');
    }

    /**
     * Stream the signed-in user's own profile photo from private storage.
     *
     * Photos are medical-adjacent identity data, so they live on the private
     * disk and are only ever served to the account that owns them.
     */
    public function photo(Request $request): StreamedResponse
    {
        $user = $request->user()->load(['patient', 'physician']);

        $path = $user->patient?->photo_path ?? $user->physician?->photo_path;

        $disk = Storage::disk();

        abort_unless($path !== null && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Change the signed-in user's password.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();

        $user->update(['password' => $request->string('password')]);

        // Invalidate "remember me" tokens and active sessions on every other device
        // so a stolen session cannot survive a password change.
        Auth::logoutOtherDevices((string) $request->input('password'));

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        AuditLogger::log($user, 'user.password_changed', $user);

        return redirect()
            ->route('profile.edit')
            ->with('status', 'Your password has been changed.');
    }

    /**
     * Save the patient's self-reported medical, family, and personal/social intake history.
     */
    public function updateHealthHistory(Request $request): RedirectResponse
    {
        $patient = $request->user()->patient;

        abort_if($patient === null, 403);

        $rules = [
            'medical_conditions' => ['nullable', 'array'],
            'medical_conditions.*' => ['string', Rule::in(array_keys(PatientIntake::MEDICAL_CONDITIONS))],
            'medical_others' => ['nullable', 'string', 'max:500'],
            'family_conditions' => ['nullable', 'array'],
            'family_conditions.*' => ['string', Rule::in(array_keys(PatientIntake::FAMILY_CONDITIONS))],
            'family_others' => ['nullable', 'string', 'max:500'],
            'personal_social' => ['nullable', 'array'],
        ];

        foreach (array_keys(PatientIntake::PERSONAL_SOCIAL_QUESTIONS) as $key) {
            $rules["personal_social.{$key}.enabled"] = ['nullable', 'boolean'];
            $rules["personal_social.{$key}.details"] = ['nullable', 'string', 'max:500'];
        }

        $data = $request->validate($rules);

        $medicalConditions = array_values(array_unique($data['medical_conditions'] ?? []));
        $medicalOthers = in_array('others', $medicalConditions, true) && filled($data['medical_others'] ?? null)
            ? trim((string) $data['medical_others'])
            : null;

        $familyConditions = array_values(array_unique($data['family_conditions'] ?? []));
        $familyOthers = in_array('others', $familyConditions, true) && filled($data['family_others'] ?? null)
            ? trim((string) $data['family_others'])
            : null;

        $personalSocial = [];
        foreach (array_keys(PatientIntake::PERSONAL_SOCIAL_QUESTIONS) as $key) {
            $enabled = filter_var($data['personal_social'][$key]['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $rawDetails = trim((string) ($data['personal_social'][$key]['details'] ?? ''));

            $personalSocial[$key] = [
                'enabled' => $enabled,
                'details' => $enabled && $rawDetails !== '' ? $rawDetails : null,
            ];
        }

        $patient->update([
            'medical_history_intake' => [
                'conditions' => $medicalConditions,
                'others' => $medicalOthers,
            ],
            'family_history_intake' => [
                'conditions' => $familyConditions,
                'others' => $familyOthers,
            ],
            'personal_social_history' => $personalSocial,
        ]);

        AuditLogger::log($request->user(), 'patient.health_history_updated', $patient);

        return redirect()
            ->route('patient.profile')
            ->with('status', 'Your health history has been updated.');
    }

    /**
     * Store a private medical reference file or image uploaded by the patient.
     */
    public function storeAttachment(Request $request): RedirectResponse
    {
        $patient = $request->user()->patient;

        abort_if($patient === null, 403);

        if ($patient->attachments()->count() >= PatientAttachment::MAX_PER_PATIENT) {
            throw ValidationException::withMessages([
                'attachment' => 'You can store up to '.PatientAttachment::MAX_PER_PATIENT.' reference files. Remove an older file before uploading another.',
            ]);
        }

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:150'],
            'attachment' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'attachment.mimes' => 'Reference attachments must be a PDF, JPG, PNG, or WebP file.',
            'attachment.max' => 'Reference attachments may not be larger than 5 MB.',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('attachment');
        $stored = $this->storePrivateAttachment($file, $patient->id);

        $attachment = $patient->attachments()->create([
            'uploaded_by' => $request->user()->id,
            'title' => isset($data['title']) && trim($data['title']) !== '' ? trim($data['title']) : null,
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $stored['path'],
            'mime_type' => $stored['mime_type'],
            'file_size' => $stored['size'],
        ]);

        AuditLogger::log($request->user(), 'patient.attachment_uploaded', $attachment, null, [
            'patient_id' => $patient->id,
            'mime_type' => $attachment->mime_type,
            'file_size' => $attachment->file_size,
        ]);

        return redirect()
            ->route('patient.profile')
            ->with('status', 'Reference file uploaded.');
    }

    /**
     * Stream one of the signed-in patient's own reference attachments.
     */
    public function showAttachment(Request $request, PatientAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->patient_id === $request->user()->patient?->id, 404);

        return self::streamAttachment($attachment, $request->boolean('download'));
    }

    /**
     * Remove one of the signed-in patient's own reference attachments.
     */
    public function destroyAttachment(Request $request, PatientAttachment $attachment): RedirectResponse
    {
        abort_unless($attachment->patient_id === $request->user()->patient?->id, 404);

        Storage::disk()->delete($attachment->file_path);

        AuditLogger::log($request->user(), 'patient.attachment_deleted', $attachment, [
            'patient_id' => $attachment->patient_id,
            'mime_type' => $attachment->mime_type,
        ]);

        $attachment->delete();

        return redirect()
            ->route('patient.profile')
            ->with('status', 'Reference file removed.');
    }

    /**
     * Stream a private patient reference attachment with safe headers.
     */
    public static function streamAttachment(PatientAttachment $attachment, bool $download = false): StreamedResponse
    {
        $disk = Storage::disk();

        abort_unless($disk->exists($attachment->file_path), 404);

        $safeName = preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($attachment->original_name)) ?: 'attachment';
        $headers = [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($download) {
            return $disk->download($attachment->file_path, $safeName, $headers);
        }

        return $disk->response($attachment->file_path, $safeName, $headers);
    }

    /**
     * Persist an uploaded reference file on the private disk, stripping EXIF metadata from raster images.
     *
     * @return array{path: string, mime_type: string, size: int}
     */
    private function storePrivateAttachment(UploadedFile $file, int $patientId): array
    {
        $disk = Storage::disk();
        $directory = 'patient-attachments/'.$patientId;
        $mimeType = (string) ($file->getMimeType() ?: 'application/octet-stream');

        if (str_starts_with($mimeType, 'image/') && function_exists('imagecreatefromstring')) {
            $raw = @file_get_contents($file->getRealPath());
            $image = $raw !== false ? @imagecreatefromstring($raw) : false;

            if ($image !== false) {
                ob_start();
                imagejpeg($image, null, 88);
                $encoded = ob_get_clean();
                imagedestroy($image);

                if (is_string($encoded) && $encoded !== '') {
                    $path = $directory.'/'.preg_replace('/\.[^.]+$/', '.jpg', $file->hashName());
                    $disk->put($path, $encoded);

                    return [
                        'path' => $path,
                        'mime_type' => 'image/jpeg',
                        'size' => strlen($encoded),
                    ];
                }
            }
        }

        $path = $file->store($directory);

        return [
            'path' => $path,
            'mime_type' => $mimeType,
            'size' => (int) $file->getSize(),
        ];
    }

    /**
     * Persist the uploaded photo on the linked patient/physician profile.
     *
     * @param  array<string, mixed>  $data
     */
    private function storePhoto(Request $request, $user): void
    {
        $profile = $user->patient ?? $user->physician;

        if ($profile === null) {
            return;
        }

        $disk = Storage::disk();

        if ($profile->photo_path !== null) {
            $disk->delete($profile->photo_path);
        }

        $file = $request->file('photo');
        $raw = @file_get_contents($file->getRealPath());

        // Re-encode raster images through GD when available to strip EXIF metadata.
        if ($raw !== false && function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring($raw);

            if ($image !== false) {
                ob_start();
                imagejpeg($image, null, 88);
                $encoded = ob_get_clean();
                imagedestroy($image);

                if (is_string($encoded) && $encoded !== '') {
                    $path = 'photos/'.$file->hashName();
                    $path = preg_replace('/\.[^.]+$/', '.jpg', $path) ?? $path.'.jpg';
                    $disk->put($path, $encoded);
                    $profile->photo_path = $path;
                    $profile->save();

                    return;
                }
            }
        }

        $profile->photo_path = $file->store('photos');
        $profile->save();
    }
}
