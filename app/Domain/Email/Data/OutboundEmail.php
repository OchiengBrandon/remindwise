<?php

declare(strict_types=1);

namespace App\Domain\Email\Data;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** One email ready for a provider: rendered bodies, addresses, extra headers and attachments. */
final readonly class OutboundEmail
{
    /**
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     * @param  array<string, string>  $headers
     * @param  list<array{name: string, mime: string, content: string}>  $attachments  raw (not encoded) content
     */
    public function __construct(
        public string $reference,
        public string $fromEmail,
        public ?string $fromName,
        public string $to,
        public string $subject,
        public string $html,
        public string $text,
        public ?string $replyTo = null,
        public array $cc = [],
        public array $bcc = [],
        public array $headers = [],
        public array $attachments = [],
    ) {}

    /** "Name <email>" (or just the email). */
    public function from(): string
    {
        return (new Address($this->fromEmail, $this->fromName ?? ''))->toString();
    }

    /** The same email as a Symfony MIME message (SMTP, raw MIME for SES, the log driver). */
    public function toSymfony(): Email
    {
        $email = (new Email)
            ->from(new Address($this->fromEmail, $this->fromName ?? ''))
            ->to($this->to)
            ->subject($this->subject)
            ->html($this->html)
            ->text($this->text);
        if ($this->replyTo !== null) {
            $email->replyTo($this->replyTo);
        }
        foreach ($this->cc as $address) {
            $email->addCc($address);
        }
        foreach ($this->bcc as $address) {
            $email->addBcc($address);
        }
        foreach ($this->headers as $name => $value) {
            $email->getHeaders()->addTextHeader($name, $value);
        }
        foreach ($this->attachments as $file) {
            $email->attach($file['content'], $file['name'], $file['mime']);
        }

        return $email;
    }
}
