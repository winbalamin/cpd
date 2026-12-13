@extends('layouts.app')

@section('title', 'Verify a certificate')

@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="text-2xl font-semibold text-slate-900">Verify a certificate</h1>
    <p class="mt-1 text-sm text-slate-500">
        Enter the serial printed at the top-left of the certificate.
    </p>

    <form method="POST" action="{{ route('verify.show') }}" class="mt-6 flex gap-3">
        @csrf
        <input name="serial" value="{{ $serial ?? '' }}" placeholder="202612001" required
               class="w-56 rounded-lg border border-slate-300 px-4 py-2 font-mono text-sm">
        <button class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800">
            Check
        </button>
    </form>

    @if ($searched)
        @if ($attendee)
            <div class="mt-8 rounded-xl border border-emerald-200 bg-white p-6">
                <div class="flex items-center gap-2 text-emerald-700">
                    <span class="text-lg">✓</span>
                    <span class="text-sm font-semibold">Valid certificate</span>
                </div>

                <dl class="mt-4 space-y-3 text-sm">
                    <div class="grid grid-cols-3 gap-2">
                        <dt class="text-slate-500">Serial</dt>
                        <dd class="col-span-2 font-mono text-slate-900">{{ $attendee->serial }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <dt class="text-slate-500">Name</dt>
                        <dd class="col-span-2 font-medium text-slate-900">{{ $attendee->name }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <dt class="text-slate-500">PA / NRC</dt>
                        <dd class="col-span-2 text-slate-800">{{ $attendee->pa ?: '—' }} · {{ $attendee->nrc }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-2 border-t border-slate-100 pt-3">
                        <dt class="text-slate-500">Seminar</dt>
                        <dd class="col-span-2 text-slate-800">
                            @foreach ($attendee->seminar->entries as $entry)
                                <div class="font-medium">{{ $entry->title }}</div>
                                <div class="text-xs text-slate-500">{{ $entry->speaker }}</div>
                            @endforeach
                        </dd>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <dt class="text-slate-500">Date</dt>
                        <dd class="col-span-2 text-slate-800">{{ $attendee->seminar->certificateDate() }}</dd>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <dt class="text-slate-500">CPD hours</dt>
                        <dd class="col-span-2 text-slate-800">{{ $attendee->seminar->cpd_hours_text }}</dd>
                    </div>
                </dl>
            </div>
        @else
            <div class="mt-8 rounded-xl border border-rose-200 bg-rose-50 p-6 text-sm text-rose-800">
                No issued certificate found for <span class="font-mono">{{ $serial }}</span>.
            </div>
        @endif
    @endif
</div>
@endsection
