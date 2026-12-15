<div class="card">
    <div class="card-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-semibold tracking-[-0.015em] text-bright">Consultation queue</h2>
            <p class="mt-0.5 text-xs text-meta cs-num">{{ now()->isoFormat('dddd, MMM D, YYYY') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="chip border-brand-border bg-brand-tint text-brand">
                <span class="h-2 w-2 rounded-full bg-brand" aria-hidden="true"></span>
                <span>Live updates</span>
                <span data-poll-status="live-physician-queue" class="font-mono text-xs text-brand">· Auto</span>
            </span>
            <span class="chip cs-num font-mono text-xs">
                <x-icon name="users" class="h-3.5 w-3.5 text-meta" />
                {{ $queue->count() }} in queue
            </span>
        </div>
    </div>

    {{-- Mobile stacked cards (below md) --}}
    <div class="divide-y divide-hairline md:hidden">
        @forelse ($queue as $appointment)
            @php
                $isCallingRow = $appointment->called_at !== null && $appointment->status === 'confirmed';
            @endphp
            <article class="space-y-3 p-4 {{ $isCallingRow ? 'bg-brand-tint/45' : '' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="cs-num font-mono text-base font-bold text-brand">#{{ $appointment->queue_number }}</span>
                    <span class="badge badge-{{ $isCallingRow ? 'in_progress' : $appointment->status }}">
                        {{ $isCallingRow ? 'Called' : \Illuminate\Support\Str::headline($appointment->status) }}
                    </span>
                </div>

                <div class="flex items-start gap-3">
                    <x-avatar :name="$appointment->patient->user->name" size="sm" />
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <a href="{{ route('physician.patients.show', $appointment->patient) }}"
                               class="font-semibold text-bright hover:text-brand hover:underline">
                                {{ $appointment->patient->user->name }}
                            </a>
                            <x-patient-visit-badge :patient="$appointment->patient" />
                            @if ($appointment->patient->activeAllergies->isNotEmpty())
                                <span class="inline-flex items-center gap-1 rounded-full border border-danger-border bg-danger-tint px-2 py-0.5 text-xs font-semibold text-danger">
                                    <x-icon name="exclamation-triangle" class="h-3.5 w-3.5 shrink-0" />
                                    Allergies: {{ $appointment->patient->activeAllergies->pluck('allergen')->implode(', ') }}
                                </span>
                            @endif
                        </div>
                        <p class="font-mono text-xs text-meta">{{ $appointment->patient->patient_number }}</p>
                        <p class="mt-1 cs-num font-mono text-xs text-read">
                            {{ \Illuminate\Support\Carbon::parse($appointment->start_time)->isoFormat('h:mm A') }} – {{ \Illuminate\Support\Carbon::parse($appointment->end_time)->isoFormat('h:mm A') }}
                        </p>
                        @if ($appointment->chief_complaint)
                            <p class="mt-1 text-xs font-medium text-bright">
                                <span class="font-normal text-meta">Complaint:</span> {{ $appointment->chief_complaint }}
                            </p>
                        @endif
                    </div>
                </div>

                <div class="border-t border-hairline pt-2.5">
                    @php
                        $isPrimaryAction = $isCallingRow || ($nextPatient !== null && $nextPatient->id === $appointment->id);
                    @endphp
                    @if (in_array($appointment->status, ['pending', 'confirmed'], true))
                        <a href="{{ route('physician.consultation', $appointment) }}" class="btn {{ $isPrimaryAction ? 'btn-primary' : 'btn-secondary' }} btn-sm w-full">
                            Start consultation
                            <x-icon name="arrow-right" class="h-4 w-4" />
                        </a>
                    @elseif ($appointment->status === 'completed')
                        @if ($appointment->encounter)
                            <a href="{{ route('physician.encounters.show', $appointment->encounter) }}" class="btn btn-secondary btn-sm w-full">
                                <x-icon name="document" class="h-4 w-4" />
                                View encounter
                            </a>
                        @else
                            <span class="inline-flex items-center gap-1 py-1 text-xs font-medium text-ok">
                                <x-icon name="check-circle" class="h-4 w-4" />
                                Done
                            </span>
                        @endif
                    @else
                        <span class="text-xs text-meta">—</span>
                    @endif
                </div>
            </article>
        @empty
            <div class="p-8">
                @if (! ($scheduleStatus['is_active_now'] ?? true))
                    <x-empty icon="clock"
                             :title="($scheduleStatus['state'] ?? '') === 'closed_day' ? 'No clinic schedule today' : 'No active schedule at this hour'"
                             description="Only upcoming appointments are scheduled outside clinic hours. Review your upcoming schedule below." />
                @else
                    <x-empty icon="clock" title="No patients are queued"
                             description="No patients are queued for today. New arrivals will appear here as they check in.">
                        <x-slot:action>
                            <a href="{{ route('physician.availability.index') }}" class="btn btn-secondary btn-sm">
                                <x-icon name="calendar" class="h-4 w-4" />
                                Manage availability
                            </a>
                        </x-slot:action>
                    </x-empty>
                @endif
            </div>
        @endforelse
    </div>

    {{-- Desktop table (md and up) --}}
    <div class="hidden overflow-x-auto md:block">
        @if ($queue->isNotEmpty())
            <table class="w-full text-left">
                <caption class="sr-only">Today's physician consultation queue</caption>
                <thead>
                    <tr>
                        <th scope="col" class="table-head">Queue #</th>
                        <th scope="col" class="table-head">Patient</th>
                        <th scope="col" class="table-head">Scheduled time</th>
                        <th scope="col" class="table-head">Complaint</th>
                        <th scope="col" class="table-head">Status</th>
                        <th scope="col" class="table-head text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($queue as $appointment)
                        @php
                            $isCallingRow = $appointment->called_at !== null && $appointment->status === 'confirmed';
                        @endphp
                        <tr class="table-row {{ $isCallingRow ? 'table-row-calling' : '' }}">
                            <td class="table-cell cs-num">
                                <span class="inline-flex h-8 min-w-9 items-center justify-center rounded-md border border-brand-border bg-brand-tint px-2.5 font-mono text-sm font-bold text-brand">
                                    #{{ $appointment->queue_number }}
                                </span>
                            </td>
                            <td class="table-cell">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$appointment->patient->user->name" size="sm" />
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <a href="{{ route('physician.patients.show', $appointment->patient) }}"
                                               class="font-semibold text-bright hover:text-brand hover:underline">
                                                {{ $appointment->patient->user->name }}
                                            </a>
                                            <x-patient-visit-badge :patient="$appointment->patient" />
                                            @if ($appointment->patient->activeAllergies->isNotEmpty())
                                                <span class="inline-flex items-center gap-1 rounded-full border border-danger-border bg-danger-tint px-2 py-0.5 text-xs font-semibold text-danger">
                                                    <x-icon name="exclamation-triangle" class="h-3.5 w-3.5 shrink-0" />
                                                    Allergies: {{ $appointment->patient->activeAllergies->pluck('allergen')->implode(', ') }}
                                                </span>
                                            @endif
                                        </div>
                                        <p class="font-mono text-xs text-meta">{{ $appointment->patient->patient_number }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="table-cell cs-num font-mono text-xs whitespace-nowrap text-bright">
                                {{ \Illuminate\Support\Carbon::parse($appointment->start_time)->isoFormat('h:mm A') }} – {{ \Illuminate\Support\Carbon::parse($appointment->end_time)->isoFormat('h:mm A') }}
                            </td>
                            <td class="table-cell">
                                {{ $appointment->chief_complaint ?: '—' }}
                            </td>
                            <td class="table-cell">
                                <span class="badge badge-{{ $isCallingRow ? 'in_progress' : $appointment->status }}">
                                    {{ $isCallingRow ? 'Called' : \Illuminate\Support\Str::headline($appointment->status) }}
                                </span>
                            </td>
                            <td class="table-cell text-right">
                                @php
                                    $isPrimaryAction = $isCallingRow || ($nextPatient !== null && $nextPatient->id === $appointment->id);
                                @endphp
                                @if (in_array($appointment->status, ['pending', 'confirmed'], true))
                                    <a href="{{ route('physician.consultation', $appointment) }}" class="btn {{ $isPrimaryAction ? 'btn-primary' : 'btn-secondary' }} btn-sm">
                                        Start consultation
                                        <x-icon name="arrow-right" class="h-4 w-4" />
                                    </a>
                                @elseif ($appointment->status === 'completed')
                                    @if ($appointment->encounter)
                                        <a href="{{ route('physician.encounters.show', $appointment->encounter) }}" class="btn btn-secondary btn-sm">
                                            <x-icon name="document" class="h-4 w-4" />
                                            View encounter
                                        </a>
                                    @else
                                        <span class="inline-flex items-center gap-1 text-xs font-medium text-ok">
                                            <x-icon name="check-circle" class="h-4 w-4" />
                                            Done
                                        </span>
                                    @endif
                                @else
                                    <span class="text-meta">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="p-8">
                @if (! ($scheduleStatus['is_active_now'] ?? true))
                    <x-empty icon="clock"
                             :title="($scheduleStatus['state'] ?? '') === 'closed_day' ? 'No clinic schedule today' : 'No active schedule at this hour'"
                             description="Only upcoming appointments are scheduled outside clinic hours. Review your upcoming schedule below." />
                @else
                    <x-empty icon="clock" title="No patients are queued"
                             description="No patients are queued for today. New arrivals will appear here as they check in.">
                        <x-slot:action>
                            <a href="{{ route('physician.availability.index') }}" class="btn btn-secondary btn-sm">
                                <x-icon name="calendar" class="h-4 w-4" />
                                Manage availability
                            </a>
                        </x-slot:action>
                    </x-empty>
                @endif
            </div>
        @endif
    </div>
</div>
