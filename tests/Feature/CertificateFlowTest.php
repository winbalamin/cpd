<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Seminar;
use App\Models\Template;
use App\Services\CertificateLayout;
use App\Services\SerialAllocator;
use Database\Seeders\TemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateFlowTest extends TestCase
{
    use RefreshDatabase;

    private function seminar(array $attrs = []): Seminar
    {
        $this->seed(TemplateSeeder::class);

        $seminar = Seminar::create([
            'template_id'    => Template::where('slug', 'letter-double')->value('id'),
            'code'           => '202612',
            'month_label'    => '2026-DEC',
            'event_date'     => '2026-12-13',
            'time_text'      => 'From 8:30 AM to 12:30 PM',
            'cpd_hours_text' => '4 Hours',
            'status'         => 'active',
            ...$attrs,
        ]);

        $seminar->entries()->create(['position' => 0, 'title' => 'IFRS For SME Part-2', 'speaker' => 'U Moe Kyaw']);
        $seminar->entries()->create(['position' => 1, 'title' => 'Geopolitics', 'speaker' => 'Dr. Maung Aung']);

        return $seminar;
    }

    public function test_serials_are_sequential_and_restart_per_seminar(): void
    {
        $seminar = $this->seminar();
        $serials = app(SerialAllocator::class);

        $this->assertSame('202612001', $serials->next($seminar));
        $seminar->attendees()->create([
            'serial' => '202612001', 'name' => 'DAW ME ME THAN', 'nrc' => '10/KaHtaNa(N)028903',
        ]);

        $this->assertSame('202612002', $serials->next($seminar));
    }

    public function test_layout_covers_the_station_values_and_places_entries(): void
    {
        $seminar = $this->seminar();
        $attendee = $seminar->attendees()->create([
            'serial' => '202612001',
            'name'   => 'DAW ME ME THAN',
            'nrc'    => '10/KaHtaNa(N)028903',
            'pa'     => '398',
        ]);

        $fields = app(CertificateLayout::class)->fields($seminar, $attendee->fresh('seminar'));

        // serial, name, pa, nrc, 4 entry rows, time, hours, date
        $this->assertCount(11, $fields);

        foreach ($fields as $field) {
            $this->assertArrayHasKey('cover', $field, 'every field must blank its station value');
            $this->assertSame(4, count($field['cover']));
        }

        // Title/Speaker pairs land on the four station rows, in order.
        $this->assertSame('IFRS For SME Part-2', $fields[4]['text']);
        $this->assertSame('U Moe Kyaw', $fields[5]['text']);
        $this->assertSame('Geopolitics', $fields[6]['text']);
        $this->assertSame('Dr. Maung Aung', $fields[7]['text']);

        $this->assertSame('13 December 2026', $fields[10]['text']);
    }

    public function test_extra_entries_spill_below_the_last_station_row(): void
    {
        $seminar = $this->seminar();
        $seminar->entries()->create(['position' => 2, 'title' => 'Third topic', 'speaker' => 'Third speaker']);

        $attendee = $seminar->attendees()->create([
            'serial' => '202612001', 'name' => 'DAW ME ME THAN', 'nrc' => '10/KaHtaNa(N)028903',
        ]);

        $fields = app(CertificateLayout::class)->fields($seminar, $attendee->fresh('seminar'));

        // 4 station rows at 431.4 / 454.6 / 475.0 / 498.1, then pitch 23.2.
        $this->assertEqualsWithDelta(498.1 + 23.2, $fields[8]['y'], 0.001);
        $this->assertEqualsWithDelta(498.1 + 46.4, $fields[9]['y'], 0.001);
    }

    public function test_verification_page_finds_an_issued_certificate(): void
    {
        $seminar = $this->seminar();
        $seminar->attendees()->create([
            'serial' => '202612001',
            'name'   => 'DAW ME ME THAN',
            'nrc'    => '10/KaHtaNa(N)028903',
            'status' => 'issued',
        ]);

        $this->post('/verify', ['serial' => '202612001'])
            ->assertOk()
            ->assertSee('DAW ME ME THAN');
    }

    public function test_admin_pages_require_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/seminars')->assertRedirect('/login');
    }

    public function test_root_redirects_to_registration(): void
    {
        $this->get('/')->assertRedirect('/register');
    }

    public function test_renderer_writes_a_pdf(): void
    {
        if (! file_exists(config('cpd.renderer'))) {
            $this->markTestSkipped('Rust renderer not built (cd renderer && cargo build --release).');
        }

        // Never write into the real certificate folder — this test would
        // otherwise overwrite/delete a live PDF.
        $disk = storage_path('app/testing-certificates');
        config(['cpd.disk_path' => $disk]);

        $seminar = $this->seminar();
        $attendee = $seminar->attendees()->create([
            'serial' => '202612001',
            'name'   => 'DAW ME ME THAN',
            'nrc'    => '10/KaHtaNa(N)028903',
            'pa'     => '398',
        ]);

        $path = app(\App\Services\CertificateRenderer::class)->render($attendee->fresh('seminar'));

        $this->assertFileExists($path);
        $this->assertGreaterThan(100_000, filesize($path), 'station artwork should be embedded');
        $this->assertStringStartsWith('%PDF', file_get_contents($path, length: 4));

        \Illuminate\Support\Facades\File::deleteDirectory($disk);
    }
}
