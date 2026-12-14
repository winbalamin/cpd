@extends('layouts.app')

@section('title', 'Email campaigns')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Email campaigns</h1>
        <p class="mt-1 text-sm text-slate-500">Send CPD notices and certificate links through AWS SES.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('ses.index') }}"
           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
            SES settings
        </a>
        <a href="{{ route('emails.create') }}"
           class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
            New campaign
        </a>
    </div>
</div>

@unless ($configured)
    <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        AWS SES is not configured yet. Add <span class="font-mono">AWS_ACCESS_KEY_ID</span> and
        <span class="font-mono">AWS_SECRET_ACCESS_KEY</span>, then verify a sender identity on the
        <a href="{{ route('ses.index') }}" class="font-medium underline">SES settings</a> page before sending.
    </div>
@endunless

<div class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr>
                <th class="px-4 py-3">Subject</th>
                <th class="px-4 py-3">Audience</th>
                <th class="px-4 py-3">Progress</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Created</th>
                <th class="px-4 py-3"></th>
            </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            @forelse ($campaigns as $campaign)
                @php
                    $labels = [
                        'issued' => 'Issued certificates',
                        'with_email' => 'All attendees with email',
                        'public' => 'Online registrations',
                        'contacts' => 'Saved contact list',
                        'manual' => 'Pasted addresses',
                    ];
                    $done = $campaign->sent_count + $campaign->failed_count;
                    $pct = $campaign->total_recipients > 0
                        ? max(0, min(100, round($done / $campaign->total_recipients * 100)))
                        : 0;
                @endphp
                <tr class="hover:bg-slate-50">
                    <td class="max-w-xs px-4 py-3">
                        <a href="{{ route('emails.show', $campaign) }}" class="font-medium text-slate-900 hover:underline">
                            {{ $campaign->subject }}
                        </a>
                        <div class="text-xs text-slate-500">
                            {{ $campaign->is_html ? 'HTML' : 'Plain text' }}
                            @if ($campaign->attach_certificate) &middot; PDF attached @endif
                        </div>
                    </td>
                    <td class="px-4 py-3 text-slate-700">
                        {{ $labels[$campaign->scope] ?? $campaign->scope }}
                        <div class="text-xs text-slate-500">
                            @if ($campaign->scope === 'contacts')
                                {{ $campaign->contactList?->name ?? 'Deleted list' }}
                            @else
                                {{ $campaign->seminar ? $campaign->seminar->code . ' · ' . $campaign->seminar->month_label : 'All seminars' }}
                            @endif
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <div class="h-1.5 w-24 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-1.5 rounded-full {{ $campaign->failed_count > 0 ? 'bg-amber-400' : 'bg-emerald-500' }}"
                                     style="width: {{ $pct }}%"></div>
                            </div>
                            <span class="text-xs text-slate-500">{{ $done }}/{{ $campaign->total_recipients }}</span>
                        </div>
                        @if ($campaign->failed_count > 0)
                            <div class="mt-1 text-xs text-rose-600">{{ $campaign->failed_count }} failed</div>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <span class="rounded-full px-2 py-0.5 text-xs
                            @class([
                                'bg-slate-100 text-slate-700' => $campaign->status === 'draft',
                                'bg-blue-50 text-blue-700' => $campaign->status === 'sending',
                                'bg-emerald-50 text-emerald-700' => $campaign->status === 'sent',
                                'bg-amber-50 text-amber-700' => $campaign->status === 'partial',
                                'bg-rose-50 text-rose-700' => $campaign->status === 'failed',
                            ])">{{ $campaign->status }}</span>
                    </td>
                    <td class="px-4 py-3 text-slate-600">
                        {{ $campaign->created_at->format('d M Y') }}
                        <div class="text-xs text-slate-400">{{ $campaign->created_at->format('g:i A') }}</div>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <a href="{{ route('emails.show', $campaign) }}" class="text-slate-600 hover:text-slate-900">Open →</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-12 text-center text-slate-500">
                        No email campaigns yet.
                        <a href="{{ route('emails.create') }}" class="font-medium text-slate-900 underline">Create the first one.</a>
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($campaigns->hasPages())
        <div class="border-t border-slate-200 px-4 py-3">{{ $campaigns->links() }}</div>
    @endif
</div>
@endsection
