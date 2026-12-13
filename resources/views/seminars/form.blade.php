@extends('layouts.app')

@section('title', $seminar->exists ? 'Edit seminar' : 'New seminar')

@section('content')
@php($editing = $seminar->exists)

<h1 class="text-2xl font-semibold text-slate-900">{{ $editing ? 'Edit seminar' : 'New seminar' }}</h1>
<p class="mt-1 text-sm text-slate-500">
    The template decides where text lands; the entries below become the Title / Speaker rows.
</p>

<form method="POST"
      action="{{ $editing ? route('seminars.update', $seminar) : route('seminars.store') }}"
      class="mt-6 space-y-6">
    @csrf
    @if ($editing)
        @method('PUT')
    @endif

    <div class="rounded-xl border border-slate-200 bg-white p-6">
        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label class="block text-sm font-medium text-slate-700">Serial code</label>
                <input name="code" value="{{ old('code', $seminar->code) }}" maxlength="6" required
                       placeholder="202612"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm">
                <p class="mt-1 text-xs text-slate-500">YYYYMM — the first six digits of every serial.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Month label</label>
                <input name="month_label" value="{{ old('month_label', $seminar->month_label) }}" required
                       placeholder="2026-DEC"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Event date</label>
                <input type="date" name="event_date" required
                       value="{{ old('event_date', $seminar->event_date?->format('Y-m-d')) }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Template</label>
                <select name="template_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach ($templates as $template)
                        <option value="{{ $template->id }}"
                            @selected(old('template_id', $seminar->template_id) == $template->id)>
                            {{ $template->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Time</label>
                <input name="time_text" value="{{ old('time_text', $seminar->time_text) }}" required
                       placeholder="From 8:30 AM to 12:30 PM"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">CPD hours</label>
                <input name="cpd_hours_text" value="{{ old('cpd_hours_text', $seminar->cpd_hours_text) }}" required
                       placeholder="4 Hours"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Status</label>
                <select name="status" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @foreach (['draft', 'active', 'closed'] as $status)
                        <option value="{{ $status }}" @selected(old('status', $seminar->status) === $status)>
                            {{ ucfirst($status) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Notes</label>
                <input name="notes" value="{{ old('notes', $seminar->notes) }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-6">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-900">Seminar entries</h2>
            <button type="button" onclick="addEntry()"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50">
                + Add another
            </button>
        </div>
        <p class="mt-1 text-xs text-slate-500">
            One pair per seminar in the month. A double-seminar month simply has two entries.
        </p>

        <div id="entries" class="mt-4 space-y-3">
            @foreach ($entries as $i => $entry)
                <div class="entry grid gap-3 rounded-lg bg-slate-50 p-3 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-600">Title</label>
                        <input name="entries[{{ $i }}][title]" value="{{ $entry['title'] }}"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600">Speaker</label>
                        <input name="entries[{{ $i }}][speaker]" value="{{ $entry['speaker'] }}"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white p-6">
        <h2 class="text-sm font-semibold text-slate-900">Public registration</h2>
        <p class="mt-1 text-xs text-slate-500">
            Outside attendees use <span class="font-mono">/register/&lt;slug&gt;</span>. Opening and
            closing the form itself is a one-click switch on the seminar page.
        </p>

        <div class="mt-4 grid gap-4 md:grid-cols-4">
            <div>
                <label class="block text-sm font-medium text-slate-700">Link slug</label>
                <input name="slug" value="{{ old('slug', $seminar->slug) }}" placeholder="2026-dec"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm">
                <p class="mt-1 text-xs text-slate-500">Leave blank to derive it from the month.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Capacity</label>
                <input type="number" min="1" name="capacity" value="{{ old('capacity', $seminar->capacity) }}"
                       placeholder="no limit"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Opens at</label>
                <input type="datetime-local" name="registration_opens_at"
                       value="{{ old('registration_opens_at', $seminar->registration_opens_at?->format('Y-m-d\TH:i')) }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Closes at</label>
                <input type="datetime-local" name="registration_closes_at"
                       value="{{ old('registration_closes_at', $seminar->registration_closes_at?->format('Y-m-d\TH:i')) }}"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>
    </div>

    <div class="flex items-center gap-3">
        <button class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800">
            {{ $editing ? 'Save changes' : 'Create seminar' }}
        </button>
        <a href="{{ route('seminars.index') }}" class="text-sm text-slate-600 hover:text-slate-900">Cancel</a>
    </div>
</form>

{{-- Kept outside the main form: nested forms are invalid HTML and the browser
     would silently drop this one. --}}
@if ($editing)
    <form method="POST" action="{{ route('seminars.destroy', $seminar) }}" class="mt-6"
          onsubmit="return confirm('Delete this seminar and all its attendees?')">
        @csrf
        @method('DELETE')
        <button class="text-sm text-rose-600 hover:text-rose-800">Delete seminar</button>
    </form>
@endif

<script>
    let index = {{ count($entries) }};
    function addEntry() {
        const wrap = document.getElementById('entries');
        const div = document.createElement('div');
        div.className = 'entry grid gap-3 rounded-lg bg-slate-50 p-3 md:grid-cols-2';
        div.innerHTML = `
            <div>
                <label class="block text-xs font-medium text-slate-600">Title</label>
                <input name="entries[${index}][title]" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600">Speaker</label>
                <input name="entries[${index}][speaker]" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>`;
        wrap.appendChild(div);
        index++;
    }
</script>
@endsection
