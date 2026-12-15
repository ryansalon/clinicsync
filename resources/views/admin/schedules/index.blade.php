@extends('layouts.app')

@section('title', 'Physician schedules')

@php
    $days = [
        0 => 'Sunday',
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];
@endphp

@section('content')
    <x-page-header title="Physician schedules" description="Recurring weekly clinic hours for every outpatient physician · Mon–Sat, 8:00 AM – 5:00 PM.">
        <x-slot:actions>
            <button type="button" class="btn btn-primary w-full sm:w-auto" data-dialog-open="create-schedule-dialog">
                <x-icon name="plus" class="h-4 w-4" />
                Add schedule
            </button>
        </x-slot:actions>
    </x-page-header>

    <div id="create-schedule-dialog" data-dialog role="dialog" aria-modal="true" aria-labelledby="create-schedule-title"
         class="fixed inset-0 z-[60] hidden items-center justify-center p-4">
        <div class="absolute inset-0 bg-bright/45 backdrop-blur-xs" data-dialog-close></div>
        <div class="relative max-h-[90dvh] w-full max-w-xl overflow-y-auto rounded-lg border border-hairline bg-surface shadow-[0_16px_40px_-10px_rgba(24,32,29,0.22)]">
            <div class="flex items-center justify-between border-b border-hairline bg-surface-subtle/80 px-5 py-4">
                <h2 id="create-schedule-title" class="text-base font-semibold text-bright">Add physician schedule</h2>
                <button type="button" data-dialog-close aria-label="Close"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-meta transition hover:bg-rail-hover hover:text-bright md:min-h-9 md:min-w-9">
                    <x-icon name="x" class="h-4 w-4" />
                </button>
            </div>
            <form method="POST" action="{{ route('admin.schedules.store') }}" class="card-body space-y-4">
                @csrf

                <div>
                    <label for="schedule-physician" class="label">Physician</label>
                    <select id="schedule-physician" name="physician_id"
                            class="input @error('physician_id') input-invalid @enderror" required>
                        <option value="" disabled {{ old('physician_id') ? '' : 'selected' }}>Select a physician</option>
                        @foreach ($physicians as $physician)
                            <option value="{{ $physician->id }}" {{ old('physician_id') == $physician->id ? 'selected' : '' }}>
                                Dr. {{ $physician->user->name }} — {{ $physician->specialization }}
                            </option>
                        @endforeach
                    </select>
                    @error('physician_id')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="schedule-day" class="label">Day of week</label>
                        <select id="schedule-day" name="day_of_week" class="input" required>
                            @foreach ($days as $dayValue => $dayLabel)
                                <option value="{{ $dayValue }}" {{ (int) old('day_of_week', 1) === $dayValue ? 'selected' : '' }}>
                                    {{ $dayLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="schedule-start" class="label">Start time</label>
                        <input id="schedule-start" type="time" name="start_time"
                               value="{{ old('start_time') }}"
                               class="input cs-num @error('start_time') input-invalid @enderror" required>
                        @error('start_time')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="schedule-end" class="label">End time</label>
                        <input id="schedule-end" type="time" name="end_time"
                               value="{{ old('end_time') }}"
                               class="input cs-num @error('end_time') input-invalid @enderror" required>
                        @error('end_time')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="schedule-from" class="label">Effective from</label>
                        <input id="schedule-from" type="date" name="effective_from"
                               value="{{ old('effective_from') }}"
                               class="input cs-num @error('effective_from') input-invalid @enderror">
                        @error('effective_from')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="schedule-until" class="label">Effective until</label>
                        <input id="schedule-until" type="date" name="effective_until"
                               value="{{ old('effective_until') }}"
                               class="input cs-num @error('effective_until') input-invalid @enderror">
                        @error('effective_until')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex items-center gap-2.5">
                    <input id="schedule-active" type="checkbox" name="is_active" value="1"
                           class="h-4 w-4 rounded border-hairline-2 accent-brand"
                           {{ old('is_active', 1) ? 'checked' : '' }}>
                    <label for="schedule-active" class="label mb-0">Active schedule</label>
                </div>

                <div class="flex justify-end gap-3 border-t border-hairline pt-4">
                    <button type="button" class="btn btn-secondary" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <x-icon name="plus" class="h-4 w-4" />
                        Save schedule
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Filter bar --}}
    @php
        $filterChips = [];
        if ($physicianId) {
            $matchedPhysician = $physicians->firstWhere('id', (int) $physicianId);
            if ($matchedPhysician) {
                $filterChips[] = [
                    'label' => 'Dr. '.$matchedPhysician->user->name,
                    'url' => route('admin.schedules.index'),
                ];
            }
        }
    @endphp

    <x-filter-bar :action="route('admin.schedules.index')" submit-label="Filter" :chips="$filterChips">
        <x-slot:fields>
            <div class="flex-1">
                <label for="filter-physician" class="label">Physician</label>
                <div class="relative sm:max-w-md">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-meta">
                        <x-icon name="funnel" class="h-4 w-4" />
                    </span>
                    <select id="filter-physician" name="physician_id" class="input pl-9" data-auto-submit>
                        <option value="">All physicians</option>
                        @foreach ($physicians as $physician)
                            <option value="{{ $physician->id }}" {{ $physicianId == $physician->id ? 'selected' : '' }}>
                                Dr. {{ $physician->user->name }} — {{ $physician->specialization }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </x-slot:fields>
    </x-filter-bar>

    {{-- Schedules grouped by physician --}}
    <div class="mt-5 space-y-5">
        @forelse ($schedules->groupBy(fn ($s) => $s->physician->user->name) as $physicianName => $items)
            <section class="card">
                <div class="card-header flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <x-avatar :name="$physicianName" />
                        <div>
                            <h2 class="text-sm font-semibold tracking-tight text-bright">Dr. {{ $physicianName }}</h2>
                            <p class="mt-0.5 text-xs text-meta">{{ $items->first()->physician->specialization }}</p>
                        </div>
                    </div>
                    <span class="chip cs-num font-mono text-xs">
                        <x-icon name="calendar" class="h-3.5 w-3.5 text-brand" />
                        {{ $items->count() }} {{ \Illuminate\Support\Str::plural('window', $items->count()) }}
                    </span>
                </div>

                {{-- Mobile stacked cards --}}
                <div class="divide-y divide-hairline md:hidden">
                    @foreach ($items as $schedule)
                        <article class="space-y-2 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-semibold text-bright">
                                    {{ $days[$schedule->day_of_week] ?? '—' }}
                                </span>
                                <span class="badge badge-{{ $schedule->is_active ? 'enabled' : 'inactive' }}">
                                    {{ $schedule->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </div>

                            <p class="cs-num font-mono text-xs font-medium text-bright">
                                {{ \Illuminate\Support\Carbon::parse($schedule->start_time)->isoFormat('h:mm A') }} – {{ \Illuminate\Support\Carbon::parse($schedule->end_time)->isoFormat('h:mm A') }}
                            </p>

                            <p class="cs-num text-xs text-meta">
                                @if ($schedule->effective_from && $schedule->effective_until)
                                    {{ $schedule->effective_from->isoFormat('MMM D, YYYY') }} – {{ $schedule->effective_until->isoFormat('MMM D, YYYY') }}
                                @elseif ($schedule->effective_from)
                                    From {{ $schedule->effective_from->isoFormat('MMM D, YYYY') }}
                                @elseif ($schedule->effective_until)
                                    Until {{ $schedule->effective_until->isoFormat('MMM D, YYYY') }}
                                @else
                                    Ongoing availability
                                @endif
                            </p>

                            <div class="flex items-center justify-between gap-3 border-t border-hairline pt-2.5">
                                <form method="POST" action="{{ route('admin.schedules.update', $schedule) }}" class="flex-1">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="physician_id" value="{{ $schedule->physician_id }}">
                                    <input type="hidden" name="day_of_week" value="{{ $schedule->day_of_week }}">
                                    <input type="hidden" name="start_time" value="{{ substr($schedule->start_time, 0, 5) }}">
                                    <input type="hidden" name="end_time" value="{{ substr($schedule->end_time, 0, 5) }}">
                                    <input type="hidden" name="is_active" value="{{ $schedule->is_active ? 0 : 1 }}">
                                    <button type="submit" class="btn btn-secondary btn-sm w-full">
                                        <x-icon name="{{ $schedule->is_active ? 'x' : 'check' }}" class="h-4 w-4" />
                                        {{ $schedule->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('admin.schedules.destroy', $schedule) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm"
                                            data-confirm="Remove this availability window?">
                                        <x-icon name="trash" class="h-4 w-4" />
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>

                {{-- Desktop table --}}
                <div class="hidden overflow-x-auto md:block">
                    <table class="min-w-full">
                        <caption class="sr-only">Availability schedule for Dr. {{ $physicianName }}</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="table-head">Day</th>
                                <th scope="col" class="table-head">Window</th>
                                <th scope="col" class="table-head">Effective</th>
                                <th scope="col" class="table-head">Status</th>
                                <th scope="col" class="table-head text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-hairline">
                            @foreach ($items as $schedule)
                                <tr class="table-row">
                                    <td class="table-cell font-medium text-bright">
                                        {{ $days[$schedule->day_of_week] ?? '—' }}
                                    </td>
                                    <td class="table-cell cs-num font-mono text-xs whitespace-nowrap text-bright">
                                        {{ \Illuminate\Support\Carbon::parse($schedule->start_time)->isoFormat('h:mm A') }} – {{ \Illuminate\Support\Carbon::parse($schedule->end_time)->isoFormat('h:mm A') }}
                                    </td>
                                    <td class="table-cell cs-num whitespace-nowrap text-meta">
                                        @if ($schedule->effective_from && $schedule->effective_until)
                                            {{ $schedule->effective_from->isoFormat('MMM D, YYYY') }} – {{ $schedule->effective_until->isoFormat('MMM D, YYYY') }}
                                        @elseif ($schedule->effective_from)
                                            From {{ $schedule->effective_from->isoFormat('MMM D, YYYY') }}
                                        @elseif ($schedule->effective_until)
                                            Until {{ $schedule->effective_until->isoFormat('MMM D, YYYY') }}
                                        @else
                                            Ongoing
                                        @endif
                                    </td>
                                    <td class="table-cell">
                                        <span class="badge badge-{{ $schedule->is_active ? 'enabled' : 'inactive' }}">
                                            {{ $schedule->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                    <td class="table-cell text-right">
                                        <div class="inline-flex items-center gap-4">
                                            <form method="POST" action="{{ route('admin.schedules.update', $schedule) }}">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="physician_id" value="{{ $schedule->physician_id }}">
                                                <input type="hidden" name="day_of_week" value="{{ $schedule->day_of_week }}">
                                                <input type="hidden" name="start_time" value="{{ substr($schedule->start_time, 0, 5) }}">
                                                <input type="hidden" name="end_time" value="{{ substr($schedule->end_time, 0, 5) }}">
                                                <input type="hidden" name="is_active" value="{{ $schedule->is_active ? 0 : 1 }}">
                                                <button type="submit" class="btn btn-secondary btn-sm">
                                                    <x-icon name="{{ $schedule->is_active ? 'x' : 'check' }}" class="h-4 w-4" />
                                                    {{ $schedule->is_active ? 'Deactivate' : 'Activate' }}
                                                </button>
                                            </form>

                                            <form method="POST" action="{{ route('admin.schedules.destroy', $schedule) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger btn-sm"
                                                        data-confirm="Remove this availability window?">
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                    Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @empty
            <x-empty icon="calendar" title="No schedules yet"
                     description="Use “Add schedule” to publish a physician’s recurring clinic hours.">
                @if ($physicianId)
                    <x-slot:action>
                        <a href="{{ route('admin.schedules.index') }}" class="btn btn-secondary btn-sm">
                            Show all physicians
                        </a>
                    </x-slot:action>
                @endif
            </x-empty>
        @endforelse
    </div>
@endsection
