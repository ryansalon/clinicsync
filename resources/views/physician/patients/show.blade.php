@extends('layouts.app')

@section('title', 'Patient EMR — '.($patient->user?->name ?? $patient->patient_number))

@section('content')
    <x-breadcrumb :items="[
        ['label' => 'Encounter log', 'href' => route('physician.encounters.index')],
        ['label' => $patient->user?->name ?? $patient->patient_number],
    ]" />

    <x-page-header
        :title="$patient->user?->name ?? 'Patient chart'"
        description="Complete outpatient medical record, allergies, consultation history, and appointments.">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ route('physician.dashboard') }}">
                <x-icon name="arrow-left" class="h-4 w-4" />
                Back to queue
            </a>
        </x-slot:actions>
    </x-page-header>

    @php
        $activeAllergies = $allergies->where('is_active', true);
        $reportedAllergy = \App\Support\PatientIntake::reportedAllergy($patient->personal_social_history);
        $intakeMedical = \App\Support\PatientIntake::selectedLabels($patient->medical_history_intake, \App\Support\PatientIntake::MEDICAL_CONDITIONS);
        $intakeFamily = \App\Support\PatientIntake::selectedLabels($patient->family_history_intake, \App\Support\PatientIntake::FAMILY_CONDITIONS);
        $intakePersonalSocial = \App\Support\PatientIntake::activePersonalSocial($patient->personal_social_history);
        $hasIntake = $intakeMedical !== [] || $intakeFamily !== [] || $intakePersonalSocial !== [];
    @endphp

    @if ($activeAllergies->isNotEmpty())
        <x-alert type="error" class="mb-5" title="Active allergies ({{ $activeAllergies->count() }})">
            <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                @foreach ($activeAllergies as $allergy)
                    <li>
                        <strong class="font-semibold">{{ $allergy->allergen }}</strong>
                        ({{ \Illuminate\Support\Str::headline($allergy->severity) }} — {{ $allergy->reaction }})
                    </li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    @if ($reportedAllergy !== null)
        <x-alert type="warning" class="mb-5" title="Patient-reported food / drug allergy">
            <p class="text-sm">{{ $reportedAllergy }}</p>
        </x-alert>
    @endif

    {{-- Clinical identity ledger --}}
    <section class="card overflow-hidden">
        <div class="card-header flex flex-wrap items-center justify-between gap-2">
            <x-card-title>Patient profile</x-card-title>
            <div class="flex flex-wrap items-center gap-2">
                <x-patient-visit-badge :patient="$patient" />
                <span class="cs-num font-mono text-xs font-semibold text-brand">
                    Record #{{ $patient->patient_number }}
                </span>
            </div>
        </div>
        <div class="card-body p-0">
            <dl class="grid grid-cols-2 divide-y divide-hairline sm:grid-cols-4 sm:divide-x">
                <div class="px-5 py-3.5">
                    <dt class="section-title">Age / Sex</dt>
                    <dd class="cs-num mt-1 text-sm font-medium text-bright">
                        {{ $patient->age !== null ? $patient->age.' yrs' : '—' }} · {{ $patient->sex ? \Illuminate\Support\Str::headline($patient->sex) : '—' }}
                    </dd>
                </div>
                <div class="px-5 py-3.5">
                    <dt class="section-title">Date of birth</dt>
                    <dd class="cs-num mt-1 text-sm font-medium text-bright">
                        {{ $patient->date_of_birth?->isoFormat('MMM D, YYYY') ?? '—' }}
                    </dd>
                </div>
                <div class="px-5 py-3.5">
                    <dt class="section-title">Blood type</dt>
                    <dd class="mt-1 font-mono text-sm font-semibold text-bright">
                        {{ $patient->blood_type ?: '—' }}
                    </dd>
                </div>
                <div class="px-5 py-3.5">
                    <dt class="section-title">Civil status</dt>
                    <dd class="mt-1 text-sm font-medium text-bright">
                        {{ $patient->civil_status ? \Illuminate\Support\Str::headline($patient->civil_status) : '—' }}
                    </dd>
                </div>
                <div class="col-span-2 px-5 py-3.5">
                    <dt class="section-title">Address</dt>
                    <dd class="mt-1 text-sm text-bright">{{ $patient->address ?: 'Not recorded' }}</dd>
                </div>
                <div class="col-span-2 px-5 py-3.5">
                    <dt class="section-title">Emergency contact</dt>
                    <dd class="cs-num mt-1 text-sm text-bright">
                        @if ($patient->emergency_contact_name)
                            {{ $patient->emergency_contact_name }}
                            @if ($patient->emergency_contact_relationship)
                                ({{ $patient->emergency_contact_relationship }})
                            @endif
                            @if ($patient->emergency_contact_phone)
                                · {{ $patient->emergency_contact_phone }}
                            @endif
                        @else
                            Not recorded
                        @endif
                    </dd>
                </div>
                @if ($patient->nationality || $patient->religion || $patient->person_type || $patient->campus || $patient->department || $patient->brothers_count !== null || $patient->sisters_count !== null || $patient->last_school_attended)
                    <div class="px-5 py-3.5">
                        <dt class="section-title">Nationality / Religion</dt>
                        <dd class="mt-1 text-sm text-bright">
                            {{ $patient->nationality ?: '—' }} · {{ $patient->religion ?: '—' }}
                        </dd>
                    </div>
                    <div class="px-5 py-3.5">
                        <dt class="section-title">Person type / Level</dt>
                        <dd class="mt-1 text-sm text-bright">
                            {{ $patient->person_type ? (\App\Support\PatientIntake::PERSON_TYPES[$patient->person_type] ?? \Illuminate\Support\Str::headline($patient->person_type)) : '—' }}
                            @if ($patient->designation_year_level)
                                · {{ $patient->designation_year_level }}
                            @endif
                        </dd>
                    </div>
                    <div class="px-5 py-3.5">
                        <dt class="section-title">Campus</dt>
                        <dd class="mt-1 text-sm text-bright">{{ $patient->campus ?: '—' }}</dd>
                    </div>
                    <div class="px-5 py-3.5">
                        <dt class="section-title">Department</dt>
                        <dd class="mt-1 text-sm text-bright">{{ $patient->department ?: '—' }}</dd>
                    </div>
                    <div class="px-5 py-3.5">
                        <dt class="section-title">Siblings</dt>
                        <dd class="cs-num mt-1 text-sm text-bright">
                            {{ $patient->brothers_count !== null ? $patient->brothers_count.' bro' : '—' }} · {{ $patient->sisters_count !== null ? $patient->sisters_count.' sis' : '—' }}
                        </dd>
                    </div>
                    <div class="col-span-2 px-5 py-3.5 sm:col-span-3">
                        <dt class="section-title">School last attended</dt>
                        <dd class="mt-1 text-sm text-bright">
                            {{ $patient->last_school_attended ?: '—' }}
                            @if ($patient->last_school_address)
                                <span class="text-meta">· {{ $patient->last_school_address }}</span>
                            @endif
                        </dd>
                    </div>
                @endif
            </dl>
        </div>
    </section>

    {{-- Patient-reported health history & reference attachments --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-12">
        <section class="card self-start lg:col-span-7">
            <div class="card-header flex flex-wrap items-center justify-between gap-2">
                <div>
                    <x-card-title>Patient-reported health history</x-card-title>
                    <p class="mt-0.5 text-xs text-meta">Self-reported intake from the patient's profile.</p>
                </div>
                @if ($hasIntake)
                    <span class="cs-num font-mono text-xs text-meta">
                        {{ count($intakeMedical) + count($intakeFamily) + count($intakePersonalSocial) }} reported
                    </span>
                @endif
            </div>

            <div class="card-body">
                @if ($hasIntake)
                    <div class="space-y-5">
                        <div>
                            <h3 class="section-title">Medical history</h3>
                            @if ($intakeMedical !== [])
                                <ul class="mt-2 flex flex-wrap gap-1.5">
                                    @foreach ($intakeMedical as $item)
                                        <li class="chip bg-surface text-xs text-bright">{{ $item }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="mt-1 text-xs text-meta">None ticked by patient.</p>
                            @endif
                        </div>

                        <div class="border-t border-hairline pt-4">
                            <h3 class="section-title">Family history</h3>
                            @if ($intakeFamily !== [])
                                <ul class="mt-2 flex flex-wrap gap-1.5">
                                    @foreach ($intakeFamily as $item)
                                        <li class="chip bg-surface text-xs text-bright">{{ $item }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="mt-1 text-xs text-meta">None ticked by patient.</p>
                            @endif
                        </div>

                        <div class="border-t border-hairline pt-4">
                            <h3 class="section-title">Personal &amp; social history</h3>
                            @if ($intakePersonalSocial !== [])
                                <dl class="mt-2 divide-y divide-hairline rounded-md border border-hairline bg-canvas/60">
                                    @foreach ($intakePersonalSocial as $entry)
                                        <div class="px-3.5 py-2.5 text-sm">
                                            <dt class="flex items-center gap-2 font-semibold text-bright">
                                                <span>{{ $entry['short'] }}</span>
                                                <span class="badge {{ in_array($entry['key'], ['allergies', 'disability', 'regular_medications'], true) ? 'badge-pending' : 'badge-confirmed' }}">Yes</span>
                                            </dt>
                                            <dd class="mt-1 text-xs text-read">
                                                {{ $entry['details'] ?: 'Switched on — no additional details provided.' }}
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @else
                                <p class="mt-1 text-xs text-meta">No personal or social history items switched on.</p>
                            @endif
                        </div>
                    </div>
                @else
                    <x-empty icon="clipboard" title="No patient-reported intake yet."
                             description="Medical, family, and personal/social answers submitted in the patient's profile appear here." />
                @endif
            </div>
        </section>

        <section class="card self-start lg:col-span-5">
            <div class="card-header flex items-center justify-between gap-2">
                <div>
                    <x-card-title>Reference attachments</x-card-title>
                    <p class="mt-0.5 text-xs text-meta">Files and pictures uploaded by the patient.</p>
                </div>
                <span class="cs-num font-mono text-xs text-meta">
                    {{ $attachments->count() }} {{ \Illuminate\Support\Str::plural('file', $attachments->count()) }}
                </span>
            </div>

            <div class="card-body p-0">
                @if ($attachments->isNotEmpty())
                    <ul class="divide-y divide-hairline">
                        @foreach ($attachments as $attachment)
                            <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                                <div class="flex min-w-0 items-center gap-3">
                                    @if ($attachment->isImage())
                                        <a href="{{ route('physician.patients.attachments.show', [$patient, $attachment]) }}" target="_blank" rel="noopener"
                                           class="block h-11 w-11 shrink-0 overflow-hidden rounded-md border border-hairline bg-canvas">
                                            <img src="{{ route('physician.patients.attachments.show', [$patient, $attachment]) }}"
                                                 alt="{{ $attachment->displayLabel() }}"
                                                 loading="lazy"
                                                 class="h-full w-full object-cover">
                                        </a>
                                    @else
                                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md border border-hairline bg-surface-subtle text-brand">
                                            <x-icon name="document" class="h-5 w-5" />
                                        </span>
                                    @endif

                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-bright">{{ $attachment->displayLabel() }}</p>
                                        <p class="cs-num mt-0.5 truncate font-mono text-xs text-meta">
                                            {{ $attachment->formattedSize() }} · {{ $attachment->created_at->isoFormat('MMM D, YYYY') }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 items-center gap-1.5">
                                    <a href="{{ route('physician.patients.attachments.show', [$patient, $attachment]) }}" target="_blank" rel="noopener"
                                       class="btn btn-secondary btn-sm">
                                        <x-icon name="eye" class="h-3.5 w-3.5" />
                                        View
                                    </a>
                                    <a href="{{ route('physician.patients.attachments.show', [$patient, $attachment, 'download' => 1]) }}"
                                       class="btn btn-ghost btn-sm text-xs">
                                        Download
                                    </a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="p-6">
                        <x-empty icon="document" title="No reference files uploaded."
                                 description="Lab results, referrals, or photos attached by the patient will appear here." />
                    </div>
                @endif
            </div>
        </section>
    </div>

    {{-- Allergies & Medical history --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="card self-start">
            <div class="card-header flex items-center justify-between gap-2">
                <x-card-title>Allergy list</x-card-title>
                <span class="cs-num font-mono text-xs text-meta">{{ $allergies->count() }} recorded</span>
            </div>

            <details class="border-b border-hairline bg-surface-subtle/65 group" @if ($errors->hasAny(['allergen', 'severity', 'reaction'])) open @endif>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-5 py-2.5 text-xs font-semibold text-brand transition hover:bg-canvas">
                    <span class="inline-flex items-center gap-1.5">
                        <x-icon name="plus" class="h-3.5 w-3.5" />
                        Record allergy
                    </span>
                    <x-icon name="chevron-right" class="h-3.5 w-3.5 transition-transform group-open:rotate-90" />
                </summary>
                <form method="POST" action="{{ route('physician.patients.allergies.store', $patient) }}" class="space-y-3 border-t border-hairline bg-surface p-4">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label for="allergen" class="label">Allergen <span class="text-danger">*</span></label>
                            <input id="allergen" type="text" name="allergen" value="{{ old('allergen') }}" required
                                   class="input @error('allergen') input-invalid @enderror" placeholder="e.g. Penicillin, Ibuprofen">
                            @error('allergen')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="severity" class="label">Severity <span class="text-danger">*</span></label>
                            <select id="severity" name="severity" required class="input @error('severity') input-invalid @enderror">
                                @foreach (\App\Models\Allergy::SEVERITIES as $sev)
                                    <option value="{{ $sev }}" @selected(old('severity', 'moderate') === $sev)>
                                        {{ \Illuminate\Support\Str::headline($sev) }}
                                    </option>
                                @endforeach
                            </select>
                            @error('severity')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div>
                        <label for="reaction" class="label">Reaction</label>
                        <input id="reaction" type="text" name="reaction" value="{{ old('reaction') }}"
                               class="input @error('reaction') input-invalid @enderror" placeholder="e.g. Urticaria, bronchospasm">
                        @error('reaction')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <x-icon name="plus" class="h-3.5 w-3.5" />
                            Save allergy
                        </button>
                    </div>
                </form>
            </details>

            <div class="card-body p-0">
                @if ($allergies->isNotEmpty())
                    <ul class="divide-y divide-hairline">
                        @foreach ($allergies as $allergy)
                            <li class="flex flex-wrap items-start justify-between gap-3 px-5 py-3.5 {{ $allergy->is_active ? '' : 'bg-canvas' }}">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold {{ $allergy->is_active ? 'text-bright' : 'text-meta' }}">
                                        {{ $allergy->allergen }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-meta">{{ $allergy->reaction ?: 'Reaction not specified' }}</p>
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <span class="badge badge-{{ $allergy->severity }}">
                                        {{ \Illuminate\Support\Str::headline($allergy->severity) }}
                                    </span>
                                    <span class="badge badge-{{ $allergy->is_active ? 'enabled' : 'inactive' }}">
                                        {{ $allergy->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                    <form method="POST" action="{{ route('physician.patients.allergies.toggle', [$patient, $allergy]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-ghost btn-sm text-xs text-meta hover:text-bright"
                                                title="{{ $allergy->is_active ? 'Mark allergy inactive' : 'Reactivate allergy' }}">
                                            {{ $allergy->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="p-6">
                        <x-empty icon="heart-pulse" title="No allergies documented."
                                 description="Reported medication or food sensitivities appear here." />
                    </div>
                @endif
            </div>
        </section>

        <section class="card self-start">
            <div class="card-header flex items-center justify-between gap-2">
                <x-card-title>Medical history</x-card-title>
                <span class="cs-num font-mono text-xs text-meta">{{ $histories->count() }} {{ \Illuminate\Support\Str::plural('condition', $histories->count()) }}</span>
            </div>

            <details class="border-b border-hairline bg-surface-subtle/65 group" @if ($errors->hasAny(['condition_name', 'type', 'year_diagnosed', 'status', 'notes'])) open @endif>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-5 py-2.5 text-xs font-semibold text-brand transition hover:bg-canvas">
                    <span class="inline-flex items-center gap-1.5">
                        <x-icon name="plus" class="h-3.5 w-3.5" />
                        Add condition
                    </span>
                    <x-icon name="chevron-right" class="h-3.5 w-3.5 transition-transform group-open:rotate-90" />
                </summary>
                <form method="POST" action="{{ route('physician.patients.histories.store', $patient) }}" class="space-y-3 border-t border-hairline bg-surface p-4">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="condition_name" class="label">Condition <span class="text-danger">*</span></label>
                            <input id="condition_name" type="text" name="condition_name" value="{{ old('condition_name') }}" required
                                   class="input @error('condition_name') input-invalid @enderror" placeholder="e.g. Bronchial asthma">
                            @error('condition_name')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="history_type" class="label">Category <span class="text-danger">*</span></label>
                            <select id="history_type" name="type" required class="input @error('type') input-invalid @enderror">
                                @foreach (\App\Models\MedicalHistory::TYPES as $typeOption)
                                    <option value="{{ $typeOption }}" @selected(old('type', 'past_medical') === $typeOption)>
                                        {{ \Illuminate\Support\Str::headline($typeOption) }}
                                    </option>
                                @endforeach
                            </select>
                            @error('type')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="year_diagnosed" class="label">Year diagnosed</label>
                            <input id="year_diagnosed" type="number" name="year_diagnosed" min="1900" max="{{ now()->year }}"
                                   value="{{ old('year_diagnosed') }}"
                                   class="input cs-num @error('year_diagnosed') input-invalid @enderror" placeholder="{{ now()->year }}">
                            @error('year_diagnosed')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="history_status" class="label">Status <span class="text-danger">*</span></label>
                            <select id="history_status" name="status" required class="input @error('status') input-invalid @enderror">
                                @foreach (['active' => 'Active', 'chronic' => 'Chronic', 'resolved' => 'Resolved'] as $stVal => $stLabel)
                                    <option value="{{ $stVal }}" @selected(old('status', 'active') === $stVal)>{{ $stLabel }}</option>
                                @endforeach
                            </select>
                            @error('status')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div>
                        <label for="history_notes" class="label">Clinical notes</label>
                        <input id="history_notes" type="text" name="notes" value="{{ old('notes') }}"
                               class="input @error('notes') input-invalid @enderror" placeholder="Maintenance medication or context">
                        @error('notes')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <x-icon name="plus" class="h-3.5 w-3.5" />
                            Save condition
                        </button>
                    </div>
                </form>
            </details>

            <div class="card-body p-0">
                @if ($histories->isNotEmpty())
                    <ul class="divide-y divide-hairline">
                        @foreach ($histories as $history)
                            <li class="px-5 py-3.5">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-bright">{{ $history->condition_name }}</p>
                                        <p class="cs-num mt-0.5 text-xs text-meta">
                                            {{ \Illuminate\Support\Str::headline($history->type) }}
                                            @if ($history->year_diagnosed)
                                                · Diagnosed {{ $history->year_diagnosed }}
                                            @endif
                                        </p>
                                        @if ($history->notes)
                                            <p class="mt-1 text-xs text-meta">{{ $history->notes }}</p>
                                        @endif
                                    </div>
                                    <span class="badge badge-{{ $history->status ?: 'inactive' }} shrink-0">
                                        {{ \Illuminate\Support\Str::headline($history->status ?? 'unknown') }}
                                    </span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="p-6">
                        <x-empty icon="clipboard" title="No medical history recorded."
                                 description="Chronic conditions, procedures, and family history appear here." />
                    </div>
                @endif
            </div>
        </section>
    </div>

    {{-- Consultation history (flat hairline divisions, zero nested cards) --}}
    <section class="card mt-6">
        <div class="card-header flex items-center justify-between gap-2">
            <x-card-title>Consultation history</x-card-title>
            <span class="cs-num font-mono text-xs text-meta">{{ $encounters->total() }} {{ \Illuminate\Support\Str::plural('visit', $encounters->total()) }}</span>
        </div>
        <div class="card-body p-0">
            @if ($encounters->isNotEmpty())
                <div class="divide-y divide-hairline">
                    @foreach ($encounters as $encounter)
                        <article class="space-y-3 p-5">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a class="cs-num font-mono text-xs font-semibold text-brand hover:underline"
                                           href="{{ route('physician.encounters.show', $encounter) }}">
                                            {{ $encounter->encounter_number }}
                                        </a>
                                        <span class="badge badge-{{ $encounter->status }}">
                                            {{ \Illuminate\Support\Str::headline($encounter->status) }}
                                        </span>
                                        <span class="cs-num font-mono text-xs text-meta">
                                            {{ $encounter->encountered_at?->isoFormat('MMM D, YYYY') ?? '—' }}
                                        </span>
                                    </div>
                                    <h3 class="mt-1 text-sm font-semibold text-bright">
                                        {{ $encounter->diagnosis ?: 'Diagnosis pending' }}
                                        @if ($encounter->diagnosis_code)
                                            <span class="cs-num ml-1 font-mono text-xs font-normal text-meta">({{ $encounter->diagnosis_code }})</span>
                                        @endif
                                    </h3>
                                    <p class="mt-0.5 text-xs text-meta">
                                        Dr. {{ $encounter->physician?->user?->name ?? '—' }}
                                    </p>
                                </div>
                                <a class="btn btn-secondary btn-sm" href="{{ route('physician.encounters.show', $encounter) }}">
                                    Open chart
                                </a>
                            </div>

                            @if ($encounter->assessment || $encounter->treatment_plan || $encounter->clinical_notes)
                                <dl class="grid divide-y divide-hairline border-y border-hairline bg-canvas/70 text-xs sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                                    @if ($encounter->assessment)
                                        <div class="px-3.5 py-2.5">
                                            <dt class="section-title">Assessment</dt>
                                            <dd class="mt-1 text-bright">{{ $encounter->assessment }}</dd>
                                        </div>
                                    @endif
                                    @if ($encounter->treatment_plan)
                                        <div class="px-3.5 py-2.5">
                                            <dt class="section-title">Treatment plan</dt>
                                            <dd class="mt-1 text-bright">{{ $encounter->treatment_plan }}</dd>
                                        </div>
                                    @endif
                                    @if ($encounter->clinical_notes)
                                        <div class="px-3.5 py-2.5">
                                            <dt class="section-title">Clinical notes</dt>
                                            <dd class="mt-1 text-bright">{{ $encounter->clinical_notes }}</dd>
                                        </div>
                                    @endif
                                </dl>
                            @endif

                            @if ($encounter->vitals)
                                <p class="cs-num font-mono text-xs text-meta">
                                    Vitals:
                                    @if ($encounter->vitals->temperature_c) Temp {{ $encounter->vitals->temperature_c }}°C · @endif
                                    @if ($encounter->vitals->systolic_bp && $encounter->vitals->diastolic_bp) BP {{ $encounter->vitals->systolic_bp }}/{{ $encounter->vitals->diastolic_bp }} · @endif
                                    @if ($encounter->vitals->heart_rate) HR {{ $encounter->vitals->heart_rate }} bpm · @endif
                                    @if ($encounter->vitals->respiratory_rate) RR {{ $encounter->vitals->respiratory_rate }} · @endif
                                    @if ($encounter->vitals->spo2) SpO2 {{ $encounter->vitals->spo2 }}% · @endif
                                    @if ($encounter->vitals->weight_kg) Wt {{ $encounter->vitals->weight_kg }} kg @endif
                                    @if ($encounter->vitals->height_cm) · Ht {{ $encounter->vitals->height_cm }} cm @endif
                                </p>
                            @endif

                            @if ($encounter->prescriptions->isNotEmpty())
                                <ul class="flex flex-wrap gap-2">
                                    @foreach ($encounter->prescriptions as $prescription)
                                        <li class="rounded-md border border-hairline bg-surface-subtle px-2.5 py-1 text-xs text-bright">
                                            <span class="font-semibold">{{ $prescription->medication_name }}</span>
                                            <span class="cs-num text-meta">
                                                {{ $prescription->strength }} · {{ $prescription->dosage }} · {{ $prescription->frequency }}
                                                @if ($prescription->duration) · {{ $prescription->duration }} @endif
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </article>
                    @endforeach
                </div>
                @if ($encounters->hasPages())
                    <div class="border-t border-hairline px-5 py-3">
                        {{ $encounters->links() }}
                    </div>
                @endif
            @else
                <div class="p-6">
                    <x-empty icon="clipboard-check" title="No consultation notes yet."
                             description="Recorded encounters for this patient will appear chronologically." />
                </div>
            @endif
        </div>
    </section>

    {{-- Appointments history --}}
    <section class="card mt-6">
        <div class="card-header flex items-center justify-between gap-2">
            <x-card-title>Appointments history</x-card-title>
            <span class="cs-num font-mono text-xs text-meta">Last {{ $appointments->count() }}</span>
        </div>
        <div class="card-body p-0">
            <div class="divide-y divide-hairline md:hidden">
                @forelse ($appointments as $appointment)
                    <article class="space-y-1.5 p-4">
                        <div class="flex items-center justify-between gap-2">
                            <span class="cs-num font-mono text-xs font-medium text-bright">
                                {{ $appointment->appointment_date->isoFormat('MMM D, YYYY') }} · {{ date('g:i A', strtotime($appointment->start_time)) }}
                            </span>
                            <span class="badge badge-{{ $appointment->status }}">
                                {{ \Illuminate\Support\Str::headline($appointment->status) }}
                            </span>
                        </div>
                        <p class="cs-num text-xs text-meta">
                            Queue #{{ $appointment->queue_number }} · Dr. {{ $appointment->physician?->user?->name ?? '—' }}
                        </p>
                        @if ($appointment->chief_complaint)
                            <p class="text-xs text-bright">{{ $appointment->chief_complaint }}</p>
                        @endif
                    </article>
                @empty
                    <div class="p-6">
                        <x-empty icon="calendar" title="No appointments recorded."
                                 description="Scheduled and walk-in visits will be listed here." />
                    </div>
                @endforelse
            </div>

            <div class="hidden overflow-x-auto md:block">
                <table class="min-w-full">
                    <caption class="sr-only">Patient appointments history</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="table-head">Date</th>
                            <th scope="col" class="table-head">Time</th>
                            <th scope="col" class="table-head">Queue #</th>
                            <th scope="col" class="table-head">Physician</th>
                            <th scope="col" class="table-head">Source</th>
                            <th scope="col" class="table-head">Complaint</th>
                            <th scope="col" class="table-head text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-hairline">
                        @forelse ($appointments as $appointment)
                            <tr class="table-row">
                                <td class="table-cell cs-num whitespace-nowrap text-bright">
                                    {{ $appointment->appointment_date->isoFormat('MMM D, YYYY') }}
                                </td>
                                <td class="table-cell cs-num font-mono text-xs whitespace-nowrap text-meta">
                                    {{ date('g:i A', strtotime($appointment->start_time)) }}
                                </td>
                                <td class="table-cell cs-num font-mono font-semibold text-brand whitespace-nowrap">
                                    #{{ $appointment->queue_number }}
                                </td>
                                <td class="table-cell whitespace-nowrap text-bright">
                                    Dr. {{ $appointment->physician?->user?->name ?? '—' }}
                                </td>
                                <td class="table-cell whitespace-nowrap">
                                    <span class="badge badge-{{ $appointment->source }}">
                                        {{ \Illuminate\Support\Str::headline($appointment->source) }}
                                    </span>
                                </td>
                                <td class="table-cell text-meta">
                                    {{ $appointment->chief_complaint ?: '—' }}
                                </td>
                                <td class="table-cell whitespace-nowrap text-right">
                                    <span class="badge badge-{{ $appointment->status }}">
                                        {{ \Illuminate\Support\Str::headline($appointment->status) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td class="px-4 py-10" colspan="7">
                                    <x-empty icon="calendar" title="No appointments recorded."
                                             description="Scheduled and walk-in visits will be listed here." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection
