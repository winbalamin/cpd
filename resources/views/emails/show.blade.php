@extends('layouts.app')

@section('title', $campaign->subject)

@section('content')
@php
    $labels = [
        'issued' => 'Issued certificates only',
        'with_email' => 'All attendees with an email',
        'public' => 'People who registered online',
        'contacts' => 'Saved contact list',
        'manual' => 'Pasted email addresses',
    ];

    $pending = (int) ($counts['pending'] ?? 0);
    $sent = (int) $campaign->sent_count;
    $failed = (int) $campaign->failed_count;
    $total = (int) $campaign->total_recipients;
    $done = $sent + $failed;
    $pct = $total > 0 ? max(0, min(100, round($done / $total * 100))) : 0;
    $canSend = $pending > 0 && $campaign->status !== 'sending' && $configured;
    $stalled = $campaign->status === 'sending'
        && $pending > 0
        && $campaign->updated_at->lt(now()->subMinutes(3));
@endphp

<div class="flex flex-wrap items-start justify-between gap-4">
    <div class="min-w-0">
        <a href="{{ route('emails.index') }}" class="text-xs text-slate-500 hover:text-slate-800">← Email campaigns</a>
        <div class="mt-1 flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-semibold text-slate-900">{{ $campaign->subject }}</h1>
            <span class="rounded-full px-2 py-0.5 text-xs
                @class([
                    'bg-slate-100 text-slate-700' => $campaign->status === 'draft',
                    'bg-blue-50 text-blue-700' => $campaign->status === 'sending',
                    'bg-emerald-50 text-emerald-700' => $campaign->status === 'sent',
                    'bg-amber-50 text-amber-700' => $campaign->status === 'partial',
                    'bg-rose-50 text-rose-700' => $campaign->status === 'failed',
                ])">{{ $campaign->status }}</span>
        </div>
        <p class="mt-1 text-sm text-slate-500">
            {{ $labels[$campaign->scope] ?? $campaign->scope }}
            @if ($campaign->scope === 'contacts')
                &middot; {{ $campaign->contactList?->name ?? 'Deleted list' }}
            @else
                &middot; {{ $campaign->seminar ? $campaign->seminar->code . ' ' . $campaign->seminar->month_label : 'All seminars' }}
            @endif
            &middot; {{ $campaign->is_html ? 'HTML' : 'Plain text' }}
        </p>
    </div>

    <div class="flex flex-wrap gap-2">
        <a href="{{ route('emails.preview', $campaign) }}" target="_blank"
           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
            Preview
        </a>

        @if ($canSend)
            <form method="POST" action="{{ route('emails.send', $campaign) }}"
                  onsubmit="return confirm('Send this email to {{ $pending }} recipient(s) now?')">
                @csrf
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    {{ $campaign->status === 'draft' ? 'Send to' : 'Send remaining' }} {{ $pending }}
                </button>
            </form>
        @endif

        @if ($failed > 0 && $campaign->status !== 'sending' && $configured)
            <form method="POST" action="{{ route('emails.retry', $campaign) }}"
                  onsubmit="return confirm('Retry {{ $failed }} failed recipient(s)?')">
                @csrf
                <button class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800 hover:bg-amber-100">
                    Retry failed ({{ $failed }})
                </button>
            </form>
        @endif

        @if ($stalled && $configured)
            <form method="POST" action="{{ route('emails.resume', $campaign) }}"
                  onsubmit="return confirm('Re-queue the {{ $pending }} pending recipient(s)? Only do this if delivery has stopped progressing.')">
                @csrf
                <button class="rounded-lg border border-blue-300 bg-blue-50 px-3 py-2 text-sm text-blue-800 hover:bg-blue-100">
                    Resume pending ({{ $pending }})
                </button>
            </form>
        @endif

        @if ($campaign->status !== 'sending')
            <form method="POST" action="{{ route('emails.destroy', $campaign) }}"
                  onsubmit="return confirm('Delete this campaign and its delivery log?')">
                @csrf
                @method('DELETE')
                <button class="rounded-lg border border-rose-200 px-3 py-2 text-sm text-rose-700 hover:bg-rose-50">
                    Delete
                </button>
            </form>
        @endif
    </div>
</div>

@unless ($configured)
    <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        SES is not configured, so sending is disabled. Add credentials on the
        <a href="{{ route('ses.index') }}" class="font-medium underline">SES settings</a> page.
    </div>
