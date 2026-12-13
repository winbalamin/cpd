<?php

namespace App\Jobs;

use App\Models\Attendee;
use App\Models\CertificateEvent;
use App\Services\CertificateRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class GenerateCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 90;

    public function __construct(public readonly int $attendeeId)
    {
    }

    public function handle(CertificateRenderer $renderer): void
    {
        $attendee = Attendee::with('seminar.entries', 'seminar.template')->find($this->attendeeId);

        if (! $attendee) {
            return;
        }

        $wasIssued = $attendee->status === 'issued';

        try {
            $path = $renderer->render($attendee);

            $attendee->update([
                'status'           => 'issued',
                'certificate_path' => $path,
                'issued_at'        => now(),
                'error'            => null,
            ]);

            CertificateEvent::create([
                'attendee_id' => $attendee->id,
                'action'      => $wasIssued ? 'reissued' : 'issued',
                'meta'        => ['path' => $path],
            ]);
        } catch (Throwable $e) {
            $attendee->update([
                'status' => 'failed',
                'error'  => $e->getMessage(),
            ]);

            CertificateEvent::create([
                'attendee_id' => $attendee->id,
                'action'      => 'failed',
                'meta'        => ['error' => $e->getMessage()],
            ]);

            throw $e;
        }
    }
}
