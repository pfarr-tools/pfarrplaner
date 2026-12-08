<?php

namespace App\Mail;

use App\Models\People\User;
use App\Models\Service;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Sends the direct assignment notice to a poolmaster-selected pastor. */
class FuneralPoolmasterAssignment extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * Create a notification for a newly assigned pastor.
     *
     * @param  Service  $service  Funeral service.
     * @param  User  $recipient  Newly assigned pastor.
     * @param  string  $assignedBy  Name of the user who made the assignment.
     */
    public function __construct(
        private Service $service,
        private User $recipient,
        private string $assignedBy,
    ) {}

    /** Build the assignment email. */
    public function build(): self
    {
        return $this->subject('Neue Beerdigungseinteilung am '.$this->service->dateText())
            ->view('mail.notifications.funeral-poolmaster-assignment', [
                'service' => $this->service,
                'recipient' => $this->recipient,
                'assignedBy' => $this->assignedBy,
            ]);
    }
}
