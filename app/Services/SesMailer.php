<?php

namespace App\Services;

use App\Models\Attendee;
use App\Models\EmailCampaign;
use App\Models\EmailRecipient;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Builds the CPD message (text + HTML, optional certificate attachment) and
 * hands the raw MIME document to the SES v2 client.
 */
class SesMailer
{
    public function __construct(
        private readonly SesClient $ses,
        private readonly CertificateRenderer $renderer,
    ) {}

    public function isConfigured(): bool
    {
        return $this->ses->isConfigured();
    }

    public function region(): string
    {
        return $this->ses->region();
    }

    public function sendCampaign(EmailCampaign $campaign, EmailRecipient $recipient): string
    {
        return $this->deliver($this->compose($campaign, $recipient));
    }

    /**
     * Send the campaign content (placeholders filled from the first recipient)
     * or, when no campaign is given, a simple connectivity test.
     */
    public function sendTest(string $to, ?EmailCampaign $campaign = null, ?EmailRecipient $recipient = null): string
    {
        if ($campaign && $recipient) {
            $test = clone $recipient;
            $test->email = $to;
            $test->setRelation('attendee', $recipient->attendee);

            $email = $this->compose($campaign, $test);
            $email->subject('[TEST] '.$email->getSubject());

            return $this->deliver($email);
        }

        $fromAddress = $this->fromAddress();
        $fromName = $this->fromName();
        $subject = 'SES test — '.config('app.name');

        $email = (new Email)
            ->from(new Address($fromAddress, $fromName))
            ->to(new Address($to))
            ->subject($subject)
            ->text("This is a test message from the CPD admin panel.\n\nSES region: {$this->ses->region()}")
            ->html($this->wrap(
                '<p>This is a test message from the CPD admin panel.</p>'
                .'<p>SES region: <strong>'.e($this->ses->region()).'</strong></p>'
                .'<p>If you can read this, the AWS credentials and sender identity are working.</p>'
            ));

        return $this->deliver($email);
    }

    public function preview(EmailCampaign $campaign, EmailRecipient $recipient): string
    {
        return (string) $this->compose($campaign, $recipient)->getHtmlBody();
    }

    public function compose(EmailCampaign $campaign, EmailRecipient $recipient): Email
    {
        $campaign->loadMissing('seminar.entries');

        $attendee = $recipient->attendee;
        $attendee?->loadMissing('seminar.entries');

        $values = $this->placeholders($campaign, $recipient, $attendee);

        $subject = $this->fill($campaign->subject, $values, escape: false);

        if ($campaign->is_html) {
            $htmlBody = $this->fill($campaign->body, $values, escape: true);
            $textBody = trim(html_entity_decode(strip_tags($htmlBody), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        } else {
            $textBody = $this->fill($campaign->body, $values, escape: false);
            $htmlBody = nl2br(e($textBody), false);
        }

        $email = (new Email)
            ->from(new Address($campaign->from_email ?: $this->fromAddress(), $campaign->from_name ?: $this->fromName()))
            ->to($recipient->name ? new Address($recipient->email, $recipient->name) : new Address($recipient->email))
            ->subject($subject)
            ->text($textBody !== '' ? $textBody : $subject)
            ->html($this->wrap($htmlBody));

        if ($campaign->reply_to) {
            $email->replyTo(new Address($campaign->reply_to));
        }

        if ($campaign->attach_certificate && $attendee) {
            $path = $this->certificatePath($attendee);

            if ($path) {
                $email->attachFromPath($path, $attendee->fileName(), 'application/pdf');
            }
        }

        return $email;
    }

    private function deliver(Email $email): string
    {
        $from = $email->getFrom()[0] ?? null;

        if (! $from) {
            throw new SesException('The message has no From address.');
        }

        return $this->ses->sendRaw(
            $email->toString(),
            $from->getAddress(),
            array_map(fn (Address $a) => $a->getAddress(), $email->getTo()),
            array_map(fn (Address $a) => $a->getAddress(), $email->getReplyTo()),
        );
    }

    /**
     * @return array<string, string>
     */
    private function placeholders(EmailCampaign $campaign, EmailRecipient $recipient, ?Attendee $attendee): array
    {
        $seminar = $attendee?->seminar ?: $campaign->seminar;

        $values = [
            'name' => $recipient->name ?: 'there',
            'email' => $recipient->email,
            'serial' => (string) $recipient->serial,
            'nrc' => (string) $attendee?->nrc,
            'pa' => (string) $attendee?->pa,
            'month_label' => (string) $seminar?->month_label,
            'seminar_title' => (string) ($seminar?->entries->first()?->title ?? $seminar?->month_label),
            'seminar_date' => $seminar?->event_date?->format('j F Y') ?? '',
            'cpd_hours' => (string) $seminar?->cpd_hours_text,
            'certificate_url' => '',
        ];

        if ($campaign->include_link && $attendee) {
            $values['certificate_url'] = URL::temporarySignedRoute(
                'certificates.public-download',
                now()->addDays((int) config('cpd.email.link_days', 30)),
                ['attendee' => $attendee->id],
            );
        }

        return $values;
    }

    private function fill(string $template, array $values, bool $escape): string
    {
        $filled = preg_replace_callback(
            '/\{\{\s*([a-z_]+)\s*\}\}/i',
            function (array $match) use ($values, $escape) {
                $value = (string) ($values[strtolower($match[1])] ?? '');

                return $escape ? e($value) : $value;
            },
            $template,
        );

        return $filled ?? $template;
    }

    /**
     * Use the cached PDF when present, otherwise render one on demand.
     */
    private function certificatePath(Attendee $attendee): ?string
    {
        if ($attendee->certificate_path && File::exists($attendee->certificate_path)) {
            return $attendee->certificate_path;
        }

        try {
            $path = $this->renderer->render($attendee);

            $attendee->forceFill([
                'status' => 'issued',
                'certificate_path' => $path,
                'issued_at' => $attendee->issued_at ?? now(),
                'error' => null,
            ])->save();

            return $path;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function fromAddress(): string
    {
        $address = config('cpd.email.from_address') ?: config('mail.from.address');

        if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            throw new SesException('Set CPD_EMAIL_FROM (or MAIL_FROM_ADDRESS) to a verified SES address.');
        }

        return $address;
    }

    private function fromName(): string
    {
        return (string) (config('cpd.email.from_name') ?: config('mail.from.name') ?: config('app.name'));
    }

    private function wrap(string $inner): string
    {
        $brand = e((string) ($this->fromName() ?: 'CPD Certificates'));

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$brand}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:28px 12px;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">
<tr><td style="background:#0f172a;padding:20px 28px;color:#ffffff;font-size:18px;font-weight:bold;">{$brand}</td></tr>
<tr><td style="padding:28px;color:#334155;font-size:15px;line-height:1.65;">{$inner}</td></tr>
<tr><td style="padding:16px 28px;border-top:1px solid #e2e8f0;color:#94a3b8;font-size:12px;line-height:1.5;">This email was sent by {$brand}. Please do not reply to this automated message.</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
HTML;
    }
}
