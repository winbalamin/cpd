<?php

namespace App\Http\Controllers;

use App\Models\Seminar;
use App\Models\Template;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SeminarController extends Controller
{
    public function index(): View
    {
        $seminars = Seminar::withCount([
            'attendees',
            'attendees as issued_count' => fn ($q) => $q->where('status', 'issued'),
        ])
            ->with('entries')
            ->orderByDesc('event_date')
            ->paginate(20);

        return view('seminars.index', compact('seminars'));
    }

    public function create(): View
    {
        return view('seminars.form', [
            'seminar'   => new Seminar(['status' => 'draft']),
            'templates' => Template::orderBy('name')->get(),
            'entries'   => [['title' => '', 'speaker' => '']],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['slug'] = ($data['slug'] ?? null) ?: Seminar::makeSlug($data['month_label'], $data['code']);

        $seminar = DB::transaction(function () use ($data, $request) {
            $seminar = Seminar::create($data);
            $this->syncEntries($seminar, $request->input('entries', []));

            return $seminar;
        });

        return redirect()
            ->route('seminars.show', $seminar)
            ->with('status', "Seminar {$seminar->code} created.");
    }

    public function show(Seminar $seminar): View
    {
        $seminar->load('entries', 'template');

        $attendees = $seminar->attendees()
            ->when(request('q'), function ($q, $term) {
                $q->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")
                        ->orWhere('serial', 'like', "%{$term}%")
                        ->orWhere('nrc', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");
                });
            })
            ->when(request('status'), fn ($q, $s) => $q->where('status', $s))
            ->when(request('source'), fn ($q, $s) => $q->where('source', $s))
            ->orderBy('serial')
            ->paginate(50)
            ->withQueryString();

        $counts = [
            'total'   => $seminar->attendees()->count(),
            'issued'  => $seminar->attendees()->where('status', 'issued')->count(),
            'pending' => $seminar->attendees()->where('status', 'pending')->count(),
            'failed'  => $seminar->attendees()->where('status', 'failed')->count(),
            'public'  => $seminar->attendees()->where('source', 'public')->count(),
        ];

        return view('seminars.show', compact('seminar', 'attendees', 'counts'));
    }

    public function edit(Seminar $seminar): View
    {
        return view('seminars.form', [
            'seminar'   => $seminar->load('entries'),
            'templates' => Template::orderBy('name')->get(),
            'entries'   => $seminar->entries->map(fn ($e) => ['title' => $e->title, 'speaker' => $e->speaker])->all() ?: [['title' => '', 'speaker' => '']],
        ]);
    }

    public function update(Request $request, Seminar $seminar): RedirectResponse
    {
        $data = $this->validated($request, $seminar);
        $data['slug'] = ($data['slug'] ?? null) ?: ($seminar->slug ?: Seminar::makeSlug($data['month_label'], $data['code']));

        DB::transaction(function () use ($seminar, $data, $request) {
            $seminar->update($data);
            $seminar->entries()->delete();
            $this->syncEntries($seminar, $request->input('entries', []));
        });

        return redirect()
            ->route('seminars.show', $seminar)
            ->with('status', 'Seminar updated. Re-issue certificates to apply the new text.');
    }

    /**
     * Open or close the public registration form for this seminar.
     */
    public function registration(Request $request, Seminar $seminar): RedirectResponse
    {
        $open = $request->boolean('open');

        if ($open) {
            $seminar->openRegistration(
                capacity: $seminar->capacity,
                opensAt: $seminar->registration_opens_at?->format('Y-m-d H:i'),
                closesAt: $seminar->registration_closes_at?->format('Y-m-d H:i'),
            );
        } else {
            $seminar->closeRegistration();
        }

        return back()->with('status', $open
            ? 'Registration is open — share ' . $seminar->registrationUrl()
            : 'Registration closed.');
    }

    public function destroy(Seminar $seminar): RedirectResponse
    {
        $seminar->delete();

        return redirect()->route('seminars.index')->with('status', 'Seminar deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Seminar $seminar = null): array
    {
        return $request->validate([
            'template_id'     => ['required', 'exists:templates,id'],
            'code'            => ['required', 'digits:6', 'unique:seminars,code' . ($seminar ? ",{$seminar->id}" : '')],
            'slug'            => ['nullable', 'alpha_dash', 'max:60', 'unique:seminars,slug' . ($seminar ? ",{$seminar->id}" : '')],
            'month_label'     => ['required', 'string', 'max:20'],
            'event_date'      => ['required', 'date'],
            'time_text'       => ['required', 'string', 'max:80'],
            'cpd_hours_text'  => ['required', 'string', 'max:30'],
            'status'          => ['required', 'in:draft,active,closed'],
            'notes'           => ['nullable', 'string'],
            'capacity'        => ['nullable', 'integer', 'min:1', 'max:5000'],
            'registration_opens_at'  => ['nullable', 'date'],
            'registration_closes_at' => ['nullable', 'date', 'after_or_equal:registration_opens_at'],
            'entries'         => ['required', 'array', 'min:1'],
            'entries.*.title' => ['required', 'string'],
            'entries.*.speaker' => ['required', 'string'],
        ]);
    }

    /**
     * @param  array<int, array{title: string, speaker: string}>  $entries
     */
    private function syncEntries(Seminar $seminar, array $entries): void
    {
        $position = 0;
        foreach ($entries as $entry) {
            if (trim($entry['title'] ?? '') === '' && trim($entry['speaker'] ?? '') === '') {
                continue;
            }

            $seminar->entries()->create([
                'position' => $position++,
                'title'    => $entry['title'],
                'speaker'  => $entry['speaker'],
            ]);
        }
    }
}
