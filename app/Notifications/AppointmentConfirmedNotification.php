<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AppointmentConfirmedNotification extends AppointmentNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        if ($this->isCalled()) {
            return (new MailMessage)
                ->subject('ClinicSync — You Have Been Called (Queue #'.$this->appointment->queue_number.')')
                ->greeting('Hello '.$notifiable->name.'!')
                ->line('Queue #'.$this->appointment->queue_number.' has been called.')
                ->line('Please proceed to Dr. '.$this->physicianName().' now.')
                ->action('View my appointments', route('patient.appointments.index'));
        }

        return (new MailMessage)
            ->subject('ClinicSync Appointment '.ucfirst($this->appointment->status))
            ->greeting('Hello '.$notifiable->name.'!')
            ->line('Your appointment has been '.$this->appointment->status.'.')
            ->line('Date: '.$this->fullDate())
            ->line('Time: '.$this->formattedTime())
            ->line('Physician: Dr. '.$this->physicianName())
            ->line('Queue number: #'.$this->appointment->queue_number)
            ->action('View my appointments', route('patient.appointments.index'))
            ->line('Please arrive at least 15 minutes before your scheduled time.');
    }

    public function toSms(object $notifiable): string
    {
        if ($this->isCalled()) {
            return sprintf(
                '[ClinicSync] Hi %s, Queue #%d has been called. Please proceed to Dr. %s now.',
                $notifiable->name,
                $this->appointment->queue_number,
                $this->physicianName(),
            );
        }

        return sprintf(
            '[ClinicSync] Hi %s, your appointment on %s at %s with Dr. %s is %s. Queue #%d.',
            $notifiable->name,
            $this->shortDate(),
            $this->formattedTime(),
            $this->physicianName(),
            $this->appointment->status,
            $this->appointment->queue_number,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $message = $this->isCalled()
            ? 'Queue #'.$this->appointment->queue_number.' has been called. Please proceed to Dr. '.$this->physicianName().'.'
            : 'Your appointment on '.$this->shortDate().' at '.$this->formattedTime()
                .' is '.$this->appointment->status.' (Queue #'.$this->appointment->queue_number.').';

        return [
            'type' => 'appointment_status',
            'appointment_id' => $this->appointment->id,
            'status' => $this->appointment->status,
            'message' => $message,
        ];
    }

    private function isCalled(): bool
    {
        return $this->appointment->called_at !== null;
    }
}
