<?php

namespace App\Http\Controllers\Physician;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Encounter;
use App\Models\Physician;
use App\Services\AppointmentService;
use App\Services\PhysicianAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly PhysicianAvailability $availability,
    ) {}

    /**
     * Physician home: today's consultation queue and caseload counters.
     */
    public function index(Request $request): View|JsonResponse
    {
        $physician = $request->user()->physician;

        abort_if($physician === null, 404);

        $today = now()->toDateString();
        $currentTime = now()->format('H:i:s');
        $scheduleStatus = $this->availability->liveStatusForPhysician($physician);

        $queue = Appointment::query()
            ->forPhysician($physician->id)
            ->forDate($today)
            ->with([
                'patient' => fn ($q) => $q
                    ->with(['user', 'activeAllergies'])
                    ->withCount([
                        'encounters',
                        'appointments as completed_appointments_count' => fn ($a) => $a->where('status', Appointment::STATUS_COMPLETED),
                    ]),
                'encounter',
            ])
            ->orderBy('queue_number')
            ->get();

        $boardData = $this->boardData($physician, $queue, $scheduleStatus);

        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('physician.partials.board', $boardData)->render(),
            ]);
        }

        $rawMonth = $request->query('month');
        $selectedMonth = is_string($rawMonth) && preg_match('/^\d{4}-\d{2}$/', $rawMonth) === 1
            ? rescue(fn () => Carbon::createFromFormat('!Y-m', $rawMonth)->format('Y-m') === $rawMonth ? $rawMonth : null, null, false)
            : null;

        $upcomingQuery = Appointment::query()
            ->forPhysician($physician->id)
            ->active()
            ->with([
                'patient' => fn ($q) => $q
                    ->with('user')
                    ->withCount([
                        'encounters',
                        'appointments as completed_appointments_count' => fn ($a) => $a->where('status', Appointment::STATUS_COMPLETED),
                    ]),
            ])
            ->orderBy('appointment_date')
            ->orderBy('start_time');

        if ($selectedMonth !== null) {
            $monthStart = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth()->toDateString();
            $rangeStart = $monthStart->toDateString() < $today ? $today : $monthStart->toDateString();

            $upcomingQuery
                ->whereDate('appointment_date', '<=', $monthEnd)
                ->where(function ($query) use ($rangeStart, $today, $currentTime) {
                    if ($rangeStart === $today) {
                        $query->whereDate('appointment_date', '>', $today)
                            ->orWhere(function ($sameDay) use ($today, $currentTime) {
                                $sameDay->whereDate('appointment_date', $today)
                                    ->where('end_time', '>', $currentTime);
                            });
                    } else {
                        $query->whereDate('appointment_date', '>=', $rangeStart);
                    }
                });
        } elseif ($scheduleStatus['state'] === 'before_hours') {
            $upcomingQuery->where(function ($query) use ($today, $currentTime) {
                $query->whereDate('appointment_date', '>', $today)
                    ->orWhere(function ($sameDay) use ($today, $currentTime) {
                        $sameDay->whereDate('appointment_date', $today)
                            ->where('end_time', '>', $currentTime);
                    });
            });
        } else {
            $upcomingQuery->whereDate('appointment_date', '>', $today);
        }

        return view('physician.dashboard', $boardData + [
            'physician' => $physician,
            'selectedMonth' => $selectedMonth,
            'upcomingMonths' => $this->appointments->upcomingByMonth($physician->id),
            'upcoming' => $upcomingQuery->limit(20)->get(),
        ]);
    }

    /**
     * @param  Collection<int, Appointment>  $queue
     * @param  array<string, mixed>  $scheduleStatus
     * @return array<string, mixed>
     */
    private function boardData(Physician $physician, $queue, array $scheduleStatus): array
    {
        $isActiveNow = (bool) ($scheduleStatus['is_active_now'] ?? false);
        $visibleQueue = $isActiveNow ? $queue : collect();
        $waiting = $visibleQueue->whereIn('status', [Appointment::STATUS_PENDING, Appointment::STATUS_CONFIRMED]);

        return [
            'queue' => $visibleQueue,
            'waiting' => $waiting,
            'nextPatient' => $isActiveNow ? $waiting->first() : null,
            'completedToday' => $queue->where('status', Appointment::STATUS_COMPLETED)->count(),
            'encounterCount' => Encounter::query()->where('physician_id', $physician->id)->count(),
            'scheduleStatus' => $scheduleStatus,
        ];
    }
}
