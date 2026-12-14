@extends('layouts.app')

@section('title', 'Email contacts')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Email contacts</h1>
        <p class="mt-1 text-sm text-slate-500">
            Reusable mailing lists for CPD announcements — upload CSV or XLSX files once, then pick the list in a campaign.
        </p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('contacts.template') }}"
           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
            CSV template
        </a>
        <a href="{{ route('emails.index') }}"
           class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
            Email campaigns
        </a>
    </div>
</div>

<div class="mt-6 grid items-start gap-6 lg:grid-cols-3">
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white lg:col-span-2">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Contact lists</h2>
            <span class="text-xs text-slate-500">{{ number_format($total) }} contacts across {{ $lists->count() }} lists</span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">List</th>
                    <th class="px-4 py-3 text-right">Contacts</th>
                    <th class="px-4 py-3">Updated</th>
                    <th class="px-4 py-3"></th>
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse ($lists as $list)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('contacts.show', $list) }}" class="font-medium text-slate-900 hover:underline">
                                {{ $list->name }}
                            </a>
                            @if ($list->description)
                                <div class="text-xs text-slate-500">{{ $list->description }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right text-slate-700">{{ number_format($list->contacts_count) }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $list->updated_at->format('d M Y') }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center justify-end gap-3 text-xs">
                                <a href="{{ route('contacts.show', $list) }}" class="text-slate-600 hover:text-slate-900">Open</a>
                                <a href="{{ route('contacts.export', $list) }}" class="text-slate-600 hover:text-slate-900">Export</a>
                                <form method="POST" action="{{ route('contacts.destroy', $list) }}"
                                      onsubmit="return confirm('Delete the list “{{ $list->name }}” and all of its contacts?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-rose-600 hover:text-rose-800">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-12 text-center text-slate-500">
                            No contact lists yet — create one on the right, then upload a CSV/XLSX file.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="space-y-4">
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">New contact list</h2>
            <form method="POST" action="{{ route('contacts.store') }}" class="mt-3 space-y-2">
                @csrf
                <input name="name" required maxlength="120" placeholder="e.g. 2026 CPD members"
                       value="{{ old('name') }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @error('name')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror

                <input name="description" maxlength="255" placeholder="Optional description"
                       value="{{ old('description') }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @error('description')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror

                <button class="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    Create list
                </button>
            </form>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">File format</h2>
            <p class="mt-3">CSV or XLSX with a header row:</p>
            <pre class="mt-2 rounded-lg bg-slate-50 p-3 font-mono text-xs">Email,Name,Phone,Organization
daw.me@example.com,DAW ME ME THAN,,CGA</pre>
            <ul class="mt-3 list-inside list-disc space-y-1 text-xs text-slate-500">
                <li>Only <span class="font-mono">Email</span> is required; the other columns are optional.</li>
                <li>Duplicate addresses are merged; re-uploading updates existing contacts.</li>
                <li>Invalid addresses are skipped and counted in the import summary.</li>
                <li>Lists are reusable in any campaign via <em>A saved contact list</em>.</li>
            </ul>
        </div>
    </div>
</div>
@endsection
