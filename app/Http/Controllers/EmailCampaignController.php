<?php

namespace App\Http\Controllers;

use App\Jobs\SendCampaignEmail;
use App\Models\ContactList;
use App\Models\EmailCampaign;
use App\Models\Seminar;
use App\Services\CampaignAudience;
use App\Services\SesMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class EmailCampaignController extends Controller
{
    public function __construct(
        private readonly SesMailer $mailer,
        private readonly CampaignAudience $audience,
    ) {}

    public function index(): View
    {
        $campaigns = EmailCampaign::with('seminar', 'contactList')
            ->withCount([
                'recipients as pending_count' => fn ($q) => $q->where('status', 'pending'),
                'recipients as failed_recipients_count' => fn ($q) => $q->where('status', 'failed'),
            ])
            ->latest()
            ->paginate(20);

        return view('emails.index', [
            'campaigns' => $campaigns,
            'configured' => $this->mailer->isConfigured(),
            'region' => $this->mailer->region(),
        ]);
    }

    public function create(Request $request): View
    {
        $seminar = $request->filled('seminar')
            ? Seminar::with('entries')->find($request->integer('seminar'))
            : null;

        $contactList = $request->filled('list')
            ? ContactList::find($request->integer('list'))
            : null;

        $scope = in_array($request->get('scope'), ['issued', 'with_email', 'public', 'contacts', 'manual'], true)
            ? $request->get('scope')
            : ($contactList ? 'contacts' : 'issued');

        return view('emails.create', [
            'seminars' => Seminar::with('entries')->orderByDesc('event_date')->get(),
            'contactLists' => ContactList::withCount('contacts')->orderBy('name')->get(),
            'seminar' => $seminar,
            'scope' => $scope,
            'defaults' => $this->defaults($seminar, $scope, $contactList),
            'configured' => $this->mailer->isConfigured(),
            'region' => $this->mailer->region(),
        ]);
    }

    /** Live recipient count for the audience picker. */
    public function audience(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'in:issued,with_email,public,contacts,manual'],
            'seminar_id' => ['nullable', 'integer', 'exists:seminars,id'],
            'contact_list_id' => ['nullable', 'integer', 'exists:contact_lists,id'],
        ]);

        if ($data['scope'] === 'contacts') {
            $list = isset($data['contact_list_id']) ? ContactList::find($data['contact_list_id']) : null;

            return response()->json(['count' => $this->audience->contactCount($list)]);
        }

        $seminar = isset($data['seminar_id']) ? Seminar::find($data['seminar_id']) : null;

        return response()->json([
            'count' => $this->audience->count($data['scope'], $seminar),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateContent($request, withAudience: true);

        $contactList = null;

        if ($data['scope'] === 'contacts') {
            if (empty($data['contact_list_id'])) {
                return back()->withErrors(['contact_list_id' => 'Choose a contact list.'])->withInput();
            }

            $contactList = ContactList::find($data['contact_list_id']);
        }

        $seminar = $data['scope'] === 'contacts'
            ? null
            : (isset($data['seminar_id']) ? Seminar::find($data['seminar_id']) : null);

        $recipients = match ($data['scope']) {
            'manual' => $this->audience->manual((string) ($data['manual_emails'] ?? '')),
            'contacts' => $this->audience->contactRows($contactList),
            default => $this->audience->rows($data['scope'], $seminar),
        };

        $errorField = match ($data['scope']) {
            'manual' => 'manual_emails',
            'contacts' => 'contact_list_id',
            default => 'scope',
        };

        if ($recipients === []) {
            $message = match ($data['scope']) {
                'manual' => 'No valid email addresses were found in the pasted list.',
                'contacts' => 'This contact list has no contacts yet — upload a CSV/XLSX file first.',
                default => 'No attendees with an email address match this audience.',
            };

            return back()->withErrors([$errorField => $message])->withInput();
        }

        $limit = (int) config('cpd.email.max_recipients', 2000);

        if (count($recipients) > $limit) {
            return back()->withErrors([
                $errorField => 'This audience has '.count($recipients)
                    ." recipients; the per-campaign limit is {$limit}.",
            ])->withInput();
        }

        $isAttendeeScope = in_array($data['scope'], ['issued', 'with_email', 'public'], true);

        $campaign = DB::transaction(function () use ($request, $data, $seminar, $contactList, $isAttendeeScope, $recipients) {
            $campaign = EmailCampaign::create([
                'seminar_id' => $seminar?->id,
                'contact_list_id' => $contactList?->id,
                'subject' => $data['subject'],
                'body' => $data['body'],
                'is_html' => $request->boolean('is_html'),
                'scope' => $data['scope'],
                'from_name' => $data['from_name'] ?? null,
                'from_email' => $data['from_email'],
                'reply_to' => $data['reply_to'] ?? null,
                'include_link' => $isAttendeeScope && $request->boolean('include_link'),
                'attach_certificate' => $isAttendeeScope && $request->boolean('attach_certificate'),
                'status' => 'draft',
                'total_recipients' => count($recipients),
            ]);

            $now = now();

            foreach (array_chunk($recipients, 200) as $chunk) {
                $campaign->recipients()->insert(array_map(
                    fn (array $row) => [
                        ...$row,
                        'campaign_id' => $campaign->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $chunk,
                ));
            }

            return $campaign;
        });

        if (! $request->boolean('send_now')) {
            return redirect()
                ->route('emails.show', $campaign)
                ->with('status', 'Campaign saved as a draft — review it, then send.');
        }

        if (! $this->mailer->isConfigured()) {
            return redirect()
                ->route('emails.show', $campaign)
                ->withErrors(['ses' => 'Campaign saved as a draft. Add AWS SES credentials before sending.']);
        }

        $count = $this->queueCampaign($campaign);

        return redirect()
            ->route('emails.show', $campaign)
            ->with('status', "Campaign created — {$count} email(s) queued.");
    }

    public function show(EmailCampaign $campaign): View
    {
        $campaign->load('seminar', 'contactList');

        $recipients = $campaign->recipients()
            ->with('attendee')
            ->when(request('status'), fn ($q, $status) => $q->where('status', $status))
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        $counts = $campaign->recipients()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('emails.show', [
            'campaign' => $campaign,
            'recipients' => $recipients,
            'counts' => $counts,
            'configured' => $this->mailer->isConfigured(),
            'region' => $this->mailer->region(),
        ]);
    }

    /** Edit the wording of a draft before it is sent. */
    public function update(Request $request, EmailCampaign $campaign): RedirectResponse
    {
        if (! $campaign->isDraft()) {
            return back()->withErrors(['ses' => 'Only draft campaigns can be edited.']);
        }

        $data = $this->validateContent($request);
        $isAttendeeScope = in_array($campaign->scope, ['issued', 'with_email', 'public'], true);

        $campaign->update([
            'subject' => $data['subject'],
            'body' => $data['body'],
            'is_html' => $request->boolean('is_html'),
            'from_name' => $data['from_name'] ?? null,
            'from_email' => $data['from_email'],
            'reply_to' => $data['reply_to'] ?? null,
            'include_link' => $isAttendeeScope && $request->boolean('include_link'),
            'attach_certificate' => $isAttendeeScope && $request->boolean('attach_certificate'),
        ]);

        return back()->with('status', 'Draft updated.');
    }

    public function send(EmailCampaign $campaign): RedirectResponse
    {
        if (! $this->mailer->isConfigured()) {
            return back()->withErrors([
                'ses' => 'AWS SES is not configured yet — add your credentials in the SES settings page.',
            ]);
        }

        if ($campaign->isSending()) {
            return back()->withErrors(['ses' => 'This campaign is already sending.']);
        }

        if ($campaign->pendingCount() === 0) {
            return back()->withErrors([
                'ses' => 'There are no pending recipients. Use “Retry failed” to try the failed addresses again.',
            ]);
        }

        $count = $this->queueCampaign($campaign);

        return back()->with('status', "{$count} email(s) queued for delivery.");
    }

    public function retry(EmailCampaign $campaign): RedirectResponse
    {
        if (! $this->mailer->isConfigured()) {
            return back()->withErrors(['ses' => 'AWS SES is not configured yet.']);
        }

        $failed = $campaign->recipients()->where('status', 'failed')->count();

        if ($failed === 0) {
            return back()->withErrors(['ses' => 'There are no failed recipients to retry.']);
        }

        $campaign->recipients()->where('status', 'failed')->update([
            'status' => 'pending',
            'error' => null,
            'message_id' => null,
            'attempts' => 0,
        ]);

        $count = $this->queueCampaign($campaign);

        return back()->with('status', "{$count} failed email(s) queued for another attempt.");
    }

    /**
     * Re-dispatch recipients left pending by an interrupted sync send or a
     * stopped queue worker. Only surfaced in the UI when progress is stale.
     */
    public function resume(EmailCampaign $campaign): RedirectResponse
    {
        if (! $this->mailer->isConfigured()) {
            return back()->withErrors(['ses' => 'AWS SES is not configured yet.']);
        }

        if ($campaign->pendingCount() === 0) {
            return back()->withErrors(['ses' => 'There are no pending recipients to resume.']);
        }

        $count = $this->queueCampaign($campaign);

        return back()->with('status', "{$count} pending email(s) queued for delivery.");
    }

    /** Send one preview copy to an arbitrary address. */
    public function test(Request $request, EmailCampaign $campaign): RedirectResponse
    {
        $data = $request->validate([
            'test_email' => ['required', 'email', 'max:190'],
        ]);

        $recipient = $campaign->recipients()->with('attendee')->first();

        try {
            $this->mailer->sendTest($data['test_email'], $campaign, $recipient);
        } catch (Throwable $e) {
            return back()->withErrors(['test_email' => $e->getMessage()]);
        }

        return back()->with('status', "Test email sent to {$data['test_email']}.");
    }

    public function preview(EmailCampaign $campaign): Response
    {
        $recipient = $campaign->recipients()->with('attendee')->first();

        abort_if(! $recipient, 404, 'This campaign has no recipients.');

        return response($this->mailer->preview($campaign, $recipient), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    public function destroy(EmailCampaign $campaign): RedirectResponse
    {
        if ($campaign->isSending()) {
            return back()->withErrors(['ses' => 'Wait for this campaign to finish before deleting it.']);
        }

        $campaign->delete();

        return redirect()->route('emails.index')->with('status', 'Campaign deleted.');
    }

    /**
     * Dispatch a job for every pending recipient, spacing jobs to respect the
     * SES send rate. On the sync queue the spacing is done inline instead.
     */
    private function queueCampaign(EmailCampaign $campaign): int
    {
        $recipients = $campaign->recipients()
            ->where('status', 'pending')
            ->orderBy('id')
            ->get(['id']);

        if ($recipients->isEmpty()) {
            return 0;
        }

        $campaign->forceFill([
            'status' => 'sending',
            'queued_at' => $campaign->queued_at ?? now(),
            'completed_at' => null,
            'last_error' => null,
        ])->save();

        @set_time_limit(0);

        $rate = max(1, (int) config('cpd.email.rate_per_second', 10));
        $sync = config('queue.default') === 'sync';

        foreach ($recipients as $index => $recipient) {
            if ($sync && $index > 0) {
                usleep((int) floor(1_000_000 / $rate));
            }

            try {
                SendCampaignEmail::dispatch($recipient->id)
                    ->delay(now()->addSeconds(intdiv($index, $rate)));
            } catch (Throwable $e) {
                // A sync dispatch rethrows a SES failure — keep going so one
                // bad address does not stop the rest of the campaign.
                report($e);
            }
        }

        $campaign->refreshProgress();

        return $recipients->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateContent(Request $request, bool $withAudience = false): array
    {
        $rules = [
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:100000'],
            'is_html' => ['nullable', 'boolean'],
            'from_name' => ['nullable', 'string', 'max:120'],
            'from_email' => ['required', 'email', 'max:190'],
            'reply_to' => ['nullable', 'email', 'max:190'],
            'include_link' => ['nullable', 'boolean'],
            'attach_certificate' => ['nullable', 'boolean'],
        ];

        if ($withAudience) {
            $rules += [
                'seminar_id' => ['nullable', 'integer', 'exists:seminars,id'],
                'contact_list_id' => ['nullable', 'integer', 'exists:contact_lists,id'],
                'scope' => ['required', 'in:issued,with_email,public,contacts,manual'],
                'manual_emails' => ['nullable', 'string', 'max:20000'],
                'send_now' => ['nullable', 'boolean'],
            ];
        }

        return $request->validate($rules);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaults(?Seminar $seminar, string $scope, ?ContactList $contactList = null): array
    {
        $attendeeScope = in_array($scope, ['issued', 'with_email', 'public'], true);

        return [
            'seminar_id' => $seminar?->id,
            'contact_list_id' => $contactList?->id,
            'scope' => $scope,
            'subject' => $attendeeScope ? 'Your CPD certificate — {{month_label}}' : 'CGA CPD update',
            'body' => $attendeeScope ? $this->defaultBody() : $this->defaultNoticeBody(),
            'is_html' => false,
            'from_email' => config('cpd.email.from_address') ?: config('mail.from.address'),
            'from_name' => config('cpd.email.from_name') ?: config('mail.from.name'),
            'reply_to' => config('cpd.email.reply_to'),
            'include_link' => $attendeeScope,
            'attach_certificate' => false,
        ];
    }

    private function defaultNoticeBody(): string
    {
        return <<<'TEXT'
Dear {{name}},

We would like to share the following CPD information with you.

[Write your announcement here.]

သင့်အတွက် အသုံးဝင်မယ့် CPD သတင်းအချက်အလက်များကို ပေးပို့အပ်ပါသည်။

Best regards,
CGA CPD Team
TEXT;
    }

    private function defaultBody(): string
    {
        return <<<'TEXT'
Dear {{name}},

Your CPD attendance certificate for {{month_label}} is ready.

Serial no : {{serial}}
Seminar   : {{seminar_title}}
Date      : {{seminar_date}}
CPD hours : {{cpd_hours}}

Download your certificate:
{{certificate_url}}

သင့် CPD သင်တန်း တက်ရောက်မှု လက်မှတ်ကို အထက်ပါလင့်ခ်မှ ဒေါင်းလုဒ်ရယူနိုင်ပါသည်။

Best regards,
CGA CPD Team
TEXT;
    }
}
