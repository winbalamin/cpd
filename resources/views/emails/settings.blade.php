@extends('layouts.app')

@section('title', 'SES settings')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">AWS SES settings</h1>
        <p class="mt-1 text-sm text-slate-500">Account quota, verified senders, and a delivery test.</p>
    </div>
    <a href="{{ route('emails.index') }}" class="text-sm text-slate-600 hover:text-slate-900">← Email campaigns</a>
</div>

@if ($awsErrors !== [])
    <div class="mt-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        <div class="font-medium">AWS could not be reached</div>
        <ul class="mt-1 list-inside list-disc space-y-1 text-xs">
            @foreach ($awsErrors as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="mt-6 grid items-start gap-6 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        <div class="rounded-xl border border-slate-200 bg-white p-6">
            <div class="flex items-center justify-between">
                <h2 class="text-xs uppercase tracking-wide text-slate-500">SES account</h2>
                @if ($configured)
                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">connected</span>
                @else
                    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700">not configured</span>
                @endif
            </div>

            @if (! $configured)
                <div class="mt-4 space-y-2 text-sm text-slate-600">
                    <p>Add these keys to <span class="font-mono text-xs">.env</span> and reload the config:</p>
                    <pre class="rounded-lg bg-slate-50 p-3 font-mono text-xs">AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION={{ $region }}
CPD_EMAIL_FROM=cpd@yourdomain.com</pre>
                    <p class="text-xs text-slate-500">
                        The IAM user needs <span class="font-mono">ses:SendEmail</span>,
                        <span class="font-mono">ses:GetAccount</span>,
                        <span class="font-mono">ses:ListEmailIdentities</span>, and
                        <span class="font-mono">ses:CreateEmailIdentity</span>.
                    </p>
                </div>
            @elseif ($account)
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-500">Sending</dt>
                        <dd class="mt-0.5 font-semibold {{ ($account['SendingEnabled'] ?? false) ? 'text-emerald-600' : 'text-rose-600' }}">
                            {{ ($account['SendingEnabled'] ?? false) ? 'Enabled' : 'Paused' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Region</dt>
                        <dd class="mt-0.5 font-semibold text-slate-800">{{ $region }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Enforcement</dt>
                        <dd class="mt-0.5 font-semibold text-slate-800">{{ $account['EnforcementStatus'] ?? '—' }}</dd>
                    </div>
                </dl>

                @php
                    $quota = $account['SendQuota'] ?? [];
                    $max24 = (float) ($quota['Max24HourSend'] ?? 0);
                    $sent24 = (float) ($quota['SentLast24Hours'] ?? 0);
                    $rate = (float) ($quota['MaxSendRate'] ?? 0);
                    $usedPct = $max24 > 0 ? max(0, min(100, round($sent24 / $max24 * 100))) : 0;
                @endphp

                <div class="mt-5 border-t border-slate-100 pt-4">
                    <div class="flex flex-wrap justify-between gap-2 text-xs text-slate-500">
                        <span>24-hour quota</span>
                        <span>{{ number_format($sent24) }} / {{ number_format($max24) }} sent</span>
                    </div>
                    <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                        <div class="h-2 rounded-full {{ $usedPct > 90 ? 'bg-rose-500' : ($usedPct > 70 ? 'bg-amber-400' : 'bg-emerald-500') }}"
                             style="width: {{ $usedPct }}%"></div>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-4 text-xs text-slate-500">
                        <span>Max rate: <span class="font-medium text-slate-700">{{ $rate }}/s</span></span>
                        @if (array_key_exists('ProductionAccessEnabled', $account))
                            <span>Production access: <span class="font-medium text-slate-700">{{ $account['ProductionAccessEnabled'] ? 'yes' : 'sandbox' }}</span></span>
                        @endif
                    </div>
                    @if (($account['ProductionAccessEnabled'] ?? true) === false || $rate <= 1)
                        <p class="mt-3 text-xs text-amber-700">
                            The account looks like it is still in the SES sandbox: only verified addresses can receive mail
                            and the rate is limited. Request production access in the AWS console when ready.
                        </p>
                    @endif
                </div>
            @else
                <p class="mt-4 text-sm text-slate-500">Account details could not be loaded. See the error above.</p>
            @endif
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                <h2 class="text-sm font-semibold text-slate-900">Verified sender identities</h2>
                <span class="text-xs text-slate-500">{{ count($identities) }} found</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Identity</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Verification</th>
                        <th class="px-4 py-3">Sending</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse ($identities as $identity)
                        @php($status = $identity['VerificationStatus'] ?? '')
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium text-slate-900">{{ $identity['IdentityName'] ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600">
                                {{ ($identity['IdentityType'] ?? '') === 'DOMAIN' ? 'Domain' : 'Email address' }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="rounded-full px-2 py-0.5 text-xs
                                    @class([
                                        'bg-emerald-50 text-emerald-700' => $status === 'SUCCESS',
                                        'bg-amber-50 text-amber-700' => $status === 'PENDING' || $status === 'NOT_STARTED',
                                        'bg-rose-50 text-rose-700' => $status === 'FAILED' || $status === 'TEMPORARY_FAILURE',
                                        'bg-slate-100 text-slate-700' => ! in_array($status, ['SUCCESS', 'PENDING', 'NOT_STARTED', 'FAILED', 'TEMPORARY_FAILURE'], true),
                                    ])">{{ $status ?: 'unknown' }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ ($identity['SendingEnabled'] ?? false) ? 'Yes' : 'No' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-8 text-center text-slate-500">
                                {{ $configured ? 'No sender identities yet — verify one below.' : 'Connect SES to list identities.' }}
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="space-y-4">
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Verify a sender</h2>
            <form method="POST" action="{{ route('ses.verify') }}" class="mt-3 space-y-2">
                @csrf
                <input name="identity" required placeholder="cpd@yourdomain.com or yourdomain.com"
                       value="{{ old('identity') }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @error('identity')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                <button @disabled(! $configured)
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">
                    Request verification
                </button>
            </form>
            <p class="mt-2 text-xs text-slate-500">
                AWS sends a verification email for an address. For a domain, add the DKIM records in the SES console.
            </p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Send a test email</h2>
            <form method="POST" action="{{ route('ses.test') }}" class="mt-3 space-y-2">
                @csrf
                <input name="test_email" type="email" required placeholder="you@example.com" value="{{ old('test_email') }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @error('test_email')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                <button @disabled(! $configured)
                        class="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50">
                    Send test
                </button>
            </form>
            <p class="mt-2 text-xs text-slate-500">Uses the From address below and reports the SES error directly.</p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Defaults</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">From</dt>
                    <dd class="max-w-[60%] break-words text-right text-slate-800">{{ $fromName }} &lt;{{ $fromAddress }}&gt;</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Reply-to</dt>
                    <dd class="text-slate-800">{{ $replyTo ?: '—' }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Link validity</dt>
                    <dd class="text-slate-800">{{ $linkDays }} days</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Send rate</dt>
                    <dd class="text-slate-800">{{ $rate }}/s</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Campaign limit</dt>
                    <dd class="text-slate-800">{{ number_format($limit) }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-slate-500">Queue</dt>
                    <dd class="font-mono text-xs text-slate-700">{{ $queue }}</dd>
                </div>
            </dl>
        </div>
    </div>
</div>
@endsection
