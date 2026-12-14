<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AppointmentCancelledNotification extends AppointmentNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('ClinicSync Appointment Cancelled')
            ->greeting('Hello '.$notifiable->name.'!')
            ->line('Your clinic appointment has been cancelled.')
            ->line('Date: '.$this->fullDate())
            ->line('Time: '.$this->formattedTime())
            ->line('Physician: Dr. '.$this->physicianName())
            ->action('Book a new appointment', route('patient.appointments.create'));
    }

    public function toSms(object $notifiable): string
    {
        return sprintf(
            '[ClinicSync] Hi %s, your appointment on %s at %s with Dr. %s has been cancelled.',
            $notifiable->name,
            $this->shortDate(),
            $this->formattedTime(),
            $this->physicianName(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'appointment_status',
            'appointment_id' => $this->appointment->id,
            'message' => 'Your appointment on '.$this->shortDate().' at '.$this->formattedTime().' was cancelled.',
        ];
    }
}
