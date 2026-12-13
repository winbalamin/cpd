<?php

namespace App\Console\Commands;

use App\Jobs\GenerateCertificate;
use App\Models\Seminar;
use Illuminate\Console\Command;

/**
 * Renders certificates synchronously — handy for cron / bulk backfills when no
 * queue worker is running.
 */
class IssueCertificates extends Command
{
    protected $signature = 'cpd:issue
        {code : Seminar code, e.g. 202612}
        {--force : Re-render even certificates already issued}
        {--limit=0 : Only process the first N}';

    protected $description = 'Generate certificates for a seminar';

    public function handle(): int
    {
        $seminar = Seminar::where('code', $this->argument('code'))->first();
        if (! $seminar) {
            $this->error('Seminar not found.');

            return self::FAILURE;
        }

        $query = $seminar->attendees();
        if (! $this->option('force')) {
            $query->whereIn('status', ['pending', 'failed']);
        }

        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $query->limit($limit);
        }

        $ids = $query->orderBy('serial')->pluck('id');
        $this->info("Rendering {$ids->count()} certificate(s) for {$seminar->code}…");

        $bar = $this->output->createProgressBar($ids->count());
        $failed = 0;

        foreach ($ids as $id) {
            try {
                GenerateCertificate::dispatchSync($id);
            } catch (\Throwable $e) {
                $failed++;
                $this->newLine();
                $this->error("Attendee #{$id}: {$e->getMessage()}");
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("Done. Issued: {$seminar->issuedCount()} / {$seminar->attendees()->count()}, failed: {$failed}");

        return self::SUCCESS;
    }
}
