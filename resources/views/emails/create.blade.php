@extends('layouts.app')

@section('title', 'New email campaign')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">New email campaign</h1>
        <p class="mt-1 text-sm text-slate-500">Compose once, review, then deliver through AWS SES.</p>
    </div>
    <a href="{{ route('emails.index') }}" class="text-sm text-slate-600 hover:text-slate-900">← Back to campaigns</a>
</div>

@unless ($configured)
    <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        SES is not configured. You can still save this campaign as a draft; add credentials on the
        <a href="{{ route('ses.index') }}" class="font-medium underline">SES settings</a> page before sending.
    </div>
@endunless

<form method="POST" action="{{ route('emails.store') }}" class="mt-6 grid items-start gap-6 lg:grid-cols-3">
    @csrf

    <div class="space-y-6 lg:col-span-2">
        <div class="rounded-xl border border-slate-200 bg-white p-6">
            <label for="subject" class="text-xs font-medium uppercase tracking-wide text-slate-500">Subject</label>
            <input id="subject" name="subject" value="{{ old('subject', $defaults['subject']) }}" required maxlength="180"
                   class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            @error('subject')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror

            <div class="mt-5 flex flex-wrap items-center justify-between gap-2">
                <label for="body" class="text-xs font-medium uppercase tracking-wide text-slate-500">Message</label>
                <label class="flex items-center gap-2 text-xs text-slate-600">
                    <input type="checkbox" name="is_html" value="1" @checked(old('is_html', $defaults['is_html']))
                           class="rounded border-slate-300">
                    Body is HTML
                </label>
            </div>
            <textarea id="body" name="body" rows="20" required
                      class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm leading-relaxed">{{ old('body', $defaults['body']) }}</textarea>
            @error('body')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            <p class="mt-2 text-xs text-slate-500">
                Plain text is wrapped in a clean HTML shell automatically. Placeholders are replaced per recipient.
            </p>

            <div class="mt-4 rounded-lg bg-slate-50 p-3 text-xs text-slate-600">
                <div class="font-medium text-slate-700">Placeholders</div>
                <div class="mt-1 grid gap-1 font-mono sm:grid-cols-2">
                    <span>@{{name}}</span>
                    <span>@{{email}}</span>
                    <span>@{{serial}}</span>
                    <span>@{{nrc}}</span>
                    <span>@{{pa}}</span>
                    <span>@{{month_label}}</span>
                    <span>@{{seminar_title}}</span>
                    <span>@{{seminar_date}}</span>
                    <span>@{{cpd_hours}}</span>
                    <span>@{{certificate_url}}</span>
                </div>
                <p class="mt-2 text-xs text-slate-500">
                    Contact-list campaigns only have name and email; attendee / certificate fields stay blank.
                </p>
            </div>
        </div>

        <div id="delivery-card" class="rounded-xl border border-slate-200 bg-white p-6">
            <h2 class="text-xs font-medium uppercase tracking-wide text-slate-500">Delivery options</h2>
            <div class="mt-3 space-y-3 text-sm text-slate-700">
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="include_link" value="1" @checked(old('include_link', $defaults['include_link']))
                           class="mt-0.5 rounded border-slate-300">
                    <span>
                        Insert a signed certificate download link
                        <span class="block text-xs text-slate-500">
                            The link is valid for {{ config('cpd.email.link_days') }} days and does not expose other records.
                        </span>
                    </span>
                </label>
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="attach_certificate" value="1" @checked(old('attach_certificate', $defaults['attach_certificate']))
                           class="mt-0.5 rounded border-slate-300">
                    <span>
                        Attach each attendee's certificate PDF
                        <span class="block text-xs text-slate-500">
                            Missing PDFs are rendered on the fly. Only applies to attendees, not contact lists.
                        </span>
                    </span>
                </label>
            </div>
        </div>
    </div>

    <div class="space-y-6">
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs font-medium uppercase tracking-wide text-slate-500">Audience</h2>

            <div id="seminar-wrap">
                <label for="seminar_id" class="mt-4 block text-xs text-slate-500">Seminar</label>
                <select id="seminar_id" name="seminar_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">All seminars</option>
                    @foreach ($seminars as $option)
                        <option value="{{ $option->id }}" @selected((string) old('seminar_id', $defaults['seminar_id']) === (string) $option->id)>
                            {{ $option->code }} · {{ $option->month_label }}
                            — {{ $option->entries->first()?->title ?? 'Untitled' }}
                        </option>
                    @endforeach
                </select>
                @error('seminar_id')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>

            <div id="contact-list-wrap" class="mt-4 hidden">
                <label for="contact_list_id" class="block text-xs text-slate-500">Contact list</label>
                <select id="contact_list_id" name="contact_list_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Choose a list…</option>
                    @foreach ($contactLists as $list)
                        <option value="{{ $list->id }}" @selected((string) old('contact_list_id', $defaults['contact_list_id']) === (string) $list->id)>
                            {{ $list->name }} ({{ number_format($list->contacts_count) }})
                        </option>
                    @endforeach
                </select>
                @error('contact_list_id')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                <p class="mt-1 text-xs text-slate-500">
                    Upload or edit lists in
                    <a href="{{ route('contacts.index') }}" class="font-medium text-slate-700 underline">Contacts</a>.
                </p>
            </div>

            <label for="scope" class="mt-4 block text-xs text-slate-500">Who receives it</label>
            <select id="scope" name="scope" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach ([
                    'issued' => 'Issued certificates only',
                    'with_email' => 'All attendees with an email',
                    'public' => 'People who registered online',
                    'contacts' => 'A saved contact list',
                    'manual' => 'Paste email addresses',
                ] as $value => $label)
                    <option value="{{ $value }}" @selected(old('scope', $defaults['scope']) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('scope')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror

            <div id="manual-wrap" class="mt-3 hidden">
                <textarea id="manual_emails" name="manual_emails" rows="5"
                          placeholder="one@example.com, two@example.com"
                          class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs">{{ old('manual_emails') }}</textarea>
                @error('manual_emails')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>

            <div class="mt-3 flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-sm">
                <span class="text-slate-500">Recipients</span>
                <span class="font-semibold text-slate-900"><span id="audience-count">—</span></span>
            </div>
            <p class="mt-2 text-xs text-slate-500">
                Limit {{ number_format(config('cpd.email.max_recipients')) }} recipients per campaign.
                Duplicate addresses are sent once.
            </p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs font-medium uppercase tracking-wide text-slate-500">Sender</h2>

            <label for="from_name" class="mt-4 block text-xs text-slate-500">From name</label>
            <input id="from_name" name="from_name" value="{{ old('from_name', $defaults['from_name']) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">

            <label for="from_email" class="mt-3 block text-xs text-slate-500">From address</label>
            <input id="from_email" name="from_email" type="email" required
                   value="{{ old('from_email', $defaults['from_email']) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            @error('from_email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            <p class="mt-1 text-xs text-slate-500">Must be verified in SES (region {{ $region }}).</p>

            <label for="reply_to" class="mt-3 block text-xs text-slate-500">Reply-to (optional)</label>
            <input id="reply_to" name="reply_to" type="email" value="{{ old('reply_to', $defaults['reply_to']) }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            @error('reply_to')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <div class="flex flex-col gap-2">
                <button type="submit" name="send_now" value="1"
                        class="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    Save &amp; send
                </button>
                <button type="submit"
                        class="w-full rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                    Save as draft
                </button>
            </div>
            <p class="mt-3 text-xs text-slate-500">
                “Save &amp; send” starts delivery immediately. Drafts can be tested first.
            </p>
        </div>
    </div>
</form>

<script>
    const seminarSelect = document.getElementById('seminar_id');
    const seminarWrap = document.getElementById('seminar-wrap');
    const contactListSelect = document.getElementById('contact_list_id');
    const contactListWrap = document.getElementById('contact-list-wrap');
    const scopeSelect = document.getElementById('scope');
    const manualWrap = document.getElementById('manual-wrap');
    const manualEmails = document.getElementById('manual_emails');
    const audienceCount = document.getElementById('audience-count');
    const deliveryCard = document.getElementById('delivery-card');

    async function updateAudienceCount() {
        if (scopeSelect.value === 'manual') {
            const valid = new Set(
                (manualEmails.value.match(/[^\s,;]+/g) || [])
                    .map((email) => email.trim().toLowerCase())
                    .filter((email) => /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email))
            );
            audienceCount.textContent = valid.size;
            return;
        }

        audienceCount.textContent = '…';

        try {
            const params = new URLSearchParams({
                scope: scopeSelect.value,
                seminar_id: seminarSelect.value,
                contact_list_id: contactListSelect.value,
            });
            const response = await fetch(`{{ route('emails.audience') }}?${params}`, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) throw new Error('request failed');

            const data = await response.json();
            audienceCount.textContent = data.count;
        } catch (error) {
            audienceCount.textContent = '—';
        }
    }

    function syncAudienceFields() {
        const isContacts = scopeSelect.value === 'contacts';
        const isManual = scopeSelect.value === 'manual';
        const isAttendee = !isContacts && !isManual;

        seminarWrap.classList.toggle('hidden', isContacts);
        contactListWrap.classList.toggle('hidden', !isContacts);
        manualWrap.classList.toggle('hidden', !isManual);
        deliveryCard.classList.toggle('hidden', !isAttendee);
    }

    scopeSelect.addEventListener('change', () => {
        syncAudienceFields();
        updateAudienceCount();
    });
    seminarSelect.addEventListener('change', updateAudienceCount);
    contactListSelect.addEventListener('change', updateAudienceCount);
    manualEmails.addEventListener('input', () => {
        if (scopeSelect.value === 'manual') updateAudienceCount();
    });

    syncAudienceFields();
    updateAudienceCount();
</script>
@endsection
