<?php

namespace Tests\Feature;

use App\Jobs\SendCampaignEmail;
use App\Models\Attendee;
use App\Models\ContactList;
use App\Models\EmailCampaign;
use App\Models\Seminar;
use App\Models\Template;
use Database\Seeders\TemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EmailCampaignTest extends TestCase
{
    use RefreshDatabase;

    private function seminar(): Seminar
    {
        $this->seed(TemplateSeeder::class);

        $seminar = Seminar::create([
            'template_id' => Template::where('slug', 'letter-double')->value('id'),
            'code' => '202612',
            'month_label' => '2026-DEC',
            'event_date' => '2026-12-13',
            'time_text' => 'From 8:30 AM to 12:30 PM',
            'cpd_hours_text' => '4 Hours',
            'status' => 'active',
        ]);

        $seminar->entries()->create([
            'position' => 0,
            'title' => 'IFRS For SME Part-2',
            'speaker' => 'U Moe Kyaw',
        ]);

        return $seminar;
    }

    private function attendee(Seminar $seminar, int $n, array $attributes = []): Attendee
    {
        return $seminar->attendees()->create([
            'serial' => '202612'.str_pad((string) $n, 3, '0', STR_PAD_LEFT),
            'name' => 'DAW ME ME THAN '.$n,
            'nrc' => '10/KaHtaNa(N)02890'.$n,
            ...$attributes,
        ]);
    }

    public function test_a_campaign_is_built_from_the_selected_audience(): void
    {
        $seminar = $this->seminar();
        $this->attendee($seminar, 1, ['status' => 'issued', 'email' => 'Daw.Me@example.com']);
        $this->attendee($seminar, 2, ['status' => 'pending', 'email' => 'pending@example.com']);
        $this->attendee($seminar, 3, ['status' => 'issued', 'email' => 'daw.me@example.com']);

        $response = $this->withSession(['cpd_admin' => 'admin@cga.local'])->post('/emails', [
            'seminar_id' => $seminar->id,
            'scope' => 'issued',
            'subject' => 'Your CPD certificate',
            'body' => "Dear {{name}},\nYour certificate is ready.",
            'from_email' => 'cpd@example.com',
            'from_name' => 'CGA CPD',
            'include_link' => '1',
        ]);

        $campaign = EmailCampaign::firstOrFail();

        $response->assertRedirect(route('emails.show', $campaign));

        $this->assertSame('draft', $campaign->status);
        $this->assertSame(1, $campaign->total_recipients);
        $this->assertSame(1, $campaign->recipients()->count());
        $this->assertSame('daw.me@example.com', $campaign->recipients()->first()->email);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->get(route('emails.show', $campaign))
            ->assertOk()
            ->assertSee('daw.me@example.com');
    }

    public function test_sending_queues_one_job_per_pending_recipient(): void
    {
        config([
            'services.ses.key' => 'AKIAEXAMPLE',
            'services.ses.secret' => 'secret',
            'services.ses.region' => 'us-east-1',
        ]);

        Queue::fake();

        $campaign = $this->campaignWithRecipients(2);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->post(route('emails.send', $campaign))
            ->assertRedirect();

        Queue::assertPushed(SendCampaignEmail::class, 2);
        $this->assertSame('sending', $campaign->fresh()->status);
    }

    public function test_a_sent_message_is_recorded_and_marks_the_campaign_complete(): void
    {
        config([
            'services.ses.key' => 'AKIAEXAMPLE',
            'services.ses.secret' => 'secret',
            'services.ses.region' => 'us-east-1',
        ]);

        Http::fake([
            'https://email.us-east-1.amazonaws.com/v2/email/outbound-emails' => Http::response([
                'MessageId' => 'ses-message-123',
            ], 200),
        ]);

        $campaign = $this->campaignWithRecipients(1);
        $recipient = $campaign->recipients()->firstOrFail();

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->post(route('emails.send', $campaign))
            ->assertRedirect();

        $recipient->refresh();
        $campaign->refresh();

        $this->assertSame('sent', $recipient->status);
        $this->assertSame('ses-message-123', $recipient->message_id);
        $this->assertNotNull($recipient->sent_at);

        $this->assertSame('sent', $campaign->status);
        $this->assertSame(1, $campaign->sent_count);
        $this->assertSame(0, $campaign->failed_count);
        $this->assertNotNull($campaign->completed_at);

        Http::assertSent(function ($request) {
            $raw = base64_decode((string) $request['Content']['Raw']['Data'], true);

            return $request->url() === 'https://email.us-east-1.amazonaws.com/v2/email/outbound-emails'
                && str_starts_with((string) $request->header('Authorization')[0], 'AWS4-HMAC-SHA256 Credential=AKIAEXAMPLE/')
                && str_contains((string) $raw, 'recipient1@example.com')
                && str_contains((string) $raw, 'From: CGA CPD <cpd@example.com>');
        });
    }

    public function test_a_rejected_message_is_recorded_as_failed(): void
    {
        config([
            'services.ses.key' => 'AKIAEXAMPLE',
            'services.ses.secret' => 'secret',
            'services.ses.region' => 'us-east-1',
        ]);

        Http::fake([
            'https://email.us-east-1.amazonaws.com/v2/email/outbound-emails' => Http::response([
                'message' => 'Email address is not verified.',
            ], 400),
        ]);

        $campaign = $this->campaignWithRecipients(1);
        $recipient = $campaign->recipients()->firstOrFail();

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->post(route('emails.send', $campaign))
            ->assertRedirect();

        $recipient->refresh();
        $campaign->refresh();

        $this->assertSame('failed', $recipient->status);
        $this->assertStringContainsString('not verified', (string) $recipient->error);
        $this->assertSame('failed', $campaign->status);
    }

    public function test_the_ses_status_page_lists_the_account_and_identities(): void
    {
        config([
            'services.ses.key' => 'AKIAEXAMPLE',
            'services.ses.secret' => 'secret',
            'services.ses.region' => 'us-east-1',
        ]);

        Http::fake([
            'https://email.us-east-1.amazonaws.com/v2/email/account' => Http::response([
                'SendingEnabled' => true,
                'ProductionAccessEnabled' => true,
                'SendQuota' => [
                    'Max24HourSend' => 50000,
                    'MaxSendRate' => 14,
                    'SentLast24Hours' => 120,
                ],
            ], 200),
            'https://email.us-east-1.amazonaws.com/v2/email/identities' => Http::response([
                'EmailIdentities' => [[
                    'IdentityName' => 'cpd@example.com',
                    'IdentityType' => 'EMAIL_ADDRESS',
                    'SendingEnabled' => true,
                    'VerificationStatus' => 'SUCCESS',
                ]],
            ], 200),
        ]);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->get(route('ses.index'))
            ->assertOk()
            ->assertSee('cpd@example.com')
            ->assertSee('SUCCESS')
            ->assertSee('14/s');
    }

    public function test_audience_counts_are_reported_for_the_composer(): void
    {
        $seminar = $this->seminar();
        $this->attendee($seminar, 1, ['status' => 'issued', 'email' => 'a@example.com']);
        $this->attendee($seminar, 2, ['status' => 'pending', 'email' => 'b@example.com']);
        $this->attendee($seminar, 3, ['status' => 'issued']);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->getJson(route('emails.audience', ['scope' => 'issued', 'seminar_id' => $seminar->id]))
            ->assertOk()
            ->assertJson(['count' => 1]);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->getJson(route('emails.audience', ['scope' => 'with_email', 'seminar_id' => $seminar->id]))
            ->assertOk()
            ->assertJson(['count' => 2]);
    }

    public function test_the_composer_renders_with_the_campaign_form(): void
    {
        $seminar = $this->seminar();
        $this->attendee($seminar, 1, ['status' => 'issued', 'email' => 'a@example.com']);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->get(route('emails.create', ['seminar' => $seminar->id]))
            ->assertOk()
            ->assertSee('New email campaign')
            ->assertSee('Issued certificates only')
            ->assertSee('{{certificate_url}}');
    }

    public function test_preview_renders_placeholders_and_the_signed_certificate_link(): void
    {
        $seminar = $this->seminar();
        $attendee = $this->attendee($seminar, 1, [
            'status' => 'issued',
            'email' => 'daw.me@example.com',
        ]);

        $campaign = EmailCampaign::create([
            'seminar_id' => $seminar->id,
            'subject' => 'Your CPD certificate — {{month_label}}',
            'body' => "Dear {{name}},\nSerial {{serial}}\n{{certificate_url}}",
            'scope' => 'issued',
            'from_email' => 'cpd@example.com',
            'from_name' => 'CGA CPD',
            'include_link' => true,
            'status' => 'draft',
        ]);

        $campaign->recipients()->create([
            'attendee_id' => $attendee->id,
            'email' => 'daw.me@example.com',
            'name' => $attendee->name,
            'serial' => $attendee->serial,
            'status' => 'pending',
        ]);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->get(route('emails.preview', $campaign))
            ->assertOk()
            ->assertSee($attendee->name)
            ->assertSee($attendee->serial)
            ->assertSee('/certificates/'.$attendee->id.'/download?expires=', false);
    }

    public function test_settings_page_renders_when_ses_is_not_configured(): void
    {
        config([
            'services.ses.key' => null,
            'services.ses.secret' => null,
        ]);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->get(route('ses.index'))
            ->assertOk()
            ->assertSee('not configured')
            ->assertSee('AWS_ACCESS_KEY_ID');
    }

    public function test_campaign_index_lists_existing_campaigns(): void
    {
        $this->campaignWithRecipients(1);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->get(route('emails.index'))
            ->assertOk()
            ->assertSee('Email campaigns')
            ->assertSee('Your CPD certificate');
    }

    public function test_a_draft_can_be_edited(): void
    {
        $campaign = $this->campaignWithRecipients(1);
        $campaign->forceFill(['scope' => 'issued'])->save();

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->put(route('emails.update', $campaign), [
                'subject' => 'Updated subject',
                'body' => 'New body for {{name}}',
                'from_email' => 'cpd@example.com',
                'from_name' => 'CGA CPD',
                'include_link' => '1',
                'attach_certificate' => '1',
            ])
            ->assertRedirect();

        $campaign->refresh();

        $this->assertSame('Updated subject', $campaign->subject);
        $this->assertSame('New body for {{name}}', $campaign->body);
        $this->assertTrue($campaign->attach_certificate);
    }

    public function test_a_manual_address_list_is_deduplicated(): void
    {
        $response = $this->withSession(['cpd_admin' => 'admin@cga.local'])->post('/emails', [
            'scope' => 'manual',
            'manual_emails' => "One@Example.com, one@example.com\nnot-an-email\n two@example.com",
            'subject' => 'Manual notice',
            'body' => 'Hello',
            'from_email' => 'cpd@example.com',
        ]);

        $campaign = EmailCampaign::firstOrFail();

        $response->assertRedirect(route('emails.show', $campaign));
        $this->assertSame(2, $campaign->recipients()->count());
        $this->assertSame(
            ['one@example.com', 'two@example.com'],
            $campaign->recipients()->orderBy('email')->pluck('email')->all(),
        );
    }

    public function test_a_campaign_can_target_a_saved_contact_list(): void
    {
        config([
            'services.ses.key' => 'AKIAEXAMPLE',
            'services.ses.secret' => 'secret',
            'services.ses.region' => 'us-east-1',
        ]);

        Http::fake([
            'https://email.us-east-1.amazonaws.com/v2/email/outbound-emails' => Http::response([
                'MessageId' => 'ses-contact-1',
            ], 200),
        ]);

        $list = ContactList::create(['name' => '2026 CPD members']);
        $list->contacts()->create(['email' => 'member@example.com', 'name' => 'Member One']);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->getJson(route('emails.audience', ['scope' => 'contacts', 'contact_list_id' => $list->id]))
            ->assertOk()
            ->assertJson(['count' => 1]);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])->post('/emails', [
            'scope' => 'contacts',
            'contact_list_id' => $list->id,
            'subject' => 'CPD update',
            'body' => 'Dear {{name}}, this is a CPD notice.',
            'from_email' => 'cpd@example.com',
            'from_name' => 'CGA CPD',
            'include_link' => '1',
            'attach_certificate' => '1',
        ])->assertRedirect();

        $campaign = EmailCampaign::firstOrFail();
        $recipient = $campaign->recipients()->firstOrFail();

        $this->assertSame('contacts', $campaign->scope);
        $this->assertSame($list->id, $campaign->contact_list_id);
        $this->assertNull($campaign->seminar_id);
        $this->assertFalse($campaign->include_link);
        $this->assertFalse($campaign->attach_certificate);
        $this->assertSame('member@example.com', $recipient->email);
        $this->assertSame('Member One', $recipient->name);
        $this->assertNull($recipient->attendee_id);
        $this->assertNull($recipient->serial);

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->post(route('emails.send', $campaign))
            ->assertRedirect();

        $this->assertSame('sent', $recipient->fresh()->status);
        $this->assertSame('sent', $campaign->fresh()->status);

        Http::assertSent(function ($request) {
            $raw = base64_decode((string) $request['Content']['Raw']['Data'], true);

            return str_contains((string) $raw, 'Member One')
                && str_contains((string) $raw, 'member@example.com')
                && str_contains((string) $raw, 'this is a CPD notice');
        });
    }

    public function test_a_stalled_sending_campaign_can_resume_pending_recipients(): void
    {
        config([
            'services.ses.key' => 'AKIAEXAMPLE',
            'services.ses.secret' => 'secret',
            'services.ses.region' => 'us-east-1',
        ]);

        Queue::fake();

        $campaign = $this->campaignWithRecipients(2);
        $campaign->forceFill(['status' => 'sending'])->save();

        $this->withSession(['cpd_admin' => 'admin@cga.local'])
            ->post(route('emails.resume', $campaign))
            ->assertRedirect();

        Queue::assertPushed(SendCampaignEmail::class, 2);
        $this->assertSame('sending', $campaign->fresh()->status);
    }

    private function campaignWithRecipients(int $count): EmailCampaign
    {
        $campaign = EmailCampaign::create([
            'subject' => 'Your CPD certificate',
            'body' => 'Dear {{name}}, your certificate is ready.',
            'is_html' => false,
            'scope' => 'manual',
            'from_email' => 'cpd@example.com',
            'from_name' => 'CGA CPD',
            'include_link' => false,
            'status' => 'draft',
        ]);

        for ($i = 1; $i <= $count; $i++) {
            $campaign->recipients()->create([
                'email' => "recipient{$i}@example.com",
                'name' => "Recipient {$i}",
                'status' => 'pending',
            ]);
        }

        $campaign->forceFill(['total_recipients' => $count])->save();

        return $campaign;
    }
}