@endunless

@if ($campaign->status === 'sending')
    <div class="mt-6 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
        Delivery is in progress — {{ $pending }} message(s) still queued.
        Keep the queue worker running (<span class="font-mono">php artisan queue:work</span>) until it finishes.
        Refresh this page to see updates. If progress has not moved for a few minutes, a
        <span class="font-medium">Resume pending</span> button appears.
    </div>
@endif

<div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
    @foreach ([
        ['Recipients', $total, 'slate'],
        ['Sent', $sent, 'emerald'],
        ['Failed', $failed, 'rose'],
        ['Pending', $pending, 'amber'],
    ] as [$label, $value, $tone])
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <div class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</div>
            <div class="mt-1 text-2xl font-semibold text-{{ $tone }}-600">{{ number_format($value) }}</div>
        </div>
    @endforeach
</div>

<div class="mt-4 rounded-xl border border-slate-200 bg-white p-4">
    <div class="flex items-center justify-between text-xs text-slate-500">
        <span>{{ $done }} of {{ $total }} processed</span>
        <span>{{ $pct }}%</span>
    </div>
    <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100">
        <div class="h-2 rounded-full {{ $failed > 0 ? 'bg-amber-400' : 'bg-emerald-500' }}" style="width: {{ $pct }}%"></div>
    </div>
    <div class="mt-2 flex flex-wrap justify-between gap-2 text-xs text-slate-400">
        <span>
            @if ($campaign->completed_at)
                Finished {{ $campaign->completed_at->format('d M Y, g:i A') }}
            @elseif ($campaign->queued_at)
                Queued {{ $campaign->queued_at->format('d M Y, g:i A') }}
            @else
                Created {{ $campaign->created_at->format('d M Y, g:i A') }}
            @endif
        </span>
        <span>SES region {{ $region }}</span>
    </div>
</div>

