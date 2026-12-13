@extends('layouts.app')

@section('title', 'Seminars')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Seminars</h1>
        <p class="mt-1 text-sm text-slate-500">Each seminar owns one serial series and one certificate layout.</p>
    </div>
    <a href="{{ route('seminars.create') }}"
       class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
        New seminar
    </a>
</div>

<div class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
        <tr>
            <th class="px-4 py-3">Code</th>
            <th class="px-4 py-3">Date</th>
            <th class="px-4 py-3">Seminar</th>
            <th class="px-4 py-3">Status</th>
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
                    <div class="text-xs text-slate-500">
                        {{ $seminar->entries->count() }} seminar{{ $seminar->entries->count() === 1 ? '' : 's' }}
                    </div>
                </td>
                <td class="px-4 py-3">
                    <span class="rounded-full px-2 py-0.5 text-xs
                        @class([
                            'bg-slate-100 text-slate-700' => $seminar->status === 'draft',
                            'bg-emerald-50 text-emerald-700' => $seminar->status === 'active',
                            'bg-amber-50 text-amber-700' => $seminar->status === 'closed',
                        ])">{{ $seminar->status }}</span>
                </td>
                <td class="px-4 py-3 text-right">{{ $seminar->attendees_count }}</td>
                <td class="px-4 py-3 text-right">{{ $seminar->issued_count }}</td>
                <td class="px-4 py-3 text-right">
                    <a href="{{ route('seminars.show', $seminar) }}" class="text-slate-600 hover:text-slate-900">Open →</a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7" class="px-4 py-10 text-center text-slate-500">No seminars yet.</td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $seminars->links() }}</div>
@endsection
