@extends('layouts.app')

@section('title', 'Profile information')

@section('content')
    @php
        $photoPath = $patient->photo_path;
        $split = \App\Support\PatientIntake::splitName($user->name);

        $firstName = old('first_name', $patient->first_name ?: $split['first_name']);
        $middleName = old('middle_name', $patient->middle_name ?? $split['middle_name']);
        $lastName = old('last_name', $patient->last_name ?: $split['last_name']);

        $basicInfoErrorKeys = [
            'first_name', 'middle_name', 'last_name', 'date_of_birth', 'sex', 'phone',
            'nationality', 'civil_status', 'religion', 'person_type', 'designation_year_level',
            'campus', 'department', 'brothers_count', 'sisters_count',
            'last_school_attended', 'last_school_address', 'blood_type', 'address',
            'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship', 'photo',
        ];
        $requiresProfileCompletion = $patient->requiresProfileCompletionBeforeBooking();
        $missingProfileFields = $patient->missingProfileFields();
        $basicInfoComplete = $patient->hasCompletedBasicInfo();
        $healthHistoryComplete = $patient->hasCompletedHealthHistory();

        $basicInfoEditing = $errors->hasAny($basicInfoErrorKeys) || ($requiresProfileCompletion && ! $basicInfoComplete);

        $healthHistoryEditing = $errors->hasAny(['medical_conditions', 'medical_conditions.*', 'medical_others', 'family_conditions', 'family_conditions.*', 'family_others'])
            || collect($errors->keys())->contains(fn (string $key): bool => str_starts_with($key, 'personal_social.'))
            || ($requiresProfileCompletion && $basicInfoComplete && ! $healthHistoryComplete);

        $medicalSaved = $patient->medical_history_intake ?? [];
        $selectedMedical = old('medical_conditions', is_array($medicalSaved['conditions'] ?? null) ? $medicalSaved['conditions'] : []);
        $medicalOthers = old('medical_others', $medicalSaved['others'] ?? '');

        $familySaved = $patient->family_history_intake ?? [];
        $selectedFamily = old('family_conditions', is_array($familySaved['conditions'] ?? null) ? $familySaved['conditions'] : []);
        $familyOthers = old('family_others', $familySaved['others'] ?? '');

        $personalSocialSaved = $patient->personal_social_history ?? [];
        $attachments = $patient->attachments;
    @endphp

    <x-page-header title="Profile information"
                   description="Basic information, emergency contact, health history, and reference files shared with your attending physician.">
        <x-slot:actions>
            @if (! $requiresProfileCompletion)
                <a href="{{ route('patient.appointments.create') }}" class="btn btn-primary">
                    <x-icon name="plus" class="h-4 w-4" />
                    Book an appointment
                </a>
            @endif
            <a href="{{ route('profile.edit') }}" class="btn btn-secondary">
                <x-icon name="lock" class="h-4 w-4" />
                Account &amp; password
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($requiresProfileCompletion)
        <x-alert type="warning" class="mb-5" title="Complete your profile before booking your first appointment">
            <p class="text-sm">
                Complete Step 1 and Step 2 below in order so none of your edits are lost. Once saved, you can book appointments directly.
            </p>
            <ol class="mt-2.5 flex flex-wrap items-center gap-2 text-xs font-semibold">
                <li class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 {{ $basicInfoComplete ? 'border-ok-border bg-ok-tint text-ok' : 'border-warn-border bg-surface text-bright' }}">
                    <x-icon :name="$basicInfoComplete ? 'check-circle' : 'pencil'" class="h-3.5 w-3.5 shrink-0" />
                    Step 1: Basic information {{ $basicInfoComplete ? '(Done)' : '(Open below)' }}
                </li>
                <li class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 {{ $healthHistoryComplete ? 'border-ok-border bg-ok-tint text-ok' : ($basicInfoComplete ? 'border-warn-border bg-surface text-bright' : 'border-hairline bg-surface-subtle text-meta') }}">
                    <x-icon :name="$healthHistoryComplete ? 'check-circle' : 'clipboard'" class="h-3.5 w-3.5 shrink-0" />
                    Step 2: Health history {{ $healthHistoryComplete ? '(Done)' : ($basicInfoComplete ? '(Open below)' : '(Next)') }}
                </li>
            </ol>
            @if ($missingProfileFields !== [])
                <p class="mt-2 text-xs text-read">
                    <span class="font-semibold">Still needed ({{ count($missingProfileFields) }}):</span>
                    {{ implode(', ', $missingProfileFields) }}.
                </p>
            @endif
        </x-alert>
    @endif

    {{-- Sticky section index --}}
    <nav aria-label="Profile sections"
         class="sticky top-0 z-20 -mx-4 -mt-2 mb-5 flex items-center gap-2 overflow-x-auto border-b border-hairline bg-canvas/95 px-4 py-2.5 backdrop-blur-xs sm:-mx-6 sm:px-6">
        <a href="#basic-info" class="chip min-h-11 shrink-0 bg-surface hover:border-brand hover:text-brand md:min-h-9">
            <x-icon name="user" class="h-3.5 w-3.5 text-meta" />
            Basic info
        </a>
        <a href="#medical-history" class="chip min-h-11 shrink-0 bg-surface hover:border-brand hover:text-brand md:min-h-9">
            <x-icon name="clipboard" class="h-3.5 w-3.5 text-meta" />
            Medical history
        </a>
        <a href="#family-history" class="chip min-h-11 shrink-0 bg-surface hover:border-brand hover:text-brand md:min-h-9">
            <x-icon name="users" class="h-3.5 w-3.5 text-meta" />
            Family history
        </a>
        <a href="#personal-social" class="chip min-h-11 shrink-0 bg-surface hover:border-brand hover:text-brand md:min-h-9">
            <x-icon name="heart-pulse" class="h-3.5 w-3.5 text-meta" />
            Personal &amp; social
        </a>
        <a href="#reference-attachments" class="chip min-h-11 shrink-0 bg-surface hover:border-brand hover:text-brand md:min-h-9">
            <x-icon name="document" class="h-3.5 w-3.5 text-meta" />
            Attachments ({{ $attachments->count() }})
        </a>
    </nav>

    {{-- Basic information (view-first with Edit toggle, matching clinic intake layout) --}}
    <form id="basic-info" method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data"
          data-edit-section data-edit-initial="{{ $basicInfoEditing ? 'true' : 'false' }}"
          class="card scroll-mt-20">
        @csrf
        @method('PATCH')
        <input type="hidden" name="redirect_to" value="patient.profile">

        <div class="card-header flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <x-card-title>Basic information</x-card-title>
                <span class="cs-num font-mono text-xs font-semibold text-brand">Record #{{ $patient->patient_number }}</span>
                <x-patient-visit-badge :patient="$patient" />
            </div>

            <div class="flex items-center gap-2">
                <button type="button" data-edit-start class="btn btn-secondary btn-sm {{ $basicInfoEditing ? 'hidden' : '' }}">
                    <x-icon name="pencil" class="h-3.5 w-3.5" />
                    Edit
                </button>
                <button type="button" data-edit-cancel data-edit-only class="btn btn-ghost btn-sm {{ $basicInfoEditing ? '' : 'hidden' }}">
                    Cancel
                </button>
                <button type="submit" data-edit-only class="btn btn-primary btn-sm {{ $basicInfoEditing ? '' : 'hidden' }}">
                    <x-icon name="check" class="h-3.5 w-3.5" />
                    Save changes
                </button>
            </div>
        </div>

        <div class="card-body space-y-6">
            <fieldset class="space-y-4">
                <legend class="section-title">Identity &amp; contact</legend>

                {{-- Row 1: First name, Middle name, Last name --}}
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="first_name" class="label">First name <span class="text-danger">*</span></label>
                    <input id="first_name" type="text" name="first_name" value="{{ $firstName }}" required
                           data-editable-field @disabled(! $basicInfoEditing)
                           autocomplete="given-name"
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('first_name') input-invalid @enderror"
                           placeholder="First name">
                    @error('first_name')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="middle_name" class="label">Middle name</label>
                    <input id="middle_name" type="text" name="middle_name" value="{{ $middleName }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           autocomplete="additional-name"
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('middle_name') input-invalid @enderror"
                           placeholder="Middle name">
                    @error('middle_name')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="last_name" class="label">Last name <span class="text-danger">*</span></label>
                    <input id="last_name" type="text" name="last_name" value="{{ $lastName }}" required
                           data-editable-field @disabled(! $basicInfoEditing)
                           autocomplete="family-name"
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('last_name') input-invalid @enderror"
                           placeholder="Last name">
                    @error('last_name')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Row 2: Date of Birth, Gender, Contact Number --}}
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="date_of_birth" class="label">Date of Birth <span class="text-danger">*</span></label>
                    <input id="date_of_birth" type="date" name="date_of_birth"
                           value="{{ old('date_of_birth', $patient->date_of_birth?->toDateString()) }}"
                           max="{{ now()->toDateString() }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input cs-num disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('date_of_birth') input-invalid @enderror">
                    @error('date_of_birth')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="sex" class="label">Gender <span class="text-danger">*</span></label>
                    <select id="sex" name="sex" data-editable-field @disabled(! $basicInfoEditing)
                            class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('sex') input-invalid @enderror">
                        <option value="">Select gender</option>
                        @foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $sexVal => $sexLabel)
                            <option value="{{ $sexVal }}" @selected(old('sex', $patient->sex) === $sexVal)>
                                {{ $sexLabel }}
                            </option>
                        @endforeach
                    </select>
                    @error('sex')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="phone" class="label">Contact Number <span class="text-danger">*</span></label>
                    <input id="phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}"
                           inputmode="numeric" autocomplete="tel"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input cs-num disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('phone') input-invalid @enderror"
                           placeholder="09XXXXXXXXX">
                    @error('phone')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Row 3: Nationality, Civil Status, Religion --}}
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="nationality" class="label">Nationality <span class="text-danger">*</span></label>
                    <input id="nationality" type="text" name="nationality"
                           value="{{ old('nationality', $patient->nationality) }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('nationality') input-invalid @enderror"
                           placeholder="e.g. Filipino">
                    @error('nationality')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="civil_status" class="label">Civil Status <span class="text-danger">*</span></label>
                    <select id="civil_status" name="civil_status" data-editable-field @disabled(! $basicInfoEditing)
                            class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('civil_status') input-invalid @enderror">
                        <option value="">Select civil status</option>
                        @foreach (['single' => 'Single', 'married' => 'Married', 'widowed' => 'Widowed', 'separated' => 'Separated'] as $statusVal => $statusText)
                            <option value="{{ $statusVal }}" @selected(old('civil_status', $patient->civil_status) === $statusVal)>
                                {{ $statusText }}
                            </option>
                        @endforeach
                    </select>
                    @error('civil_status')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="religion" class="label">Religion <span class="text-danger">*</span></label>
                    <input id="religion" type="text" name="religion"
                           value="{{ old('religion', $patient->religion) }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('religion') input-invalid @enderror"
                           placeholder="e.g. Roman Catholic">
                    @error('religion')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Row 4: Person Type, Designation / Year Level, Email --}}
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="person_type" class="label">Person Type <span class="text-danger">*</span></label>
                    <select id="person_type" name="person_type" data-editable-field @disabled(! $basicInfoEditing)
                            class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('person_type') input-invalid @enderror">
                        <option value="">Select person type</option>
                        @foreach (\App\Support\PatientIntake::PERSON_TYPES as $typeVal => $typeLabel)
                            <option value="{{ $typeVal }}" @selected(old('person_type', $patient->person_type) === $typeVal)>
                                {{ $typeLabel }}
                            </option>
                        @endforeach
                    </select>
                    @error('person_type')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="designation_year_level" class="label">Designation / Year Level <span class="text-danger">*</span></label>
                    <input id="designation_year_level" type="text" name="designation_year_level"
                           value="{{ old('designation_year_level', $patient->designation_year_level) }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('designation_year_level') input-invalid @enderror"
                           placeholder="e.g. 4th Year, Instructor I">
                    @error('designation_year_level')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="login_email" class="label">Email</label>
                    <input id="login_email" type="email" value="{{ $user->email }}" disabled
                           class="input border-hairline/75 bg-surface-subtle/80 text-meta cursor-not-allowed">
                    <p class="helper">Managed under Account &amp; password.</p>
                </div>
            </div>
            </fieldset>

            <fieldset class="space-y-4 border-t border-hairline pt-6">
                <legend class="section-title">Campus &amp; background</legend>

            {{-- Row 5: Campus, Department --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="campus" class="label">Campus <span class="text-danger">*</span></label>
                    <input id="campus" type="text" name="campus" list="cpsc-campuses"
                           value="{{ old('campus', $patient->campus) }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('campus') input-invalid @enderror"
                           placeholder="Select or enter campus">
                    <datalist id="cpsc-campuses">
                        @foreach (\App\Support\PatientIntake::CAMPUSES as $campusOption)
                            <option value="{{ $campusOption }}"></option>
                        @endforeach
                    </datalist>
                    @error('campus')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="department" class="label">Department <span class="text-danger">*</span></label>
                    <input id="department" type="text" name="department" list="cpsc-departments"
                           value="{{ old('department', $patient->department) }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('department') input-invalid @enderror"
                           placeholder="Select or enter department / program">
                    <datalist id="cpsc-departments">
                        @foreach (\App\Support\PatientIntake::DEPARTMENTS as $deptOption)
                            <option value="{{ $deptOption }}"></option>
                        @endforeach
                    </datalist>
                    @error('department')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Row 6: No. of Brothers, No. of Sisters --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="brothers_count" class="label">No. of Brothers <span class="text-danger">*</span></label>
                    <input id="brothers_count" type="number" name="brothers_count" min="0" max="50"
                           value="{{ old('brothers_count', $patient->brothers_count) }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input cs-num disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('brothers_count') input-invalid @enderror"
                           placeholder="0">
                    @error('brothers_count')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="sisters_count" class="label">No. of Sisters <span class="text-danger">*</span></label>
                    <input id="sisters_count" type="number" name="sisters_count" min="0" max="50"
                           value="{{ old('sisters_count', $patient->sisters_count) }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input cs-num disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('sisters_count') input-invalid @enderror"
                           placeholder="0">
                    @error('sisters_count')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Row 7: Name of School Last Attended, Address of School Last Attended --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="last_school_attended" class="label">Name of School Last Attended <span class="text-danger">*</span></label>
                    <input id="last_school_attended" type="text" name="last_school_attended"
                           value="{{ old('last_school_attended', $patient->last_school_attended) }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('last_school_attended') input-invalid @enderror"
                           placeholder="e.g. Columbia Saint Michael's Parish High School">
                    @error('last_school_attended')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="last_school_address" class="label">Address of School Last Attended <span class="text-danger">*</span></label>
                    <input id="last_school_address" type="text" name="last_school_address"
                           value="{{ old('last_school_address', $patient->last_school_address) }}"
                           data-editable-field @disabled(! $basicInfoEditing)
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('last_school_address') input-invalid @enderror"
                           placeholder="e.g. Poblacion, Mahinog, Camiguin">
                    @error('last_school_address')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            </fieldset>

            {{-- Outpatient triage, address & emergency contact --}}
            <fieldset class="space-y-4 border-t border-hairline pt-6">
                <legend class="section-title">Triage, address &amp; emergency contact</legend>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="blood_type" class="label">Blood type <span class="text-danger">*</span></label>
                        <select id="blood_type" name="blood_type" data-editable-field @disabled(! $basicInfoEditing)
                                class="input font-mono disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('blood_type') input-invalid @enderror">
                            <option value="">Not specified</option>
                            @foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bloodOption)
                                <option value="{{ $bloodOption }}" @selected(old('blood_type', $patient->blood_type) === $bloodOption)>
                                    {{ $bloodOption }}
                                </option>
                            @endforeach
                        </select>
                        @error('blood_type')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="address" class="label">Residential address <span class="text-danger">*</span></label>
                        <input id="address" type="text" name="address"
                               value="{{ old('address', $patient->address) }}"
                               autocomplete="street-address"
                               data-editable-field @disabled(! $basicInfoEditing)
                               class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('address') input-invalid @enderror"
                               placeholder="Barangay, Municipality, Province">
                        @error('address')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="emergency_contact_name" class="label">Emergency contact <span class="text-danger">*</span></label>
                        <input id="emergency_contact_name" type="text" name="emergency_contact_name"
                               value="{{ old('emergency_contact_name', $patient->emergency_contact_name) }}"
                               data-editable-field @disabled(! $basicInfoEditing)
                               class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('emergency_contact_name') input-invalid @enderror"
                               placeholder="Full name">
                        @error('emergency_contact_name')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="emergency_contact_phone" class="label">Emergency phone <span class="text-danger">*</span></label>
                        <input id="emergency_contact_phone" type="tel" name="emergency_contact_phone"
                               value="{{ old('emergency_contact_phone', $patient->emergency_contact_phone) }}"
                               inputmode="numeric" autocomplete="tel"
                               data-editable-field @disabled(! $basicInfoEditing)
                               class="input cs-num disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('emergency_contact_phone') input-invalid @enderror"
                               placeholder="09XXXXXXXXX">
                        @error('emergency_contact_phone')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="emergency_contact_relationship" class="label">Relationship <span class="text-danger">*</span></label>
                        <input id="emergency_contact_relationship" type="text" name="emergency_contact_relationship"
                               value="{{ old('emergency_contact_relationship', $patient->emergency_contact_relationship) }}"
                               data-editable-field @disabled(! $basicInfoEditing)
                               class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('emergency_contact_relationship') input-invalid @enderror"
                               placeholder="Parent, Spouse…">
                        @error('emergency_contact_relationship')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4 border-t border-hairline pt-4">
                    @if ($photoPath)
                        <img src="{{ route('profile.photo') }}" alt="{{ $user->name }}"
                             width="52" height="52" loading="lazy"
                             class="h-13 w-13 shrink-0 rounded-full object-cover ring-1 ring-hairline">
                    @else
                        <x-avatar :name="$user->name" size="md" />
                    @endif

                    <div class="min-w-0 flex-1">
                        <label for="photo" class="label">Profile photo</label>
                        <input id="photo" type="file" name="photo" accept="image/png,image/jpeg,image/webp"
                               data-editable-field @disabled(! $basicInfoEditing)
                               class="block w-full max-w-md cursor-pointer text-sm text-meta disabled:cursor-not-allowed disabled:opacity-60 file:mr-3 file:min-h-10 file:cursor-pointer file:rounded-md file:border file:border-hairline-2 file:bg-surface-subtle file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-bright transition hover:file:bg-brand-tint hover:file:text-brand">
                        <p class="helper">JPG, PNG, or WebP · max 2 MB.</p>
                        @error('photo')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </fieldset>
        </div>

        <div data-edit-only class="flex items-center justify-end gap-2 border-t border-hairline px-5 py-4 {{ $basicInfoEditing ? '' : 'hidden' }}">
            <button type="button" data-edit-cancel class="btn btn-secondary">
                Cancel
            </button>
            <button type="submit" class="btn btn-primary">
                <x-icon name="check" class="h-4 w-4" />
                Save basic information
            </button>
        </div>
    </form>

    {{-- Health history (Medical, Family, Personal & Social) --}}
    <form id="health-history" method="POST" action="{{ route('profile.health-history.update') }}"
          data-edit-section data-edit-initial="{{ $healthHistoryEditing ? 'true' : 'false' }}"
          class="card mt-6">
        @csrf
        @method('PATCH')

        <div class="card-header flex flex-wrap items-center justify-between gap-2">
            <div>
                <x-card-title>Health history</x-card-title>
                <p class="mt-0.5 text-xs text-meta">Shared directly with your attending physician during consultations.</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="badge badge-confirmed hidden sm:inline-flex">Visible to physician</span>
                <button type="button" data-edit-start class="btn btn-secondary btn-sm {{ $healthHistoryEditing ? 'hidden' : '' }}">
                    <x-icon name="pencil" class="h-3.5 w-3.5" />
                    Edit
                </button>
                <button type="button" data-edit-cancel data-edit-only class="btn btn-ghost btn-sm {{ $healthHistoryEditing ? '' : 'hidden' }}">
                    Cancel
                </button>
                <button type="submit" data-edit-only class="btn btn-primary btn-sm {{ $healthHistoryEditing ? '' : 'hidden' }}">
                    <x-icon name="check" class="h-3.5 w-3.5" />
                    Save health history
                </button>
            </div>
        </div>

        <div class="card-body space-y-8">
            {{-- 1. Medical History --}}
            <fieldset id="medical-history" class="scroll-mt-20 space-y-4">
                <legend class="section-title">Medical history</legend>
                <p class="text-sm text-read">
                    Do you have (or have you ever had) any of the following conditions? Tick every box that applies, or leave blank if none.
                </p>

                <div class="grid gap-x-6 gap-y-2.5 sm:grid-cols-2">
                    @foreach (\App\Support\PatientIntake::MEDICAL_CONDITIONS as $key => $label)
                        <label for="med-{{ $key }}"
                               class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 text-sm text-read transition hover:bg-canvas">
                            <input id="med-{{ $key }}" type="checkbox" name="medical_conditions[]" value="{{ $key }}"
                                   data-editable-field @disabled(! $healthHistoryEditing)
                                   @checked(in_array($key, $selectedMedical, true))
                                   @if ($key === 'others') data-toggle-reveal="#medical-others-wrap" @endif
                                   class="h-4 w-4 shrink-0 rounded border-hairline-2 accent-brand disabled:opacity-75">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>

                <div id="medical-others-wrap" class="{{ in_array('others', $selectedMedical, true) ? '' : 'hidden' }} max-w-xl">
                    <label for="medical_others" class="label">Specify other medical condition(s)</label>
                    <input id="medical_others" type="text" name="medical_others" value="{{ $medicalOthers }}"
                           data-editable-field @disabled(! $healthHistoryEditing)
                           maxlength="500"
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('medical_others') input-invalid @enderror"
                           placeholder="e.g. Allergic rhinitis, GERD">
                    @error('medical_others')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                @error('medical_conditions.*')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </fieldset>

            {{-- 2. Family History --}}
            <fieldset id="family-history" class="scroll-mt-20 space-y-4 border-t border-hairline pt-6">
                <legend class="section-title">Family history</legend>
                <p class="text-sm text-read">
                    Among your family members or blood relatives, is there a history of any of the following? Tick every box that applies.
                </p>

                <div class="grid gap-x-6 gap-y-2.5 sm:grid-cols-2">
                    @foreach (\App\Support\PatientIntake::FAMILY_CONDITIONS as $key => $label)
                        <label for="fam-{{ $key }}"
                               class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 text-sm text-read transition hover:bg-canvas">
                            <input id="fam-{{ $key }}" type="checkbox" name="family_conditions[]" value="{{ $key }}"
                                   data-editable-field @disabled(! $healthHistoryEditing)
                                   @checked(in_array($key, $selectedFamily, true))
                                   @if ($key === 'others') data-toggle-reveal="#family-others-wrap" @endif
                                   class="h-4 w-4 shrink-0 rounded border-hairline-2 accent-brand disabled:opacity-75">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>

                <div id="family-others-wrap" class="{{ in_array('others', $selectedFamily, true) ? '' : 'hidden' }} max-w-xl">
                    <label for="family_others" class="label">Specify other family history</label>
                    <input id="family_others" type="text" name="family_others" value="{{ $familyOthers }}"
                           data-editable-field @disabled(! $healthHistoryEditing)
                           maxlength="500"
                           class="input disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error('family_others') input-invalid @enderror"
                           placeholder="e.g. Thyroid condition (mother)">
                    @error('family_others')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                @error('family_conditions.*')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </fieldset>

            {{-- 3. Personal & Social History --}}
            <fieldset id="personal-social" class="scroll-mt-20 space-y-4 border-t border-hairline pt-6">
                <legend class="section-title">Personal &amp; social history</legend>
                <p class="text-sm text-read">
                    Switch on any item that applies to you and add brief details if relevant.
                </p>

                <div class="divide-y divide-hairline overflow-hidden rounded-md border border-hairline bg-canvas/45">
                    @foreach (\App\Support\PatientIntake::PERSONAL_SOCIAL_QUESTIONS as $key => $question)
                        @php
                            $savedEntry = $personalSocialSaved[$key] ?? [];
                            $isEnabled = (bool) old("personal_social.{$key}.enabled", $savedEntry['enabled'] ?? false);
                            $detailValue = old("personal_social.{$key}.details", $savedEntry['details'] ?? '');
                        @endphp
                        <div class="p-4">
                            <div class="flex items-start gap-3">
                                <label for="ps-{{ $key }}" class="relative mt-0.5 inline-flex shrink-0 cursor-pointer items-center">
                                    <input type="hidden" name="personal_social[{{ $key }}][enabled]" value="0">
                                    <input id="ps-{{ $key }}" type="checkbox"
                                           name="personal_social[{{ $key }}][enabled]" value="1"
                                           role="switch"
                                           data-editable-field @disabled(! $healthHistoryEditing)
                                           data-toggle-reveal="#ps-detail-{{ $key }}"
                                           @checked($isEnabled)
                                           class="peer sr-only">
                                    <span class="h-6 w-11 rounded-full bg-control-border transition-colors after:absolute after:top-0.5 after:left-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow-xs after:transition-transform peer-checked:bg-brand peer-checked:after:translate-x-5 peer-disabled:opacity-70 peer-focus-visible:ring-2 peer-focus-visible:ring-brand peer-focus-visible:ring-offset-2"></span>
                                </label>
                                <label for="ps-{{ $key }}" class="cursor-pointer text-sm leading-snug text-bright">
                                    {{ $question['label'] }}
                                </label>
                            </div>

                            <div id="ps-detail-{{ $key }}" class="mt-3 {{ $isEnabled ? '' : 'hidden' }}">
                                <label for="ps-details-input-{{ $key }}" class="sr-only">Details for {{ $question['short'] }}</label>
                                <input id="ps-details-input-{{ $key }}" type="text"
                                       name="personal_social[{{ $key }}][details]"
                                       value="{{ $detailValue }}"
                                       data-editable-field @disabled(! $healthHistoryEditing)
                                       maxlength="500"
                                       class="input bg-surface text-sm disabled:border-hairline/75 disabled:bg-surface-subtle/80 disabled:text-bright @error("personal_social.{$key}.details") input-invalid @enderror"
                                       placeholder="{{ $question['placeholder'] }}">
                                @error("personal_social.{$key}.details")
                                    <p class="field-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    @endforeach
                </div>
            </fieldset>
        </div>

        <div data-edit-only class="flex items-center justify-end gap-2 border-t border-hairline px-5 py-4 {{ $healthHistoryEditing ? '' : 'hidden' }}">
            <button type="button" data-edit-cancel class="btn btn-secondary">
                Cancel
            </button>
            <button type="submit" class="btn btn-primary">
                <x-icon name="check" class="h-4 w-4" />
                Save health history
            </button>
        </div>
    </form>

    {{-- Reference files & pictures --}}
    <section id="reference-attachments" class="card mt-6 scroll-mt-20">
        <div class="card-header flex flex-wrap items-center justify-between gap-2">
            <div>
                <x-card-title>Reference files &amp; pictures</x-card-title>
                <p class="mt-0.5 text-xs text-meta">Upload lab results, imaging photos, referrals, or past prescriptions for your physician to review.</p>
            </div>
            <span class="cs-num font-mono text-xs text-meta">
                {{ $attachments->count() }} / {{ \App\Models\PatientAttachment::MAX_PER_PATIENT }} files
            </span>
        </div>

        <form method="POST" action="{{ route('profile.attachments.store') }}" enctype="multipart/form-data"
              class="border-b border-hairline bg-surface-subtle/60 px-5 py-4">
            @csrf
            <div class="grid gap-4 sm:grid-cols-12 sm:items-end">
                <div class="sm:col-span-5">
                    <label for="attachment_title" class="label">Description / label</label>
                    <input id="attachment_title" type="text" name="title" value="{{ old('title') }}" maxlength="150"
                           class="input bg-surface @error('title') input-invalid @enderror"
                           placeholder="e.g. CBC Lab Result — Dec 2026">
                    @error('title')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-5">
                    <label for="attachment_file" class="label">File or picture <span class="text-danger">*</span></label>
                    <input id="attachment_file" type="file" name="attachment" required
                           accept="application/pdf,image/png,image/jpeg,image/webp"
                           class="block w-full cursor-pointer text-sm text-meta file:mr-3 file:min-h-11 file:cursor-pointer file:rounded-md file:border file:border-hairline-2 file:bg-surface file:px-3.5 file:py-2 file:text-xs file:font-semibold file:text-bright transition hover:file:bg-brand-tint hover:file:text-brand">
                    <p class="helper">PDF, JPG, PNG, or WebP · max 5 MB.</p>
                    @error('attachment')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <button type="submit" class="btn btn-primary w-full">
                        <x-icon name="plus" class="h-4 w-4" />
                        Upload
                    </button>
                </div>
            </div>
        </form>

        <div class="card-body p-0">
            @if ($attachments->isNotEmpty())
                <ul class="divide-y divide-hairline">
                    @foreach ($attachments as $attachment)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                            <div class="flex min-w-0 items-center gap-3.5">
                                @if ($attachment->isImage())
                                    <a href="{{ route('profile.attachments.show', $attachment) }}" target="_blank" rel="noopener"
                                       class="block h-12 w-12 shrink-0 overflow-hidden rounded-md border border-hairline bg-canvas">
                                        <img src="{{ route('profile.attachments.show', $attachment) }}"
                                             alt="{{ $attachment->displayLabel() }}"
                                             loading="lazy"
                                             class="h-full w-full object-cover">
                                    </a>
                                @else
                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-md border border-hairline bg-surface-subtle text-brand">
                                        <x-icon name="document" class="h-5 w-5" />
                                    </span>
                                @endif

                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-bright">{{ $attachment->displayLabel() }}</p>
                                    <p class="cs-num mt-0.5 truncate font-mono text-xs text-meta">
                                        {{ $attachment->original_name }} · {{ $attachment->formattedSize() }} · Uploaded {{ $attachment->created_at->isoFormat('MMM D, YYYY') }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-2">
                                <a href="{{ route('profile.attachments.show', $attachment) }}" target="_blank" rel="noopener"
                                   class="btn btn-secondary btn-sm">
                                    <x-icon name="eye" class="h-3.5 w-3.5" />
                                    View
                                </a>
                                <form method="POST" action="{{ route('profile.attachments.destroy', $attachment) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-ghost btn-sm text-danger hover:bg-danger-tint"
                                            data-confirm="Remove '{{ $attachment->displayLabel() }}' from your profile?">
                                        <x-icon name="trash" class="h-3.5 w-3.5" />
                                        Remove
                                    </button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="p-6">
                    <x-empty icon="document" title="No reference files uploaded yet"
                             description="Upload lab results, referrals, or photos so your doctor can view them right inside your chart." />
                </div>
            @endif
        </div>
    </section>
@endsection
