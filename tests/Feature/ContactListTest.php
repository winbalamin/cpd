<?php

namespace Tests\Feature;

use App\Models\ContactList;
use App\Models\EmailContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ContactListTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): static
    {
        return $this->withSession(['cpd_admin' => 'admin@cga.local']);
    }

    public function test_a_contact_list_can_be_created(): void
    {
        $this->actingAsAdmin()
            ->post(route('contacts.store'), [
                'name' => '2026 CPD members',
                'description' => 'Monthly CPD notices',
            ])
            ->assertRedirect();

        $list = ContactList::firstOrFail();

        $this->assertSame('2026 CPD members', $list->name);
        $this->assertSame('Monthly CPD notices', $list->description);

        $this->actingAsAdmin()
            ->get(route('contacts.show', $list))
            ->assertOk()
            ->assertSee('2026 CPD members');
    }

    public function test_a_csv_upload_adds_contacts_and_skips_bad_rows(): void
    {
        $list = ContactList::create(['name' => 'Members']);

        $csv = "Email,Name,Phone,Organization\n"
            ."Alice@Example.com,Alice,0912345,CGA\n"
            ."bob@example.com,Bob,,CGA\n"
            ."not-an-email,Bad,,\n"
            ."alice@example.com,Alice Duplicate,,\n";

        $file = UploadedFile::fake()->createWithContent('contacts.csv', $csv);

        $this->actingAsAdmin()
            ->post(route('contacts.import', $list), ['file' => $file])
            ->assertRedirect()
            ->assertSessionHas('status', fn ($status) => str_contains($status, '2 contacts processed')
                && str_contains($status, '2 added')
                && str_contains($status, '1 invalid skipped'));

        $this->assertSame(2, $list->contacts()->count());
        $this->assertSame('alice@example.com', $list->contacts()->where('name', 'Alice')->value('email'));

        $this->assertDatabaseHas('email_contacts', [
            'contact_list_id' => $list->id,
            'email' => 'alice@example.com',
            'name' => 'Alice',
            'phone' => '0912345',
            'organization' => 'CGA',
        ]);
    }

    public function test_reuploading_updates_existing_contacts_without_duplicating(): void
    {
        $list = ContactList::create(['name' => 'Members']);

        $this->actingAsAdmin()->post(route('contacts.import', $list), [
            'file' => UploadedFile::fake()->createWithContent(
                'contacts.csv',
                "Email,Name,Phone\nold@example.com,Old Name,111\n",
            ),
        ]);

        $this->actingAsAdmin()->post(route('contacts.import', $list), [
            'file' => UploadedFile::fake()->createWithContent(
                'contacts.csv',
                "Email,Name,Phone\nold@example.com,New Name,222\nnew@example.com,New Person,333\n",
            ),
        ])->assertSessionHas('status', fn ($status) => str_contains($status, '1 added') && str_contains($status, '1 updated'));

        $this->assertSame(2, $list->contacts()->count());
        $this->assertSame('New Name', $list->contacts()->where('email', 'old@example.com')->value('name'));
        $this->assertSame('222', $list->contacts()->where('email', 'old@example.com')->value('phone'));
    }

    public function test_a_plain_one_column_list_works_without_a_header(): void
    {
        $list = ContactList::create(['name' => 'Members']);

        $this->actingAsAdmin()->post(route('contacts.import', $list), [
            'file' => UploadedFile::fake()->createWithContent(
                'emails.csv',
                "one@example.com\ntwo@example.com\n",
            ),
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $list->contacts()->count());
    }

    public function test_a_contact_can_be_added_edited_and_deleted(): void
    {
        $list = ContactList::create(['name' => 'Members']);

        $this->actingAsAdmin()
            ->post(route('contacts.entries.store', $list), [
                'email' => 'Person@Example.com',
                'name' => 'Person One',
            ])
            ->assertRedirect();

        $contact = EmailContact::firstOrFail();
        $this->assertSame('person@example.com', $contact->email);

        $this->actingAsAdmin()
            ->put(route('contacts.entries.update', [$list, $contact]), [
                'email' => 'person@example.com',
                'name' => 'Person Updated',
                'phone' => '0999',
            ])
            ->assertRedirect();

        $this->assertSame('Person Updated', $contact->fresh()->name);

        $this->actingAsAdmin()
            ->delete(route('contacts.entries.destroy', [$list, $contact]))
            ->assertRedirect();

        $this->assertSame(0, $list->contacts()->count());
    }

    public function test_contacts_cannot_be_duplicated_inside_the_same_list(): void
    {
        $list = ContactList::create(['name' => 'Members']);
        $list->contacts()->create(['email' => 'duplicate@example.com']);

        $this->actingAsAdmin()
            ->post(route('contacts.entries.store', $list), ['email' => 'DUPLICATE@example.com'])
            ->assertSessionHasErrors('email');

        $this->assertSame(1, $list->contacts()->count());
    }

    public function test_the_csv_template_downloads(): void
    {
        $this->actingAsAdmin()
            ->get(route('contacts.template'))
            ->assertOk()
            ->assertSee('Email,Name,Phone,Organization');
    }
}
