<?php

namespace App\Services;

use App\Models\Attendee;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Hands one certificate job to the Rust binary and returns the PDF path.
 */
class CertificateRenderer
{
    public function __construct(private readonly CertificateLayout $layout)
    {
    }

    /**
     * Renders the attendee's certificate and returns its absolute path.
     */
    public function render(Attendee $attendee): string
    {
        $attendee->loadMissing(['seminar.template', 'seminar.entries']);

        $seminar  = $attendee->seminar;
        $template = $seminar->template;

        $station = $template->stationAbsolutePath();
        if (! File::exists($station)) {
            throw new RuntimeException("Station PDF not found: {$station}");
        }

        $dir = config('cpd.disk_path') . DIRECTORY_SEPARATOR . $seminar->code;
        File::ensureDirectoryExists($dir);

        $output = $dir . DIRECTORY_SEPARATOR . $attendee->fileName();

        $job = [
            'station' => $station,
            'output'  => $output,
            'page'    => (int) $template->page,
            'fonts'   => config('cpd.fonts'),
            'fields'  => $this->layout->fields($seminar, $attendee),
        ];

        $jobFile = tempnam(sys_get_temp_dir(), 'cpdjob_') . '.json';
        File::put($jobFile, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        try {
            $process = new Process([config('cpd.renderer'), $jobFile]);
            $process->setTimeout(60);
            $process->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException(
                    'Renderer failed: ' . trim($process->getErrorOutput() ?: $process->getOutput())
                );
            }

            if (! File::exists($output)) {
                throw new RuntimeException('Renderer reported success but wrote no file.');
            }
        } finally {
            File::delete($jobFile);
        }

        $this->mirror($output, $attendee->fileName());

        return $output;
    }

    /**
     * Copies the PDF into the optional distribution folder.
     */
    private function mirror(string $output, string $name): void
    {
        $target = config('cpd.mirror_path');

        if (! $target) {
            return;
        }

        File::ensureDirectoryExists($target);
        File::copy($output, rtrim($target, '/\\') . DIRECTORY_SEPARATOR . $name);
    }
}
