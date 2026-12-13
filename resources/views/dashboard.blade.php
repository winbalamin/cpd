@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Dashboard</h1>
        <p class="mt-1 text-sm text-slate-500">Certificate register across every seminar.</p>
    </div>
    <a href="{{ route('seminars.create') }}"
       class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
        New seminar
    </a>
</div>

<div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
    @foreach ([
        ['Seminars', $stats['seminars'], 'slate'],
        ['Attendees', $stats['attendees'], 'slate'],
        ['Issued', $stats['issued'], 'emerald'],
        ['Pending', $stats['pending'], 'amber'],
        ['Failed', $stats['failed'], 'rose'],
    ] as [$label, $value, $tone])
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <div class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</div>
            <div class="mt-1 text-2xl font-semibold text-{{ $tone }}-600">{{ number_format($value) }}</div>
        </div>
    @endforeach
</div>

@php
    $pct = ($storage['free'] !== null && $storage['total'])
        ? max(0, min(100, round($storage['free'] / $storage['total'] * 100)))
        : null;

    $fmt = function (int $bytes): string {
        return $bytes >= 1073741824
            ? number_format($bytes / 1073741824, 1) . ' GB'
            : number_format($bytes / 1048576, 0) . ' MB';
    };
@endphp

<div class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div class="text-xs uppercase tracking-wide text-slate-500">Certificate storage</div>
        <div class="text-xs text-slate-500">
            {{ number_format($storage['files']) }} PDFs &middot; {{ $fmt($storage['bytes']) }}
            @if ($storage['free'] !== null)
                &middot; {{ $fmt($storage['free']) }} free of {{ $fmt($storage['total']) }}
            @endif
        </div>
    </div>

    @if ($pct !== null)
        <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100">
            <div class="h-2 rounded-full {{ $pct < 15 ? 'bg-rose-500' : ($pct < 30 ? 'bg-amber-400' : 'bg-emerald-500') }}"
                 style="width: {{ 100 - $pct }}%"></div>
        </div>
        <p class="mt-2 text-xs text-slate-400">
            {{ $pct }}% of the disk is free. PDFs are re-rendered automatically if pruned.
        </p>
    @endif
</div>

<div class="mt-8 overflow-hidden rounded-xl border border-slate-200 bg-white">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
        <tr>
            <th class="px-4 py-3">Code</th>
            <th class="px-4 py-3">Date</th>
            <th class="px-4 py-3">Seminar</th>
            <th class="px-4 py-3 text-right">Attendees</th>
            <th class="px-4 py-3 text-right">Issued</th>
            <th class="px-4 py-3"></th>
        </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($seminars as $seminar)
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ $seminar->code }}</td>
                <td class="px-4 py-3 text-slate-700">{{ $seminar->event_date->format('d M Y') }}</td>
                <td class="px-4 py-3">
                    <div class="font-medium text-slate-900">{{ $seminar->entries->first()?->title }}</div>
                    <div class="text-xs text-slate-500">{{ $seminar->entries->first()?->speaker }}</div>
                </td>
                <td class="px-4 py-3 text-right">{{ $seminar->attendees_count }}</td>
                <td class="px-4 py-3 text-right">
                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">
                        {{ $seminar->issued_count }}
                    </span>
                </td>
                <td class="px-4 py-3 text-right">
                    <a href="{{ route('seminars.show', $seminar) }}" class="text-slate-600 hover:text-slate-900">Open →</a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                    No seminars yet — create one to start issuing certificates.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
