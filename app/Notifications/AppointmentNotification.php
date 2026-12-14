<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

abstract class AppointmentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Appointment $appointment) {}

    /**
     * Only queue channels that have a deliverable destination on the recipient.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        $email = strtolower(trim((string) ($notifiable->email ?? '')));

        if ($email !== '' && ! str_ends_with($email, '@walkin.clinicsync.local')) {
            $channels[] = 'mail';
        }

        if (filled($notifiable->phone ?? null)) {
            $channels[] = 'sms';
        }

        return $channels;
    }

    /**
     * Persist in-app bell notifications immediately while keeping mail and SMS queued.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return [
            'database' => 'sync',
        ];
    }

    protected function fullDate(): string
    {
        return $this->appointment->appointment_date->isoFormat('dddd, MMM D, YYYY');
    }

    protected function shortDate(): string
    {
        return $this->appointment->appointment_date->isoFormat('MMM D');
    }

    protected function formattedTime(): string
    {
        return date('g:i A', strtotime((string) $this->appointment->start_time));
    }

    protected function physicianName(): string
    {
        return $this->appointment->physician->user->name;
    }
}
