<?php

namespace App\Console\Commands;

use App\Models\Attendee;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Deletes cached certificate PDFs older than N months.
 *
 * The row stays `issued`, so the public lookup page still lists the
 * certificate and CertificateController::send() re-renders it on demand.
 *
 *   php artisan cpd:prune-pdfs --months=6 --dry-run
 *   php artisan cpd:prune-pdfs --months=6
 */
class PruneCertificatePdfs extends Command
{
    protected $signature = 'cpd:prune-pdfs
        {--months=6 : Keep PDFs issued within this many months}
        {--dry-run : List what would be deleted without deleting}';

    protected $description = 'Delete cached certificate PDFs older than N months (they re-render on demand)';

    public function handle(): int
    {
        $months = max(1, (int) $this->option('months'));
        $dry    = (bool) $this->option('dry-run');
        $cutoff = now()->subMonths($months);

        $rows = Attendee::query()
            ->where('status', 'issued')
            ->whereNotNull('certificate_path')
            ->where('issued_at', '<', $cutoff)
            ->get();

        if ($rows->isEmpty()) {
            $this->info("Nothing older than {$months} month(s).");

            return self::SUCCESS;
        }

        $freed = 0;
        $gone  = 0;

        foreach ($rows as $attendee) {
            $path = $attendee->certificate_path;

            if (File::exists($path)) {
                $size = @filesize($path) ?: 0;

                if ($dry) {
                    $this->line("would delete {$path} (" . round($size / 1024) . ' KB)');
                } else {
                    File::delete($path);
                }

                $freed += $size;
                $gone++;
            }

            if (! $dry) {
                // Keep the row issued; send() will rebuild the file on demand.
                $attendee->update(['certificate_path' => null]);
            }
        }

        $verb = $dry ? 'Would delete' : 'Deleted';
        $this->info(sprintf(
            '%s %d file(s), %s MB freed. Rows stay issued and re-render on download.',
            $verb,
            $gone,
            number_format($freed / 1048576, 1)
        ));

        return self::SUCCESS;
    }
}
