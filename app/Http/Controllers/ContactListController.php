<?php

namespace App\Http\Controllers;

use App\Models\ContactList;
use App\Models\EmailContact;
use App\Services\ContactListImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class ContactListController extends Controller
{
    public function index(): View
    {
        return view('contacts.index', [
            'lists' => ContactList::withCount('contacts')->orderBy('name')->get(),
            'total' => EmailContact::count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:contact_lists,name'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $list = ContactList::create($data);

        return redirect()
            ->route('contacts.show', $list)
            ->with('status', 'Contact list created — upload a CSV/XLSX file or add contacts one by one.');
    }

    public function show(Request $request, ContactList $contactList): View
    {
        $contacts = $contactList->contacts()
            ->when($request->get('q'), function ($query, $term) {
                $query->where(function ($inner) use ($term) {
                    $inner->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->orWhere('organization', 'like', "%{$term}%");
                });
            })
            ->orderBy('email')
            ->paginate(50)
            ->withQueryString();

        return view('contacts.show', [
            'list' => $contactList,
            'contacts' => $contacts,
            'total' => $contactList->contacts()->count(),
        ]);
    }

    public function update(Request $request, ContactList $contactList): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('contact_lists', 'name')->ignore($contactList->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $contactList->update($data);

        return back()->with('status', 'List details updated.');
    }

    public function destroy(ContactList $contactList): RedirectResponse
    {
        $contactList->delete();

        return redirect()->route('contacts.index')->with('status', 'Contact list deleted.');
    }

    public function import(Request $request, ContactList $contactList, ContactListImporter $importer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:csv,txt,xlsx'],
        ]);

        try {
            $file = $request->file('file');
            $summary = $importer->import(
                $contactList,
                $file->getRealPath(),
                $file->getClientOriginalExtension(),
            );
        } catch (Throwable $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $message = "{$summary['imported']} contacts processed — {$summary['added']} added, {$summary['updated']} updated";

        if ($summary['invalid'] > 0) {
            $message .= ", {$summary['invalid']} invalid skipped";
        }

        $contactList->touch();

        return back()->with('status', $message.'.');
    }

    public function storeContact(Request $request, ContactList $contactList): RedirectResponse
    {
        $contactList->contacts()->create($this->validatedContact($request, $contactList));
        $contactList->touch();

        return back()->with('status', 'Contact added.');
    }

    public function updateContact(Request $request, ContactList $contactList, EmailContact $contact): RedirectResponse
    {
        abort_unless($contact->contact_list_id === $contactList->id, 404);

        $contact->update($this->validatedContact($request, $contactList, $contact->id));
        $contactList->touch();

        return back()->with('status', 'Contact updated.');
    }

    public function destroyContact(ContactList $contactList, EmailContact $contact): RedirectResponse
    {
        abort_unless($contact->contact_list_id === $contactList->id, 404);

        $contact->delete();
        $contactList->touch();

        return back()->with('status', 'Contact removed.');
    }

    public function export(ContactList $contactList): Response
    {
        $lines = ['Email,Name,Phone,Organization'];

        $quote = fn ($value) => '"'.str_replace('"', '""', (string) $value).'"';

        foreach ($contactList->contacts()->orderBy('email')->get() as $contact) {
            $lines[] = implode(',', [
                $quote($contact->email),
                $quote($contact->name),
                $quote($contact->phone),
                $quote($contact->organization),
            ]);
        }

        $name = Str::slug($contactList->name) ?: 'contacts';

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"contacts-{$name}.csv\"",
        ]);
    }

    public function template(): Response
    {
        $csv = "Email,Name,Phone,Organization\n"
            ."daw.me@example.com,DAW ME ME THAN,+959123456789,CGA\n"
            ."u.aung@example.com,U AUNG AUNG,,CGA\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="contact-list-template.csv"',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedContact(Request $request, ContactList $contactList, ?int $ignoreId = null): array
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        return $request->validate([
            'email' => [
                'required',
                'email',
                'max:190',
                Rule::unique('email_contacts', 'email')
                    ->where(fn ($query) => $query->where('contact_list_id', $contactList->id))
                    ->ignore($ignoreId),
            ],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'organization' => ['nullable', 'string', 'max:160'],
        ]);
    }
}
