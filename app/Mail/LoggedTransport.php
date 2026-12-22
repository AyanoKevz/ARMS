<?php

namespace App\Mail;

use App\Services\EmailLogger;
use RuntimeException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Throwable;

/**
 * Wraps the real mail transport (SMTP on the live server) so every message
 * is logged with the mail server's answer: accepted (sent) or refused, with
 * its error (failed). The error is rethrown, so sending behaves exactly as
 * before — queued e-mails are still retried.
 *
 * Installed on every mailer by EmailLogMailManager.
 */
final class LoggedTransport implements TransportInterface
{
    public function __construct(
        private readonly TransportInterface $transport,
        private readonly EmailLogger $logger,
    ) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        try {
            $sent = $this->transport->send($message, $envelope);
        } catch (Throwable $e) {
            $this->logger->record($message, $e);

            throw $e;
        }

        $this->logger->record($message, $sent ? null : new RuntimeException('The mail server did not accept the message.'), $sent);

        return $sent;
    }

    /** The transport underneath, e.g. for code that needs the SMTP one. */
    public function inner(): TransportInterface
    {
        return $this->transport;
    }

    public function __toString(): string
    {
        return (string) $this->transport;
    }
}
