<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Mark a notification as read and redirect the user to its target screen.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $user = $request->user();
        $record = $user->notifications()->findOrFail($notification);

        if ($record->read_at === null) {
            $record->markAsRead();
        }

        $appointmentId = $record->data['appointment_id'] ?? null;

        if ($user->hasRole('patient')) {
            return $appointmentId !== null
                ? redirect()->route('patient.appointments.show', $appointmentId)
                : redirect()->route('patient.appointments.index');
        }

        if ($user->hasAnyRole(['administrator', 'receptionist'])) {
            return redirect()->route('admin.queue.index');
        }

        if ($user->hasRole('physician')) {
            return redirect()->route('physician.dashboard');
        }

        return redirect('/');
    }

    /**
     * Mark one of the signed-in user's notifications as read.
     */
    public function read(Request $request, string $notification): RedirectResponse
    {
        $record = $request->user()
            ->notifications()
            ->findOrFail($notification);

        $record->markAsRead();

        return back();
    }

    /**
     * Mark every unread notification as read.
     */
    public function readAll(Request $request): RedirectResponse
    {
        $request->user()
            ->unreadNotifications()
            ->update(['read_at' => now()]);

        return back()->with('status', 'All notifications marked as read.');
    }
}
