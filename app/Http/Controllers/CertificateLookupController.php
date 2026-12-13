<?php

namespace App\Http\Controllers;

use App\Models\Attendee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Public "find my certificate" page.
 *
 * An attendee can search by name, NRC, email or PA number and download the PDF
 * that was already issued to them. Nothing is generated here — the file has to
 * exist on disk, otherwise the row is listed as "not ready yet".
 */
class CertificateLookupController extends Controller
{
    /** A single letter or digit matches almost everything — refuse it. */
    private const MIN_QUERY = 2;

    public function index(): View
    {
        return view('certificates.index', [
            'attendees' => null,
            'query'     => '',
            'searched'  => false,
            'tooShort'  => false,
        ]);
    }

    public function search(Request $request): View
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'max:120'],
        ], [], ['q' => 'name, NRC, email or PA number']);

        $query = trim($data['q']);

        if (mb_strlen(preg_replace('/\s+/', '', $query)) < self::MIN_QUERY) {
            return view('certificates.index', [
                'attendees' => null,
                'query'     => $query,
                'searched'  => true,
                'tooShort'  => true,
            ]);
        }

        $attendees = $this->matches($query)
            ->with('seminar')
            ->orderByDesc('issued_at')
            ->orderBy('serial')
            ->limit(50)
            ->get();

        return view('certificates.index', [
            'attendees' => $attendees,
            'query'     => $query,
            'searched'  => true,
            'tooShort'  => false,
        ]);
    }

    /**
     * Match on every identifier an attendee actually knows about themselves.
     *
     * NRCs are stored as `12/MaYaKa(N)123456` but people type `12 mayaka n 123456`
     * or `12/MaYaKa(N)123456` — so the NRC comparison strips all separators and
     * lowercases both sides.
     */
    private function matches(string $term): Builder
    {
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
        $nrc  = '%' . strtolower(preg_replace('/[^A-Za-z0-9]/', '', $term)) . '%';

        // PA is printed without its prefix, but people quote PAPP-1307 / P-1345.
        $digits = preg_replace('/\D/', '', $term);
        $pa = $digits !== '' ? '%' . $digits . '%' : null;

        return Attendee::query()
            ->where('status', 'issued')
            ->where(function (Builder $q) use ($like, $nrc, $pa) {
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('serial', 'like', $like)
                    ->orWhereRaw(
                        "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(nrc,'/',''),'(',''),')',''),' ','')) LIKE ?",
                        [$nrc]
                    );

                if ($pa !== null) {
                    $q->orWhere('pa', 'like', $pa);
                }
            });
    }

    /**
     * Download one certificate. The URL carries a signature so a guessed id
     * cannot be used to pull somebody else's PDF.
     */
    public function download(Attendee $attendee)
    {
        abort_unless($attendee->status === 'issued', 404);

        return app(CertificateController::class)->send($attendee);
    }
}
