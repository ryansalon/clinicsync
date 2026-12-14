<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AppointmentReminderNotification extends AppointmentNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Appointment Reminder - ClinicSync')
            ->greeting('Hello '.$notifiable->name.'!')
            ->line('This is a reminder for your upcoming appointment.')
            ->line('Date: '.$this->fullDate())
            ->line('Time: '.$this->formattedTime())
            ->line('Physician: Dr. '.$this->physicianName())
            ->line('Queue number: #'.$this->appointment->queue_number)
            ->action('View appointment', route('patient.appointments.index'))
            ->line('If you cannot make it, please cancel ahead of time so others may use the slot.');
    }

    public function toSms(object $notifiable): string
    {
        return sprintf(
            '[ClinicSync] Reminder: Hi %s, your appointment is on %s at %s with Dr. %s (Queue #%d).',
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
            'type' => 'appointment_reminder',
            'appointment_id' => $this->appointment->id,
            'message' => 'Reminder: appointment on '.$this->shortDate().' at '.$this->formattedTime().'.',
        ];
    }
}
