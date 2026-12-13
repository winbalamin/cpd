<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Seminar;
use App\Models\Template;
use Database\Seeders\TemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function seminar(array $attrs = []): Seminar
    {
        $this->seed(TemplateSeeder::class);

        $seminar = Seminar::create([
            'template_id'       => Template::where('slug', 'letter-double')->value('id'),
            'code'              => '202612',
            'slug'              => '2026-dec',
            'month_label'       => '2026-DEC',
            'event_date'        => '2026-12-13',
            'time_text'         => 'From 8:30 AM to 12:30 PM',
            'cpd_hours_text'    => '4 Hours',
            'status'            => 'active',
            'registration_open' => true,
            ...$attrs,
        ]);

        $seminar->entries()->create(['position' => 0, 'title' => 'IFRS For SME Part-2', 'speaker' => 'U Moe Kyaw']);

        return $seminar;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title'          => 'Daw',
            'name'           => 'Thiri Aung',
            'nrc_state'      => 12,
            'nrc_township'   => 'MaYaKa',
            'nrc_type'       => 'N',
            'nrc_number'     => '123456',
            'phone'          => '09-777000111',
            'email'          => 'thiri@example.com',
            'pa'             => '1501',
            'transaction_id' => 'KBZ-8891',
        ], $overrides);
    }

    public function test_the_form_loads_for_an_open_seminar(): void
    {
        $this->seminar();

        $this->get('/register/2026-dec')
            ->assertOk()
            ->assertSee('CGA Registration')
            ->assertSee('MaYaKa', false);   // township list is embedded for the dropdown
    }

    public function test_a_public_registration_creates_a_pending_attendee_with_a_serial(): void
    {
        $this->seminar();

        $this->post('/register/2026-dec', $this->payload())
            ->assertRedirect('/register/2026-dec/done/202612001');

        $attendee = Attendee::firstOrFail();

        $this->assertSame('202612001', $attendee->serial);
        $this->assertSame('DAW THIRI AUNG', $attendee->name);
        $this->assertSame('12/MaYaKa(N)123456', $attendee->nrc);
        $this->assertSame('public', $attendee->source);
        $this->assertSame('pending', $attendee->status);
        $this->assertSame('09-777000111', $attendee->phone);
        $this->assertSame('KBZ-8891', $attendee->transaction_id);
    }

    public function test_closed_registration_is_refused(): void
    {
        $this->seminar(['registration_open' => false]);

        $this->get('/register/2026-dec')->assertOk()->assertSee('not open for registration');

        $this->post('/register/2026-dec', $this->payload())
            ->assertSessionHasErrors('registration');

        $this->assertSame(0, Attendee::count());
    }

    public function test_a_past_closing_date_closes_the_form(): void
    {
        $this->seminar(['registration_closes_at' => now()->subDay()]);

        $this->get('/register/2026-dec')->assertSee('Registration closed on');
        $this->assertSame(0, Attendee::count());
    }

    public function test_capacity_stops_further_registrations(): void
    {
        $seminar = $this->seminar(['capacity' => 1]);
        $seminar->attendees()->create([
            'serial' => '202612001', 'name' => 'FIRST', 'nrc' => '12/MaYaKa(N)000001',
        ]);

        $this->get('/register/2026-dec')->assertSee('This seminar is full.');

        $this->post('/register/2026-dec', $this->payload())
            ->assertSessionHasErrors('registration');

        $this->assertSame(1, Attendee::count());
    }

    public function test_the_same_nrc_cannot_register_twice(): void
    {
        $this->seminar();

        $this->post('/register/2026-dec', $this->payload());
        $this->post('/register/2026-dec', $this->payload(['name' => 'Someone Else']))
            ->assertSessionHasErrors('nrc_number');

        $this->assertSame(1, Attendee::count());
    }

    public function test_the_township_must_belong_to_the_selected_state(): void
    {
        $this->seminar();

        $this->post('/register/2026-dec', $this->payload(['nrc_state' => 3]))
            ->assertSessionHasErrors('nrc_township');

        $this->assertSame(0, Attendee::count());
    }

    public function test_admin_can_open_and_close_registration(): void
    {
        $seminar = $this->seminar(['registration_open' => false, 'slug' => null]);

        $this->actingAsAdmin()
            ->post("/seminars/{$seminar->id}/registration", ['open' => 1])
            ->assertRedirect();

        $seminar->refresh();
        $this->assertTrue($seminar->registration_open);
        $this->assertSame('2026-dec', $seminar->slug);

        $this->actingAsAdmin()
            ->post("/seminars/{$seminar->id}/registration", ['open' => 0])
            ->assertRedirect();

        $this->assertFalse($seminar->refresh()->registration_open);
    }

    private function actingAsAdmin(): self
    {
        $this->withSession(['cpd_admin' => config('cpd.admin.email')]);

        return $this;
    }
}
