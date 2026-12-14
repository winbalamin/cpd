<?php

namespace App\Http\Controllers;

use App\Services\SesClient;
use App\Services\SesMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class SesController extends Controller
{
    public function __construct(
        private readonly SesClient $ses,
        private readonly SesMailer $mailer,
    ) {}

    public function index(): View
    {
        $configured = $this->ses->isConfigured();
        $account = null;
        $identities = [];
        $awsErrors = [];

        if ($configured) {
            try {
                $account = $this->ses->getAccount();
            } catch (Throwable $e) {
                $awsErrors[] = 'Account: '.$e->getMessage();
            }

            try {
                $identities = $this->ses->listIdentities();
            } catch (Throwable $e) {
                $awsErrors[] = 'Identities: '.$e->getMessage();
            }
        }

        return view('emails.settings', [
            'configured' => $configured,
            'region' => $this->ses->region(),
            'account' => $account,
            'identities' => $identities,
            'awsErrors' => $awsErrors,
            'fromAddress' => config('cpd.email.from_address') ?: config('mail.from.address'),
            'fromName' => config('cpd.email.from_name') ?: config('mail.from.name'),
            'replyTo' => config('cpd.email.reply_to'),
            'linkDays' => config('cpd.email.link_days'),
            'rate' => config('cpd.email.rate_per_second'),
            'limit' => config('cpd.email.max_recipients'),
            'queue' => config('queue.default'),
        ]);
    }

    /** Ask AWS to start verifying a sender email address or domain. */
    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'identity' => ['required', 'string', 'max:190'],
        ]);

        $identity = strtolower(trim($data['identity']));

        $valid = str_contains($identity, '@')
            ? filter_var($identity, FILTER_VALIDATE_EMAIL) !== false
            : preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$/i', $identity) === 1;

        if (! $valid) {
            return back()->withErrors(['identity' => 'Enter a valid email address or domain name.'])->withInput();
        }

        try {
            $this->ses->createIdentity($identity);
        } catch (Throwable $e) {
            return back()->withErrors(['identity' => $e->getMessage()])->withInput();
        }

        return back()->with('status', str_contains($identity, '@')
            ? "AWS has emailed a verification link to {$identity}. Open it to start sending from that address."
            : "Domain verification requested for {$identity}. Add the DKIM records from the SES console to complete it.");
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'test_email' => ['required', 'email', 'max:190'],
        ]);

        try {
            $this->mailer->sendTest($data['test_email']);
        } catch (Throwable $e) {
            return back()->withErrors(['test_email' => $e->getMessage()]);
        }

        return back()->with('status', "Test email sent to {$data['test_email']}.");
    }
}
