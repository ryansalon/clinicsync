<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AppointmentRescheduledNotification extends AppointmentNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('ClinicSync Appointment Rescheduled')
            ->greeting('Hello '.$notifiable->name.'!')
            ->line('Your appointment has been moved to a new slot.')
            ->line('New date: '.$this->fullDate())
            ->line('New time: '.$this->formattedTime())
            ->line('Physician: Dr. '.$this->physicianName())
            ->line('New queue number: #'.$this->appointment->queue_number)
            ->action('View my appointments', route('patient.appointments.index'))
            ->line('Please arrive at least 15 minutes before your scheduled time.');
    }

    public function toSms(object $notifiable): string
    {
        return sprintf(
            '[ClinicSync] Hi %s, your appointment was moved to %s at %s with Dr. %s. New queue #%d.',
            $notifiable->name,
            $this->shortDate(),
            $this->formattedTime(),
            $this->physicianName(),
            $this->appointment->queue_number,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'appointment_rescheduled',
            'appointment_id' => $this->appointment->id,
            'message' => 'Your appointment was moved to '.$this->shortDate().' at '.$this->formattedTime()
                .'. New queue number #'.$this->appointment->queue_number.'.',
        ];
    }
}
