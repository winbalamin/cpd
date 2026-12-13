<?php

namespace App\Http\Controllers;

use App\Models\Seminar;
use App\Services\NrcDatabase;
use App\Services\SerialAllocator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Public, no-login registration for outside attendees.
 *
 * One seminar at a time: /register/{slug}. The form mirrors the old CGA
 * registration page (title + name, NRC in four parts, phone, email,
 * PA/ACCA, transaction id).
 */
class RegistrationController extends Controller
{
    public function __construct(private readonly NrcDatabase $nrc)
    {
    }

    /** Landing page: every seminar currently open for registration. */
    public function index(): View
    {
        $seminars = Seminar::query()
            ->where('registration_open', true)
            ->whereNotNull('slug')
            ->orderBy('event_date')
            ->get()
            ->filter(fn (Seminar $s) => $s->acceptsRegistrations())
            ->values();

        // A single open seminar is the common case — skip the chooser.
        if ($seminars->count() === 1) {
            return view('register.index', ['seminars' => $seminars, 'single' => $seminars->first()]);
        }

        return view('register.index', ['seminars' => $seminars, 'single' => null]);
    }

    public function create(string $slug): View
    {
        $seminar = $this->find($slug);

        return view('register.form', [
            'seminar' => $seminar,
            'closed'  => $seminar->registrationBlockedReason(),
            'states'  => $this->nrc->all(),
            'labels'  => $this->nrc->stateLabels(),
            'types'   => $this->nrc->types(),
        ]);
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        $seminar = $this->find($slug);

        if ($reason = $seminar->registrationBlockedReason()) {
            return redirect()
                ->route('register.create', $seminar->slug)
                ->withErrors(['registration' => $reason]);
        }

        $data = $request->validate([
            'title'          => ['required', 'in:U,Daw'],
            'name'           => ['required', 'string', 'max:80'],
            'nrc_state'      => ['required', 'integer', 'between:1,14'],
            'nrc_township'   => ['required', 'string', 'max:30'],
            'nrc_type'       => ['required', 'string', 'max:3'],
            'nrc_number'     => ['required', 'digits_between:1,6'],
            'phone'          => ['required', 'string', 'max:30'],
            'email'          => ['nullable', 'email', 'max:190'],
            'pa'             => ['nullable', 'string', 'max:20'],
            'transaction_id' => ['nullable', 'string', 'max:60'],
        ]);

        // The township must belong to the chosen state — this is what the
        // dropdown enforces in the browser, so re-check it here.
        if (! $this->nrc->isValid((string) $data['nrc_state'], $data['nrc_township'])) {
            return back()
                ->withInput()
                ->withErrors(['nrc_township' => 'That township does not belong to the selected NRC state.']);
        }

        if (! array_key_exists($data['nrc_type'], $this->nrc->types())) {
            return back()->withInput()->withErrors(['nrc_type' => 'Unknown NRC type.']);
        }

        $nrc = $this->nrc->format(
            (string) $data['nrc_state'],
            $data['nrc_township'],
            $data['nrc_type'],
            $data['nrc_number'],
        );

        $name = mb_strtoupper(trim($data['title'] . ' ' . $data['name']));

        if ($seminar->attendees()->where('nrc', $nrc)->exists()) {
            return back()
                ->withInput()
                ->withErrors(['nrc_number' => 'This NRC is already registered for this seminar.']);
        }

        try {
            $attendee = DB::transaction(function () use ($seminar, $data, $nrc, $name) {
                return $seminar->attendees()->create([
                    'serial'         => app(SerialAllocator::class)->next($seminar),
                    'name'           => $name,
                    'nrc'            => $nrc,
                    'pa'             => ($data['pa'] ?? '') !== '' ? $data['pa'] : null,
                    'email'          => ($data['email'] ?? '') !== '' ? $data['email'] : null,
                    'phone'          => $data['phone'],
                    'transaction_id' => ($data['transaction_id'] ?? '') !== '' ? $data['transaction_id'] : null,
                    'source'         => 'public',
                    'status'         => 'pending',
                ]);
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Two people submitting the same NRC at the same moment.
            return back()
                ->withInput()
                ->withErrors(['nrc_number' => 'This NRC is already registered for this seminar.']);
        }

        return redirect()->route('register.done', [$seminar->slug, $attendee->serial]);
    }

    public function done(string $slug, string $serial): View
    {
        $seminar = $this->find($slug);

        $attendee = $seminar->attendees()->where('serial', $serial)->firstOrFail();

        return view('register.done', compact('seminar', 'attendee'));
    }

    private function find(string $slug): Seminar
    {
        return Seminar::with('entries')
            ->where('slug', $slug)
            ->firstOrFail();
    }
}
