@extends('layouts.app')

@section('title', "Today's consultation queue")

@section('content')
    <x-page-header title="Today's consultation queue"
                   description="{{ $physician->physician_number }} · {{ \Illuminate\Support\Str::headline($physician->specialization) }} · {{ $physician->appointment_slot_minutes }}-minute consultation slots" />

    {{-- Live caseload stats, next patient spotlight, and today's queue --}}
    <div id="live-physician-queue"
         data-poll
         data-poll-url="{{ route('physician.dashboard') }}"
         data-poll-interval="30000"
         aria-live="polite">
        @include('physician.partials.board')
    </div>

    {{-- Unified upcoming schedule: flat hairline month strip + appointments list --}}
    <section class="card mt-6 overflow-hidden">
        <div class="card-header flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-semibold tracking-[-0.015em] text-bright">
                    Upcoming appointments
                    @if ($selectedMonth !== null)
                        <span class="font-normal text-brand">· {{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $selectedMonth)->isoFormat('MMMM YYYY') }}</span>
                    @endif
                </h2>
                <p class="mt-0.5 text-xs text-meta">
                    {{ $selectedMonth !== null ? 'Active bookings in the selected month.' : 'Upcoming schedules by month and scheduled future consultations.' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($selectedMonth !== null)
                    <a href="{{ route('physician.dashboard') }}" class="btn btn-ghost btn-sm text-brand">
                        Show all upcoming
                    </a>
                @endif
                <span class="chip cs-num font-mono text-xs">
                    <x-icon name="calendar" class="h-3.5 w-3.5 text-brand" />
                    {{ $upcomingMonths->sum('count') }} booked total
                </span>
            </div>
        </div>

        @if ($upcomingMonths->isNotEmpty())
            <div class="border-b border-hairline bg-canvas/50">
                <p class="px-5 pt-3 pb-1 font-mono text-xs font-semibold tracking-[0.04em] text-read uppercase">Upcoming schedules by month</p>
                <div class="grid divide-y divide-hairline sm:grid-cols-2 sm:divide-x sm:divide-y-0 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($upcomingMonths as $month)
                        @php
                            $isSelected = $selectedMonth === $month['month_key'];
                        @endphp
                        <a href="{{ route('physician.dashboard', $isSelected ? [] : ['month' => $month['month_key']]) }}"
                           class="group block px-5 py-3 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand {{ $isSelected ? 'bg-brand-tint/60' : 'hover:bg-surface' }}">
                            <div class="flex items-start justify-between gap-2">
                                <p class="text-sm font-semibold text-bright group-hover:text-brand">{{ $month['month_label'] }}</p>
                                <span class="badge badge-confirmed cs-num font-mono text-xs shrink-0">
                                    {{ $month['count'] }} booked
                                </span>
                            </div>
                            <p class="cs-num mt-1 text-xs text-meta">
                                Next: <span class="font-medium text-read">{{ $month['next_date_label'] }}</span>
                            </p>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Mobile stacked cards (below md) --}}
        <div class="divide-y divide-hairline md:hidden">
            @forelse ($upcoming as $appointment)
                <article class="space-y-2 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <span class="cs-num font-mono text-xs font-semibold text-bright">
                            {{ $appointment->appointment_date->isoFormat('ddd, MMM D, YYYY') }}
                        </span>
                        <div class="flex items-center gap-1.5">
                            <span class="font-mono text-xs font-bold text-brand cs-num">#{{ $appointment->queue_number }}</span>
                            <span class="badge badge-{{ $appointment->status }}">{{ \Illuminate\Support\Str::headline($appointment->status) }}</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <x-avatar :name="$appointment->patient->user->name" size="sm" />
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <p class="text-sm font-semibold text-bright">{{ $appointment->patient->user->name }}</p>
                                <x-patient-visit-badge :patient="$appointment->patient" />
                            </div>
                            <p class="cs-num font-mono text-xs text-meta">
                                {{ \Illuminate\Support\Carbon::parse($appointment->start_time)->isoFormat('h:mm A') }}
                                · {{ $appointment->patient->patient_number }}
                            </p>
                        </div>
                    </div>
                </article>
            @empty
                <div class="p-6">
                    <x-empty icon="calendar" title="No upcoming appointments"
                             description="No upcoming appointments scheduled." />
                </div>
            @endforelse
        </div>

        {{-- Desktop table (md and up) --}}
        <div class="hidden overflow-x-auto md:block">
            @if ($upcoming->isNotEmpty())
                <table class="w-full text-left">
                    <caption class="sr-only">Upcoming physician appointments</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="table-head">Date</th>
                            <th scope="col" class="table-head">Time</th>
                            <th scope="col" class="table-head">Patient</th>
                            <th scope="col" class="table-head">Queue #</th>
                            <th scope="col" class="table-head">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($upcoming as $appointment)
                            <tr class="table-row">
                                <td class="table-cell cs-num whitespace-nowrap text-bright">{{ $appointment->appointment_date->isoFormat('dddd, MMM D, YYYY') }}</td>
                                <td class="table-cell cs-num font-mono text-xs whitespace-nowrap text-bright">{{ \Illuminate\Support\Carbon::parse($appointment->start_time)->isoFormat('h:mm A') }}</td>
                                <td class="table-cell">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :name="$appointment->patient->user->name" size="sm" />
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <p class="font-semibold text-bright">{{ $appointment->patient->user->name }}</p>
                                                <x-patient-visit-badge :patient="$appointment->patient" />
                                            </div>
                                            <p class="font-mono text-xs text-meta">{{ $appointment->patient->patient_number }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="table-cell cs-num font-mono font-semibold text-brand">#{{ $appointment->queue_number }}</td>
                                <td class="table-cell">
                                    <span class="badge badge-{{ $appointment->status }}">{{ \Illuminate\Support\Str::headline($appointment->status) }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="p-8">
                    <x-empty icon="calendar" title="No upcoming appointments"
                             description="No upcoming appointments scheduled." />
                </div>
            @endif
        </div>
    </section>
@endsection
