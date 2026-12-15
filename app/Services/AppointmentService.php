<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Physician;
use App\Notifications\AppointmentCancelledNotification;
use App\Notifications\AppointmentConfirmedNotification;
use App\Notifications\AppointmentNotification;
use App\Notifications\AppointmentRescheduledNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentService
{
    public function __construct(private readonly PhysicianAvailability $availability) {}

    /**
     * Create an appointment for a patient and assign its daily queue number.
     *
     * @param  array{appointment_date: string, start_time: string, source?: string, status?: string, chief_complaint?: string|null, reason?: string|null, booked_by?: int|null}  $data
     */
    public function book(Patient $patient, Physician $physician, array $data): Appointment
    {
        $appointment = SequenceGenerator::retryTransaction(function () use ($patient, $physician, $data) {
            // Validation ran before the transaction; re-check daily capacity and
            // slot occupancy under the physician row lock so concurrent bookings
            // can never double-book a time slot or exceed the daily limit.
            $this->availability->guardCapacity($physician, $data['appointment_date']);

            $start = $data['start_time'];
            $startNormalized = Carbon::parse($start)->format('H:i:s');
            $end = $this->resolveEndTime($start, $physician);

            if ($this->availability->hasConflict($physician, $data['appointment_date'], $startNormalized, $end)) {
                throw ValidationException::withMessages([
                    'start_time' => 'The selected slot is already booked. Please choose another time.',
                ]);
            }

            $queueNumber = $this->nextQueueNumber($data['appointment_date']);

            $appointment = Appointment::create([
                'patient_id' => $patient->id,
                'physician_id' => $physician->id,
                'appointment_date' => $data['appointment_date'],
                'start_time' => $start,
                'end_time' => $end,
                'source' => $data['source'] ?? 'online',
                'status' => $data['status'] ?? Appointment::STATUS_PENDING,
                'chief_complaint' => $data['chief_complaint'] ?? null,
                'reason' => $data['reason'] ?? null,
                'queue_number' => $queueNumber,
                'booked_by' => $data['booked_by'] ?? null,
            ]);

            // Queue the confirmation only after the booking actually commits,
            // so a worker can never notify about a rolled-back appointment.
            $this->notifyPatientAfterCommit($appointment, new AppointmentConfirmedNotification($appointment));

            return $appointment;
        });

        PhysicianAvailability::flushCalendarCache();

        return $appointment;
    }

    public function cancel(Appointment $appointment, int $cancelledBy): void
    {
        DB::transaction(function () use ($appointment, $cancelledBy) {
            $appointment->update([
                'status' => Appointment::STATUS_CANCELLED,
                'handled_by' => $cancelledBy,
                'finished_at' => null,
            ]);

            $this->notifyPatientAfterCommit($appointment, new AppointmentCancelledNotification($appointment));
        });

        PhysicianAvailability::flushCalendarCache();
    }

    /**
     * Transition a queued appointment's status and notify the patient on actionable changes.
     */
    public function updateStatus(Appointment $appointment, string $status, int $handledBy): Appointment
    {
        $previousStatus = $appointment->status;

        if ($status === Appointment::STATUS_CANCELLED) {
            if ($previousStatus !== Appointment::STATUS_CANCELLED) {
                $this->cancel($appointment, $handledBy);
            }

            return $appointment->refresh();
        }

        $refreshed = DB::transaction(function () use ($appointment, $status, $handledBy, $previousStatus): Appointment {
            $completed = $status === Appointment::STATUS_COMPLETED;

            $appointment->update([
                'status' => $status,
                'handled_by' => $handledBy,
                'finished_at' => $completed ? ($appointment->finished_at ?? now()) : null,
            ]);

            $refreshed = $appointment->refresh();

            if ($status === Appointment::STATUS_CONFIRMED && $previousStatus !== Appointment::STATUS_CONFIRMED) {
                $this->notifyPatientAfterCommit($refreshed, new AppointmentConfirmedNotification($refreshed));
            }

            return $refreshed;
        });

        PhysicianAvailability::flushCalendarCache();

        return $refreshed;
    }

    /**
     * Stamp when a patient is called forward and notify them to proceed.
     */
    public function call(Appointment $appointment, int $handledBy): Appointment
    {
        return DB::transaction(function () use ($appointment, $handledBy): Appointment {
            $appointment->update([
                'called_at' => now(),
                'handled_by' => $handledBy,
                'status' => $appointment->status === Appointment::STATUS_PENDING
                    ? Appointment::STATUS_CONFIRMED
                    : $appointment->status,
            ]);

            $refreshed = $appointment->refresh();

            $this->notifyPatientAfterCommit($refreshed, new AppointmentConfirmedNotification($refreshed));

            return $refreshed;
        });
    }

    /**
     * Move an existing appointment to a new slot and re-issue its queue number.
     *
     * @param  array{appointment_date: string, start_time: string, physician_id?: int}  $data
     */
    public function reschedule(Appointment $appointment, array $data, int $handledBy): Appointment
    {
        $refreshed = SequenceGenerator::retryTransaction(function () use ($appointment, $data, $handledBy) {
            $physician = isset($data['physician_id'])
                ? Physician::findOrFail($data['physician_id'])
                : $appointment->physician;

            $date = $data['appointment_date'];

            // The appointment being moved is excluded, so a full day can still
            // be re-shuffled by the patient who already holds a slot on it.
            $this->availability->guardCapacity($physician, $date, $appointment->id);

            $startNormalized = Carbon::parse($data['start_time'])->format('H:i:s');
            $end = $this->resolveEndTime($data['start_time'], $physician);

            if ($this->availability->hasConflict($physician, $date, $startNormalized, $end, $appointment->id)) {
                throw ValidationException::withMessages([
                    'start_time' => 'The selected slot is already booked. Please choose another time.',
                ]);
            }

            $appointment->update([
                'physician_id' => $physician->id,
                'appointment_date' => $date,
                'start_time' => $data['start_time'],
                'end_time' => $end,
                'queue_number' => $this->nextQueueNumber($date, $appointment->id),
                'status' => Appointment::STATUS_PENDING,
                'handled_by' => $handledBy,
            ]);

            $refreshed = $appointment->refresh();

            $this->notifyPatientAfterCommit($refreshed, new AppointmentRescheduledNotification($refreshed));

            return $refreshed;
        });

        PhysicianAvailability::flushCalendarCache();

        return $refreshed;
    }

    /**
     * @param  int|null  $excludeId  Appointment whose current number must be ignored
     */
    private function nextQueueNumber(string $date, ?int $excludeId = null): int
    {
        // Trashed appointments keep their queue number forever, so count them
        // too — reusing one would trip the (appointment_date, queue_number)
        // unique index when an admin removes a queued row.
        $max = Appointment::query()
            ->withTrashed()
            ->forDate($date)
            ->when($excludeId !== null, fn ($query) => $query->where('id', '!=', $excludeId))
            ->lockForUpdate()
            ->max('queue_number');

        return ((int) $max) + 1;
    }

    private function resolveEndTime(string $startTime, Physician $physician): string
    {
        $slotMinutes = max((int) $physician->appointment_slot_minutes, 1);

        return date('H:i:s', strtotime($startTime) + $slotMinutes * 60);
    }

    private function notifyPatientAfterCommit(Appointment $appointment, AppointmentNotification $notification): void
    {
        DB::afterCommit(function () use ($appointment, $notification): void {
            $appointment->load(['patient.user', 'physician.user']);
            $appointment->patient?->user?->notify($notification);
        });
    }

    /**
     * Summarize active upcoming appointments grouped by month for staff and physician planning.
     *
     * @return Collection<int, array{month_key: string, month_label: string, count: int, first_date: string, next_date_label: string, dates: array<int, array{date: string, label: string, count: int}>}>
     */
    public function upcomingByMonth(?int $physicianId = null): Collection
    {
        $today = now()->toDateString();
        $currentTime = now()->format('H:i:s');

        $appointments = Appointment::query()
            ->active()
            ->where(function ($query) use ($today, $currentTime) {
                $query->whereDate('appointment_date', '>', $today)
                    ->orWhere(function ($sameDay) use ($today, $currentTime) {
                        $sameDay->whereDate('appointment_date', $today)
                            ->where('end_time', '>', $currentTime);
                    });
            })
            ->when($physicianId !== null, fn ($query) => $query->forPhysician($physicianId))
            ->orderBy('appointment_date')
            ->orderBy('start_time')
            ->get(['appointment_date']);

        return $appointments
            ->groupBy(fn (Appointment $appointment): string => $appointment->appointment_date->format('Y-m'))
            ->map(function (Collection $group, string $monthKey): array {
                /** @var Appointment $first */
                $first = $group->first();

                $dates = $group
                    ->groupBy(fn (Appointment $item): string => $item->appointment_date->toDateString())
                    ->map(function (Collection $dayGroup, string $dayString): array {
                        /** @var Appointment $dayFirst */
                        $dayFirst = $dayGroup->first();

                        return [
                            'date' => $dayString,
                            'label' => $dayFirst->appointment_date->isoFormat('MMM D'),
                            'count' => $dayGroup->count(),
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'month_key' => $monthKey,
                    'month_label' => $first->appointment_date->isoFormat('MMMM YYYY'),
                    'count' => $group->count(),
                    'first_date' => $first->appointment_date->toDateString(),
                    'next_date_label' => $first->appointment_date->isoFormat('ddd, MMM D'),
                    'dates' => $dates,
                ];
            })
            ->values();
    }
}