<div class="mt-6 grid items-start gap-6 lg:grid-cols-3">
    <div class="rounded-xl border border-slate-200 bg-white p-6 lg:col-span-2">
        <h2 class="text-xs uppercase tracking-wide text-slate-500">Message</h2>
        <pre class="mt-3 max-h-96 overflow-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-4 font-mono text-xs leading-relaxed text-slate-700">{{ $campaign->body }}</pre>

        <dl class="mt-5 grid gap-3 border-t border-slate-100 pt-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-xs text-slate-500">From</dt>
                <dd class="text-slate-800">{{ $campaign->from_name ?: config('cpd.email.from_name') }}
                    &lt;{{ $campaign->from_email }}&gt;</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">Reply-to</dt>
                <dd class="text-slate-800">{{ $campaign->reply_to ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">Certificate link</dt>
                <dd class="text-slate-800">{{ $campaign->include_link ? 'Included (' . config('cpd.email.link_days') . ' days)' : 'Not included' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">PDF attachment</dt>
                <dd class="text-slate-800">{{ $campaign->attach_certificate ? 'Attached when available' : 'Not attached' }}</dd>
            </div>
        </dl>

        @if ($campaign->isDraft())
            <details class="mt-5 border-t border-slate-100 pt-4">
                <summary class="cursor-pointer text-sm font-medium text-slate-700">Edit draft content</summary>
                <form method="POST" action="{{ route('emails.update', $campaign) }}" class="mt-4 space-y-3">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="subject" class="text-xs text-slate-500">Subject</label>
                        <input id="subject" name="subject" value="{{ old('subject', $campaign->subject) }}" required
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>

                    <div>
                        <label for="body" class="text-xs text-slate-500">Body</label>
                        <textarea id="body" name="body" rows="12" required
                                  class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs">{{ old('body', $campaign->body) }}</textarea>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="from_name" class="text-xs text-slate-500">From name</label>
                            <input id="from_name" name="from_name" value="{{ old('from_name', $campaign->from_name) }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label for="from_email" class="text-xs text-slate-500">From address</label>
                            <input id="from_email" name="from_email" type="email" required
                                   value="{{ old('from_email', $campaign->from_email) }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label for="reply_to" class="text-xs text-slate-500">Reply-to</label>
                            <input id="reply_to" name="reply_to" type="email" value="{{ old('reply_to', $campaign->reply_to) }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-4 text-sm text-slate-700">
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="is_html" value="1" @checked($campaign->is_html) class="rounded border-slate-300">
                            HTML body
                        </label>
                        @if (in_array($campaign->scope, ['issued', 'with_email', 'public'], true))
                            <label class="flex items-center gap-2">
                                <input type="checkbox" name="include_link" value="1" @checked($campaign->include_link) class="rounded border-slate-300">
                                Certificate link
                            </label>
                            <label class="flex items-center gap-2">
                                <input type="checkbox" name="attach_certificate" value="1" @checked($campaign->attach_certificate) class="rounded border-slate-300">
                                Attach PDFs
                            </label>
                        @endif
                    </div>

                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        Save draft
                    </button>
                </form>
            </details>
        @endif
    </div>

    <div class="space-y-4">
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Send a test</h2>
            <form method="POST" action="{{ route('emails.test', $campaign) }}" class="mt-3 space-y-2">
                @csrf
                <input name="test_email" type="email" required placeholder="you@example.com"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @error('test_email')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                <button @disabled(! $configured)
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">
                    Send test copy
                </button>
            </form>
            <p class="mt-2 text-xs text-slate-500">
                Uses the first recipient's data to fill placeholders. Subject is prefixed with [TEST].
            </p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Delivery</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Status</dt>
                    <dd class="font-medium text-slate-800">{{ $campaign->status }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Queued</dt>
                    <dd class="text-slate-800">{{ $campaign->queued_at?->format('d M Y, g:i A') ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Completed</dt>
                    <dd class="text-slate-800">{{ $campaign->completed_at?->format('d M Y, g:i A') ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Last activity</dt>
                    <dd class="text-slate-800">{{ $campaign->updated_at->format('d M Y, g:i A') }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Queue</dt>
                    <dd class="font-mono text-xs text-slate-700">{{ config('queue.default') }}</dd>
                </div>
            </dl>
            @if (config('queue.default') === 'sync' && $total > 50)
                <p class="mt-3 text-xs text-amber-700">
                    Large campaigns send inside the web request on the sync queue. Switch
                    <span class="font-mono">QUEUE_CONNECTION</span> to <span class="font-mono">database</span> and run a worker for big lists.
                </p>
            @endif
        </div>
    </div>
</div>

<div class="mt-8 overflow-hidden rounded-xl border border-slate-200 bg-white">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
        <h2 class="text-sm font-semibold text-slate-900">Recipients</h2>
        <form method="GET" class="flex gap-2">
            <select name="status" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                <option value="">All statuses</option>
                @foreach (['pending', 'sent', 'failed'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
            <button class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">Filter</button>
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr>
                <th class="px-4 py-3">Recipient</th>
                <th class="px-4 py-3">Serial</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3 text-right">Tries</th>
                <th class="px-4 py-3">Sent</th>
                <th class="px-4 py-3">Detail</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            @forelse ($recipients as $recipient)
                <tr class="align-top hover:bg-slate-50">
                    <td class="px-4 py-3">
                        <div class="font-medium text-slate-900">{{ $recipient->email }}</div>
                        @if ($recipient->name)
                            <div class="text-xs text-slate-500">{{ $recipient->name }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ $recipient->serial ?: '—' }}</td>
                    <td class="px-4 py-3">
                        <span class="rounded-full px-2 py-0.5 text-xs
                            @class([
                                'bg-amber-50 text-amber-700' => $recipient->status === 'pending',
                                'bg-emerald-50 text-emerald-700' => $recipient->status === 'sent',
                                'bg-rose-50 text-rose-700' => $recipient->status === 'failed',
                            ])">{{ $recipient->status }}</span>
                    </td>
                    <td class="px-4 py-3 text-right text-slate-600">{{ $recipient->attempts }}</td>
                    <td class="px-4 py-3 text-slate-600">
                        {{ $recipient->sent_at?->format('d M Y, g:i A') ?? '—' }}
                    </td>
                    <td class="max-w-xs px-4 py-3 text-xs">
                        @if ($recipient->error)
                            <div class="text-rose-600">{{ \Illuminate\Support\Str::limit($recipient->error, 180) }}</div>
                        @elseif ($recipient->message_id)
                            <div class="break-all font-mono text-slate-400">{{ $recipient->message_id }}</div>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                        No recipients match this filter.
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($recipients->hasPages())
        <div class="border-t border-slate-200 px-4 py-3">{{ $recipients->links() }}</div>
    @endif
</div>
@endsection
