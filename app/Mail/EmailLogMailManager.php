<?php

namespace App\Mail;

use App\Services\EmailLogger;
use Illuminate\Mail\MailManager;

/**
 * Laravel's mail manager, with each mailer it builds sending through a
 * LoggedTransport, so the e-mail log sees every message whichever mailer,
 * mailable or notification sent it. Bound in AppServiceProvider.
 */
class EmailLogMailManager extends MailManager
{
    public function build($config)
    {
        $mailer = parent::build($config);

        $mailer->setSymfonyTransport(
            new LoggedTransport($mailer->getSymfonyTransport(), $this->app->make(EmailLogger::class))
        );

        return $mailer;
    }
}
