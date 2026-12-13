<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateCertificate;
use App\Models\Attendee;
use App\Models\Seminar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class CertificateController extends Controller
{
    /**
     * Queues (or runs inline) a render for every attendee that needs one.
     */
    public function generate(Seminar $seminar): RedirectResponse
    {
        $force = request()->boolean('force');

        $query = $seminar->attendees();

        if (! $force) {
            $query->whereIn('status', ['pending', 'failed']);
        }

        $ids = $query->pluck('id');

        // With the sync queue driver this request does the whole batch, which
        // can run past PHP's web time limit on a big month.
        @set_time_limit(0);

        foreach ($ids as $id) {
            GenerateCertificate::dispatch($id);
        }

        return back()->with('status', $ids->count() . ' certificate(s) queued.');
    }

    public function regenerate(Attendee $attendee): RedirectResponse
    {
        GenerateCertificate::dispatch($attendee->id);

        return back()->with('status', "Re-issue queued for {$attendee->serial}.");
    }

    public function download(Attendee $attendee): BinaryFileResponse
    {
        return $this->send($attendee);
    }

    /**
     * Shared by the admin download and the public lookup page.
     *
     * The file is normally on disk already (batch issued), but if it is
     * missing — deleted to save space, or the row was issued by hand —
     * render it on demand and cache it back to disk so the next request
     * is instant.
     */
    public function send(Attendee $attendee): BinaryFileResponse
    {
        $path = $attendee->certificate_path;

        if (! $path || ! File::exists($path)) {
            $path = $this->renderOnDemand($attendee);
        }

        return response()->download($path, $attendee->fileName());
    }

    /**
     * Rebuild a missing PDF and persist the new path.
     */
    private function renderOnDemand(Attendee $attendee): string
    {
        @set_time_limit(120);

        try {
            $path = app(\App\Services\CertificateRenderer::class)->render($attendee);
        } catch (\Throwable $e) {
            report($e);

            abort(503, 'This certificate could not be prepared right now. Please try again in a moment.');
        }

        $attendee->update([
            'status'           => 'issued',
            'certificate_path' => $path,
            'issued_at'        => $attendee->issued_at ?? now(),
            'error'            => null,
        ]);

        return $path;
    }

    public function zip(Seminar $seminar): BinaryFileResponse
    {
        $attendees = $seminar->attendees()
            ->where('status', 'issued')
            ->whereNotNull('certificate_path')
            ->orderBy('serial')
            ->get();

        abort_if($attendees->isEmpty(), 404, 'Nothing issued yet.');

        $zipPath = storage_path("app/certificates/{$seminar->code}.zip");
        File::ensureDirectoryExists(dirname($zipPath));
        @unlink($zipPath);

        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($attendees as $attendee) {
            if (File::exists($attendee->certificate_path)) {
                $zip->addFile($attendee->certificate_path, $attendee->fileName());
            }
        }

        $zip->close();

        return response()->download($zipPath, "cpd_{$seminar->code}.zip")->deleteFileAfterSend(true);
    }

    /**
     * The legacy `user_management` INSERT statements used by the distribution site.
     */
    public function exportSql(Seminar $seminar): Response
    {
        $lines = $seminar->attendees()
            ->orderBy('serial')
            ->get()
            ->map(fn (Attendee $a) => $a->sqlStatement())
            ->implode("\n");

        return response($lines . "\n", 200, [
            'Content-Type'        => 'text/plain; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"cpd_{$seminar->code}.sql\"",
        ]);
    }

    public function exportCsv(Seminar $seminar): Response
    {
        $rows = ["Serial,Name,NRC,PA,Email,Month,Certificate"];

        foreach ($seminar->attendees()->orderBy('serial')->get() as $a) {
            $rows[] = implode(',', array_map(
                fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"',
                [$a->serial, $a->name, $a->nrc, $a->pa, $a->email, $seminar->month_label, $a->publicUrl()]
            ));
        }

        return response(implode("\n", $rows) . "\n", 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"cpd_{$seminar->code}.csv\"",
        ]);
    }

    /** JSON status poll for the seminar page. */
    public function status(Seminar $seminar): JsonResponse
    {
        return response()->json([
            'total'   => $seminar->attendees()->count(),
            'issued'  => $seminar->attendees()->where('status', 'issued')->count(),
            'pending' => $seminar->attendees()->where('status', 'pending')->count(),
            'failed'  => $seminar->attendees()->where('status', 'failed')->count(),
        ]);
    }
}
