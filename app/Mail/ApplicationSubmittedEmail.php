<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use App\Models\Application;

class ApplicationSubmittedEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $trackingNumber;
    public string $currentStatus;
    public string $applicantEmail;

    /** Where the applicant follows it, when not the public tracking page (a portal renewal). */
    public ?string $trackUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(string $trackingNumber, string $currentStatus, string $applicantEmail, ?string $trackUrl = null)
    {
        $this->trackingNumber = $trackingNumber;
        $this->currentStatus = $currentStatus;
        $this->applicantEmail = $applicantEmail;
        $this->trackUrl = $trackUrl;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Application Successfully Submitted — ARMS',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.application_submitted',
        );
    }
}
