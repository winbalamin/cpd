<?php

namespace Tests\Feature;

use App\Jobs\GenerateCertificate;
use App\Models\Seminar;
use App\Models\Template;
use Database\Seeders\TemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CertificateLookupTest extends TestCase
{
    use RefreshDatabase;

    private function seminar(): Seminar
    {
        $this->seed(TemplateSeeder::class);

        return Seminar::create([
            'template_id'    => Template::where('slug', 'letter-double')->value('id'),
            'code'           => '202612',
            'month_label'    => '2026-DEC',
            'event_date'     => '2026-12-13',
            'time_text'      => '8:30 AM - 12:30 PM',
            'cpd_hours_text' => '4 Hours',
            'status'         => 'active',
        ]);
    }

    private function issuedAttendee(Seminar $seminar, array $overrides = []): void
    {
        $path = storage_path('app/certificates/202612/cpd_202612_001.pdf');

        $seminar->attendees()->create(array_merge([
            'serial'           => '202612001',
            'name'             => 'DAW ME ME THAN',
            'nrc'              => '10/KaHtaNa(N)028903',
            'pa'               => '398',
            'email'            => 'memethan@example.com',
            'status'           => 'issued',
            'certificate_path' => $path,
            'issued_at'        => now(),
        ], $overrides));

        if (! file_exists($path)) {
            file_put_contents($path, '%PDF-1.4 test');
        }
    }

    public function test_lookup_page_loads(): void
    {
        $this->get('/certificates')
            ->assertOk()
            ->assertSee('CPD Certificate Download');
    }

    public function test_search_finds_by_name(): void
    {
        $this->issuedAttendee($this->seminar());

        $this->post('/certificates', ['q' => 'Me Me Than'])
            ->assertOk()
            ->assertSee('DAW ME ME THAN')
            ->assertSee('Download PDF');
    }

    public function test_search_finds_by_nrc_with_or_without_separators(): void
    {
        $this->issuedAttendee($this->seminar());

        foreach (['10/KaHtaNa(N)028903', '10KaHtaNaN028903', '10 kahtana n 028903'] as $q) {
            $this->post('/certificates', ['q' => $q])
                ->assertOk()
                ->assertSee('DAW ME ME THAN');
        }
    }

    public function test_search_finds_by_pa(): void
    {
        $this->issuedAttendee($this->seminar());

        $this->post('/certificates', ['q' => 'PAPP-398'])
            ->assertOk()
            ->assertSee('DAW ME ME THAN');

        $this->post('/certificates', ['q' => '398'])
            ->assertOk()
            ->assertSee('DAW ME ME THAN');
    }

    public function test_search_finds_by_email(): void
    {
        $this->issuedAttendee($this->seminar());

        $this->post('/certificates', ['q' => 'memethan@example.com'])
            ->assertOk()
            ->assertSee('DAW ME ME THAN');
    }

    public function test_unissued_is_not_listed(): void
    {
        $seminar = $this->seminar();
        $seminar->attendees()->create([
            'serial' => '202612001',
            'name'   => 'DAW ME ME THAN',
            'nrc'    => '10/KaHtaNa(N)028903',
            'pa'     => '398',
            'status' => 'pending',
        ]);

        $this->post('/certificates', ['q' => 'Me Me Than'])
            ->assertOk()
            ->assertDontSee('DAW ME ME THAN');
    }

    public function test_signed_download_serves_pdf(): void
    {
        $this->issuedAttendee($this->seminar());

        $search = $this->post('/certificates', ['q' => 'Me Me Than'])->assertOk();
        $url = $this->extractDownloadUrl($search);

        $this->get($url)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    /**
     * Pruned PDFs are rebuilt on the fly, and the fresh path is saved back.
     */
    public function test_deleted_pdf_is_rendered_on_demand(): void
    {
        if (! file_exists(config('cpd.renderer'))) {
            $this->markTestSkipped('Rust renderer not built.');
        }

        $this->issuedAttendee($this->seminar());
        $attendee = \App\Models\Attendee::first();

        // Simulate cpd:prune-pdfs having removed the cached file.
        @unlink($attendee->certificate_path);
        $attendee->update(['certificate_path' => null]);

        $search = $this->post('/certificates', ['q' => 'Me Me Than'])->assertOk();
        $this->get($this->extractDownloadUrl($search))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $fresh = $attendee->fresh();
        $this->assertNotNull($fresh->certificate_path);
        $this->assertFileExists($fresh->certificate_path);

        @unlink($fresh->certificate_path);
    }

    /**
     * An issued row is still listed even when its file is missing.
     */
    public function test_issued_row_without_file_still_offers_download(): void
    {
        $this->issuedAttendee($this->seminar());
        \App\Models\Attendee::first()->update(['certificate_path' => null]);

        $this->post('/certificates', ['q' => 'Me Me Than'])
            ->assertOk()
            ->assertSee('DAW ME ME THAN')
            ->assertSee('Download PDF')
            ->assertDontSee('Not ready yet');
    }

    public function test_unsigned_download_is_rejected(): void
    {
        $this->issuedAttendee($this->seminar());
        $id = \App\Models\Attendee::first()->id;

        $this->get("/certificates/{$id}/download")->assertForbidden();
    }

    public function test_tampered_signature_is_rejected(): void
    {
        $this->issuedAttendee($this->seminar());
        $id = \App\Models\Attendee::first()->id;

        $this->get("/certificates/{$id}/download?expires=1234567890&signature=abc")
            ->assertForbidden();
    }

    public function test_short_query_is_rejected(): void
    {
        $this->post('/certificates', ['q' => 'x'])
            ->assertOk()
            ->assertSee('Please type at least two characters');
    }

    public function test_empty_results_page_is_helpful(): void
    {
        $this->issuedAttendee($this->seminar());

        $this->post('/certificates', ['q' => 'No Such Person'])
            ->assertOk()
            ->assertSee('No certificate found');
    }

    private function extractDownloadUrl($response): string
    {
        $html = $response->getContent();
        preg_match('~/certificates/\d+/download\?[^"\'#>]+~', $html, $m);

        $this->assertNotEmpty($m, 'No signed download link in response');

        return str_replace('&amp;', '&', $m[0]);
    }
}
