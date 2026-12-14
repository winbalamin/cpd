@extends('layouts.app')

@section('title', $list->name)

@section('content')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <a href="{{ route('contacts.index') }}" class="text-xs text-slate-500 hover:text-slate-800">← Email contacts</a>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $list->name }}</h1>
        <p class="mt-1 text-sm text-slate-500">
            {{ number_format($total) }} contact(s)
            @if ($list->description) &middot; {{ $list->description }} @endif
        </p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('contacts.export', $list) }}"
           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
            Export CSV
        </a>
        <a href="{{ route('emails.create', ['scope' => 'contacts', 'list' => $list->id]) }}"
           class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
            Email this list
        </a>
    </div>
</div>

<div class="mt-6 grid items-start gap-6 lg:grid-cols-3">
    <div class="space-y-4">
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Upload list</h2>
            <form method="POST" action="{{ route('contacts.import', $list) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                @csrf
                <input type="file" name="file" accept=".csv,.txt,.xlsx" required
                       class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-xs file:text-white">
                @error('file')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                <button class="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    Import file
                </button>
            </form>
            <p class="mt-2 text-xs text-slate-500">
                CSV or XLSX with an <span class="font-mono">Email</span> header. Name, Phone and Organization are optional.
                Re-uploading updates matching addresses.
            </p>
            <a href="{{ route('contacts.template') }}" class="mt-2 inline-block text-xs text-slate-600 underline hover:text-slate-900">
                Download CSV template
            </a>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Add one contact</h2>
            <form method="POST" action="{{ route('contacts.entries.store', $list) }}" class="mt-3 space-y-2">
                @csrf
                <input name="name" placeholder="Name (optional)" maxlength="120"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <input name="email" type="email" placeholder="email@example.com" required
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <input name="phone" placeholder="Phone (optional)" maxlength="40"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <input name="organization" placeholder="Organization (optional)" maxlength="160"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <button class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                    Add contact
                </button>
            </form>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <details>
                <summary class="cursor-pointer text-xs font-medium uppercase tracking-wide text-slate-500">List settings</summary>
                <form method="POST" action="{{ route('contacts.update', $list) }}" class="mt-3 space-y-2">
                    @csrf
                    @method('PUT')
                    <input name="name" required maxlength="120" value="{{ $list->name }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <input name="description" maxlength="255" value="{{ $list->description }}" placeholder="Description"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <button class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                        Save details
                    </button>
                </form>

                <form method="POST" action="{{ route('contacts.destroy', $list) }}" class="mt-4 border-t border-slate-100 pt-4"
                      onsubmit="return confirm('Delete the list “{{ $list->name }}” and all {{ $total }} contacts?')">
                    @csrf
                    @method('DELETE')
                    <button class="text-xs text-rose-600 hover:text-rose-800">Delete this list</button>
                </form>
            </details>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white lg:col-span-2">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Contacts</h2>
            <form method="GET" class="flex gap-2">
                <input name="q" value="{{ request('q') }}" placeholder="Search name, email, phone"
                       class="w-64 rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                <button class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">Search</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Contact</th>
                    <th class="px-4 py-3">Phone</th>
                    <th class="px-4 py-3">Organization</th>
                    <th class="px-4 py-3">Added</th>
                    <th class="px-4 py-3"></th>
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse ($contacts as $contact)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <div class="font-medium text-slate-900">{{ $contact->name ?: '—' }}</div>
                            <div class="text-xs text-slate-500">{{ $contact->email }}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ $contact->phone ?: '—' }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $contact->organization ?: '—' }}</td>
                        <td class="px-4 py-3 text-slate-500">{{ $contact->created_at->format('d M Y') }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center justify-end gap-3 text-xs">
                                <button type="button" onclick="toggleContactEdit({{ $contact->id }})"
                                        class="text-slate-600 hover:text-slate-900">Edit</button>
                                <form method="POST" action="{{ route('contacts.entries.destroy', [$list, $contact]) }}"
                                      onsubmit="return confirm('Remove {{ $contact->email }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-rose-600 hover:text-rose-800">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <tr id="edit-contact-{{ $contact->id }}" class="hidden bg-slate-50">
                        <td colspan="5" class="px-4 py-4">
                            <form method="POST" action="{{ route('contacts.entries.update', [$list, $contact]) }}"
                                  class="grid gap-3 md:grid-cols-5">
                                @csrf
                                @method('PUT')
                                <input name="name" value="{{ $contact->name }}" placeholder="Name"
                                       class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                                <input name="email" type="email" value="{{ $contact->email }}" required
                                       class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                                <input name="phone" value="{{ $contact->phone }}" placeholder="Phone"
                                       class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                                <input name="organization" value="{{ $contact->organization }}" placeholder="Organization"
                                       class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                                <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm text-white hover:bg-slate-800">
                                    Save contact
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-12 text-center text-slate-500">
                            {{ request('q') ? 'No contacts match this search.' : 'No contacts yet — upload a CSV/XLSX file or add one.' }}
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($contacts->hasPages())
            <div class="border-t border-slate-200 px-4 py-3">{{ $contacts->links() }}</div>
        @endif
    </div>
</div>

<script>
    function toggleContactEdit(id) {
        document.getElementById('edit-contact-' + id).classList.toggle('hidden');
    }
</script>
@endsection
