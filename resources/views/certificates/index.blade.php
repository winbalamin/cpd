@extends('layouts.public')

@section('title', 'Find my certificate')

@section('content')
<div class="mx-auto max-w-3xl">
    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-6 py-4 text-center">
            <h1 class="text-lg font-semibold text-blue-700">CPD Certificate Download</h1>
            <p class="mt-1 text-xs text-slate-500">
                Search with your name, NRC, email or PA number to download your certificate.
            </p>
        </div>

        <form method="POST" action="{{ route('certificates.search') }}" class="px-6 py-5">
            @csrf
            <div class="flex flex-col gap-2 sm:flex-row">
                <input name="q" value="{{ $query ?? '' }}" required autofocus
                       placeholder="e.g. Daw Me Me Than · 10/KaHtaNa(N)028903 · PAPP-398"
                       class="w-full rounded border border-slate-300 px-3 py-2 text-sm
                              focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                <button class="shrink-0 rounded bg-blue-600 px-6 py-2 text-sm font-medium text-white hover:bg-blue-700">
                    Search
                </button>
            </div>
            @error('q')
                <p class="mt-2 text-xs text-rose-600">{{ $message }}</p>
            @enderror
        </form>
    </div>

    @if ($searched)
        @if ($tooShort)
            <div class="mt-4 rounded border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-800">
                Please type at least two characters.
            </div>
        @elseif ($attendees->isEmpty())
            <div class="mt-4 rounded border border-slate-200 bg-white px-5 py-6 text-sm text-slate-600">
                <p class="font-medium text-slate-800">No certificate found for “{{ $query }}”.</p>
                <p class="mt-2 text-xs text-slate-500">
                    Check the spelling, or try the NRC exactly as printed on your certificate
                    (for example <span class="font-mono">12/MaYaKa(N)123456</span>) or your PA number.
                    Certificates only appear here once they have been issued.
                </p>
            </div>
        @else
            <div class="mt-4 flex items-baseline justify-between px-1">
                <p class="text-sm text-slate-600">
                    {{ $attendees->count() }} {{ Str::plural('certificate', $attendees->count()) }} found
                </p>
                <a href="{{ route('certificates.index') }}" class="text-xs text-blue-600 hover:underline">New search</a>
            </div>

            {{-- Desktop table --}}
            <div class="hidden overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm sm:block">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Name</th>
                            <th class="px-5 py-3">Seminar</th>
                            <th class="px-5 py-3">Serial</th>
                            <th class="px-5 py-3 text-right">Certificate</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($attendees as $attendee)
                            <tr class="hover:bg-slate-50">
                                <td class="px-5 py-3">
                                    <div class="font-medium text-slate-900">{{ $attendee->name }}</div>
                                    <div class="text-xs text-slate-500">
                                        {{ $attendee->nrc }}@if ($attendee->pa) · PA {{ $attendee->pa }}@endif
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="text-slate-800">{{ $attendee->seminar->certificateDate() }}</div>
                                    <div class="text-xs text-slate-500">{{ $attendee->seminar->month_label }}</div>
                                </td>
                                <td class="px-5 py-3 font-mono text-xs text-slate-700">{{ $attendee->serial }}</td>
                                <td class="px-5 py-3 text-right">
                                    @if ($attendee->certificate_path && file_exists($attendee->certificate_path))
                                        <a href="{{ URL::temporarySignedRoute(
                                                'certificates.public-download',
                                                now()->addMinutes(30),
                                                ['attendee' => $attendee->id]
                                            ) }}"
                                           class="inline-flex items-center gap-1 rounded bg-blue-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-blue-700">
                                            Download PDF
                                        </a>
                                    @else
                                        <span class="text-xs text-slate-400">Not ready yet</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile cards --}}
            <div class="space-y-3 sm:hidden">
                @foreach ($attendees as $attendee)
                    <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                        <div class="font-medium text-slate-900">{{ $attendee->name }}</div>
                        <div class="mt-0.5 text-xs text-slate-500">
                            {{ $attendee->nrc }}@if ($attendee->pa) · PA {{ $attendee->pa }}@endif
                        </div>
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                            <div>
                                <div class="text-slate-800">{{ $attendee->seminar->certificateDate() }}</div>
                                <div class="text-xs text-slate-500">{{ $attendee->seminar->month_label }}</div>
                            </div>
                            <div class="font-mono text-xs text-slate-700">{{ $attendee->serial }}</div>
                        </div>
                        <div class="mt-3">
                            @if ($attendee->certificate_path && file_exists($attendee->certificate_path))
                                <a href="{{ URL::temporarySignedRoute(
                                        'certificates.public-download',
                                        now()->addMinutes(30),
                                        ['attendee' => $attendee->id]
                                    ) }}"
                                   class="block w-full rounded bg-blue-600 px-4 py-2.5 text-center text-sm font-medium text-white hover:bg-blue-700">
                                    Download PDF
                                </a>
                            @else
                                <span class="text-xs text-slate-400">Not ready yet</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <p class="mt-3 px-1 text-xs text-slate-400">
                Download links expire after 30 minutes — search again if one stops working.
                Showing at most 50 results.
            </p>
        @endif
    @endif
</div>
@endsection
