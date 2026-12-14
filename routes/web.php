<?php

use App\Http\Controllers\AttendeeController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CertificateLookupController;
use App\Http\Controllers\ContactListController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailCampaignController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SeminarController;
use App\Http\Controllers\SesController;
use App\Http\Controllers\VerifyController;
use Illuminate\Support\Facades\Route;

/*
| Public — the bare domain lands on the registration page.
*/
Route::get('/', fn () => redirect()->route('register.index'))->name('home');

/*
| Public — anyone holding a certificate can confirm it is genuine.
*/
Route::get('/verify', [VerifyController::class, 'index'])->name('verify.index');
Route::post('/verify', [VerifyController::class, 'show'])->name('verify.show');

/*
| Public — an attendee finds their own certificate by name / NRC / email / PA
| and downloads it. The download link is signed so ids cannot be enumerated.
*/
Route::get('/certificates', [CertificateLookupController::class, 'index'])->name('certificates.index');
Route::post('/certificates', [CertificateLookupController::class, 'search'])
    ->middleware('throttle:30,1')
    ->name('certificates.search');
Route::get('/certificates/{attendee}/download', [CertificateLookupController::class, 'download'])
    ->middleware('signed')
    ->name('certificates.public-download');

/*
| Public — outside attendees register themselves for an open seminar.
*/
Route::get('/register', [RegistrationController::class, 'index'])->name('register.index');
Route::get('/register/{slug}', [RegistrationController::class, 'create'])->name('register.create');
Route::post('/register/{slug}', [RegistrationController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('register.store');
Route::get('/register/{slug}/done/{serial}', [RegistrationController::class, 'done'])->name('register.done');

/*
| Auth (single admin account from config/cpd.php).
*/
Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/login', [AuthController::class, 'login']);

/*
| Admin area.
*/
Route::middleware('admin')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/admin', DashboardController::class)->name('dashboard');

    Route::resource('seminars', SeminarController::class);

    // public registration open/close
    Route::post('seminars/{seminar}/registration', [SeminarController::class, 'registration'])
        ->name('seminars.registration');

    // attendees
    Route::post('seminars/{seminar}/attendees', [AttendeeController::class, 'store'])->name('attendees.store');
    Route::post('seminars/{seminar}/import', [AttendeeController::class, 'import'])->name('attendees.import');
    Route::put('attendees/{attendee}', [AttendeeController::class, 'update'])->name('attendees.update');
    Route::delete('attendees/{attendee}', [AttendeeController::class, 'destroy'])->name('attendees.destroy');

    // certificates
    Route::post('seminars/{seminar}/generate', [CertificateController::class, 'generate'])->name('certificates.generate');
    Route::post('attendees/{attendee}/regenerate', [CertificateController::class, 'regenerate'])->name('certificates.regenerate');
    Route::get('attendees/{attendee}/download', [CertificateController::class, 'download'])->name('certificates.download');
    Route::get('seminars/{seminar}/zip', [CertificateController::class, 'zip'])->name('certificates.zip');
    Route::get('seminars/{seminar}/export.sql', [CertificateController::class, 'exportSql'])->name('certificates.sql');
    Route::get('seminars/{seminar}/export.csv', [CertificateController::class, 'exportCsv'])->name('certificates.csv');
    Route::get('seminars/{seminar}/status', [CertificateController::class, 'status'])->name('certificates.status');

    // Reusable email contact lists (CSV / XLSX upload)
    Route::get('contacts', [ContactListController::class, 'index'])->name('contacts.index');
    Route::get('contacts/template', [ContactListController::class, 'template'])->name('contacts.template');
    Route::post('contacts', [ContactListController::class, 'store'])->name('contacts.store');
    Route::get('contacts/{contactList}', [ContactListController::class, 'show'])->name('contacts.show');
    Route::put('contacts/{contactList}', [ContactListController::class, 'update'])->name('contacts.update');
    Route::delete('contacts/{contactList}', [ContactListController::class, 'destroy'])->name('contacts.destroy');
    Route::post('contacts/{contactList}/import', [ContactListController::class, 'import'])->name('contacts.import');
    Route::get('contacts/{contactList}/export', [ContactListController::class, 'export'])->name('contacts.export');
    Route::post('contacts/{contactList}/entries', [ContactListController::class, 'storeContact'])->name('contacts.entries.store');
    Route::put('contacts/{contactList}/entries/{contact}', [ContactListController::class, 'updateContact'])->name('contacts.entries.update');
    Route::delete('contacts/{contactList}/entries/{contact}', [ContactListController::class, 'destroyContact'])->name('contacts.entries.destroy');

    // Email campaigns (AWS SES)
    Route::get('emails', [EmailCampaignController::class, 'index'])->name('emails.index');
    Route::get('emails/create', [EmailCampaignController::class, 'create'])->name('emails.create');
    Route::get('emails/audience', [EmailCampaignController::class, 'audience'])->name('emails.audience');
    Route::post('emails', [EmailCampaignController::class, 'store'])->name('emails.store');
    Route::get('emails/{campaign}/preview', [EmailCampaignController::class, 'preview'])->name('emails.preview');
    Route::get('emails/{campaign}', [EmailCampaignController::class, 'show'])->name('emails.show');
    Route::put('emails/{campaign}', [EmailCampaignController::class, 'update'])->name('emails.update');
    Route::post('emails/{campaign}/send', [EmailCampaignController::class, 'send'])->name('emails.send');
    Route::post('emails/{campaign}/retry', [EmailCampaignController::class, 'retry'])->name('emails.retry');
    Route::post('emails/{campaign}/resume', [EmailCampaignController::class, 'resume'])->name('emails.resume');
    Route::post('emails/{campaign}/test', [EmailCampaignController::class, 'test'])->name('emails.test');
    Route::delete('emails/{campaign}', [EmailCampaignController::class, 'destroy'])->name('emails.destroy');

    // SES account status / sender verification
    Route::get('ses', [SesController::class, 'index'])->name('ses.index');
    Route::post('ses/verify', [SesController::class, 'verify'])->name('ses.verify');
    Route::post('ses/test', [SesController::class, 'test'])->name('ses.test');
});
