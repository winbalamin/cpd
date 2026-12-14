<?php

namespace App\Jobs;

use App\Models\EmailRecipient;
use App\Services\SesMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivers one campaign message. Keeping this per-recipient means a single
 * bad address cannot block the rest, and failed messages can be retried.
 */
class SendCampaignEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public int $timeout = 120;

    public function __construct(public readonly int $recipientId) {}

    public function handle(SesMailer $mailer): void
    {
        $recipient = EmailRecipient::with(['campaign.seminar', 'attendee.seminar.entries'])
            ->find($this->recipientId);

        if (! $recipient || $recipient->status === 'sent') {
            return;
        }

        $campaign = $recipient->campaign;

        if (! $campaign || $campaign->status === 'draft') {
            return;
        }

        if (! $mailer->isConfigured()) {
            $this->markFailed($recipient, 'AWS SES credentials are not configured.');

            return;
        }

        $recipient->increment('attempts');

        try {
            $messageId = $mailer->sendCampaign($campaign, $recipient);
        } catch (Throwable $e) {
            $recipient->forceFill(['error' => Str::limit($e->getMessage(), 500)])->save();

            throw $e;
        }

        $recipient->forceFill([
            'status' => 'sent',
            'message_id' => $messageId,
            'error' => null,
            'sent_at' => now(),
        ])->save();

        $campaign->refreshProgress();
    }

    public function failed(?Throwable $e): void
    {
        $recipient = EmailRecipient::find($this->recipientId);

        if (! $recipient) {
            return;
        }

        $recipient->forceFill([
            'status' => 'failed',
            'error' => Str::limit($e?->getMessage() ?? 'Delivery failed.', 500),
        ])->save();

        $recipient->campaign?->refreshProgress();
    }

    private function markFailed(EmailRecipient $recipient, string $message): void
    {
        $recipient->forceFill([
            'status' => 'failed',
            'error' => $message,
        ])->save();

        $recipient->campaign?->refreshProgress();
    }
}
