@extends('layouts.app')

@section('title', 'Seminar ' . $seminar->code)

@section('content')
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <div class="flex items-center gap-3">
            <h1 class="font-mono text-2xl font-semibold text-slate-900">{{ $seminar->code }}</h1>
            <span class="rounded-full px-2 py-0.5 text-xs
                @class([
                    'bg-slate-100 text-slate-700' => $seminar->status === 'draft',
                    'bg-emerald-50 text-emerald-700' => $seminar->status === 'active',
                    'bg-amber-50 text-amber-700' => $seminar->status === 'closed',
                ])">{{ $seminar->status }}</span>
        </div>
        <p class="mt-1 text-sm text-slate-500">
            {{ $seminar->event_date->format('d F Y') }} · {{ $seminar->time_text }} · {{ $seminar->cpd_hours_text }}
        </p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('seminars.edit', $seminar) }}"
           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">Edit</a>
        <a href="{{ route('certificates.zip', $seminar) }}"
           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">Download ZIP</a>
        <a href="{{ route('certificates.sql', $seminar) }}"
           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">Export SQL</a>
        <a href="{{ route('certificates.csv', $seminar) }}"
           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">Export CSV</a>
        <a href="{{ route('emails.create', ['seminar' => $seminar->id, 'scope' => 'issued']) }}"
           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">Email attendees</a>
        <form method="POST" action="{{ route('certificates.generate', $seminar) }}">
            @csrf
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                Generate ({{ $counts['pending'] + $counts['failed'] }})
            </button>
        </form>
        <form method="POST" action="{{ route('certificates.generate', $seminar) }}"
              onsubmit="return confirm('Re-render every certificate, including issued ones?')">
            @csrf
            <input type="hidden" name="force" value="1">
            <button class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                Re-issue all
            </button>
        </form>
    </div>
</div>

<div class="mt-6 grid items-start gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2 rounded-xl border border-slate-200 bg-white p-6">
        <h2 class="text-xs uppercase tracking-wide text-slate-500">Printed on the certificate</h2>
        <dl class="mt-3 space-y-3 text-sm">
            @foreach ($seminar->entries as $entry)
                <div class="grid grid-cols-3 gap-2">
                    <dt class="text-slate-500">Title</dt>
                    <dd class="col-span-2 font-medium text-slate-900">{{ $entry->title }}</dd>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <dt class="text-slate-500">Speaker</dt>
                    <dd class="col-span-2 text-slate-800">{{ $entry->speaker }}</dd>
                </div>
            @endforeach
            <div class="grid grid-cols-3 gap-2 border-t border-slate-100 pt-3">
                <dt class="text-slate-500">Time</dt>
                <dd class="col-span-2 text-slate-800">{{ $seminar->time_text }}</dd>
            </div>
            <div class="grid grid-cols-3 gap-2">
                <dt class="text-slate-500">CPD hours</dt>
                <dd class="col-span-2 text-slate-800">{{ $seminar->cpd_hours_text }}</dd>
            </div>
            <div class="grid grid-cols-3 gap-2">
                <dt class="text-slate-500">Date</dt>
                <dd class="col-span-2 text-slate-800">{{ $seminar->certificateDate() }}</dd>
            </div>
        </dl>
    </div>

    <div class="space-y-4">
        @php($blocked = $seminar->registrationBlockedReason())
        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <div class="flex items-center justify-between">
                <h2 class="text-xs uppercase tracking-wide text-slate-500">Public registration</h2>
                @if ($seminar->acceptsRegistrations())
                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">open</span>
                @else
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">closed</span>
                @endif
            </div>

            @if ($seminar->slug)
                <div class="mt-3 flex items-center gap-2">
                    <input readonly value="{{ $seminar->registrationUrl() }}"
                           onclick="this.select()"
                           class="w-full rounded-lg border border-slate-200 bg-slate-50 px-2 py-1.5 font-mono text-xs text-slate-600">
                    <a href="{{ $seminar->registrationUrl() }}" target="_blank"
                       class="shrink-0 text-xs text-slate-600 underline hover:text-slate-900">open</a>
                </div>
            @else
                <p class="mt-3 text-xs text-slate-500">No link yet — it is created the first time you open registration.</p>
            @endif

            @if ($blocked)
                <p class="mt-2 text-xs text-slate-500">{{ $blocked }}</p>
            @endif

            @if ($seminar->capacity)
                <p class="mt-2 text-xs text-slate-500">
                    {{ $counts['total'] }} / {{ $seminar->capacity }} seats used
                </p>
            @endif

            <form method="POST" action="{{ route('seminars.registration', $seminar) }}" class="mt-3">
                @csrf
                <input type="hidden" name="open" value="{{ $seminar->registration_open ? 0 : 1 }}">
                <button class="w-full rounded-lg px-3 py-1.5 text-xs font-medium
                    {{ $seminar->registration_open ? 'border border-slate-300 text-slate-700 hover:bg-slate-50' : 'bg-emerald-600 text-white hover:bg-emerald-700' }}">
                    {{ $seminar->registration_open ? 'Close registration' : 'Open registration' }}
                </button>
            </form>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Progress</h2>
            <div class="mt-3 grid grid-cols-2 gap-3 text-sm">
                <div><div class="text-slate-500">Total</div><div class="text-lg font-semibold">{{ $counts['total'] }}</div></div>
                <div><div class="text-slate-500">Issued</div><div class="text-lg font-semibold text-emerald-600">{{ $counts['issued'] }}</div></div>
                <div><div class="text-slate-500">Pending</div><div class="text-lg font-semibold text-amber-600">{{ $counts['pending'] }}</div></div>
                <div><div class="text-slate-500">Failed</div><div class="text-lg font-semibold text-rose-600">{{ $counts['failed'] }}</div></div>
            </div>
            <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3 text-sm">
                <span class="text-slate-500">Registered online</span>
                <a href="{{ route('seminars.show', ['seminar' => $seminar, 'source' => 'public']) }}"
                   class="font-semibold text-slate-900 hover:underline">{{ $counts['public'] }}</a>
            </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Import attendee list (.xlsx)</h2>
            <form method="POST" action="{{ route('attendees.import', $seminar) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                @csrf
                <input type="file" name="file" accept=".xlsx,.xls" required
                       class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-xs file:text-white">
                <p class="text-xs text-slate-500">Columns: Name, NRC, PA, Email.</p>
                <button class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50">
                    Import
                </button>
            </form>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5">
            <h2 class="text-xs uppercase tracking-wide text-slate-500">Add one attendee</h2>
            <form method="POST" action="{{ route('attendees.store', $seminar) }}" class="mt-3 space-y-2">
                @csrf
                <input name="name" placeholder="DAW EXAMPLE" required
                       class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                <input name="nrc" placeholder="12/YaKaNa(N)000000" required
                       class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                <div class="flex gap-2">
                    <input name="pa" placeholder="PA"
                           class="w-24 rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                    <input name="email" type="email" placeholder="email"
                           class="flex-1 rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                </div>
                <button class="w-full rounded-lg bg-slate-900 px-3 py-1.5 text-xs text-white hover:bg-slate-800">
                    Add &amp; assign next serial
                </button>
            </form>
        </div>
    </div>
</div>

<div class="mt-8 rounded-xl border border-slate-200 bg-white">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
        <h2 class="text-sm font-semibold text-slate-900">Attendees</h2>
        <form method="GET" class="flex gap-2">
            <input name="q" value="{{ request('q') }}" placeholder="Search name, serial, NRC"
                   class="w-64 rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
            <select name="status" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                <option value="">All</option>
                @foreach (['pending', 'issued', 'failed'] as $s)
                    <option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>
                @endforeach
            </select>
            <button class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50">Filter</button>
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <tr>
                <th class="px-4 py-3">Serial</th>
                <th class="px-4 py-3">Name</th>
                <th class="px-4 py-3">NRC</th>
                <th class="px-4 py-3">PA</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3"></th>
            </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            @forelse ($attendees as $attendee)
                <tr class="align-top hover:bg-slate-50">
                    <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ $attendee->serial }}</td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <span class="font-medium text-slate-900">{{ $attendee->name }}</span>
                            @if ($attendee->isSelfRegistered())
                                <span class="rounded-full bg-blue-50 px-1.5 py-0.5 text-[10px] uppercase tracking-wide text-blue-700">online</span>
                            @endif
                        </div>
                        <div class="text-xs text-slate-500">{{ $attendee->email }}</div>
                        @if ($attendee->phone)
                            <div class="text-xs text-slate-500">{{ $attendee->phone }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-slate-700">{{ $attendee->nrc }}</td>
                    <td class="px-4 py-3 text-slate-700">{{ $attendee->pa ?: '—' }}</td>
                    <td class="px-4 py-3">
                        <span class="rounded-full px-2 py-0.5 text-xs
                            @class([
                                'bg-amber-50 text-amber-700' => $attendee->status === 'pending',
                                'bg-emerald-50 text-emerald-700' => $attendee->status === 'issued',
                                'bg-rose-50 text-rose-700' => $attendee->status === 'failed',
                            ])">{{ $attendee->status }}</span>
                        @if ($attendee->error)
                            <div class="mt-1 max-w-xs text-xs text-rose-600">{{ \Illuminate\Support\Str::limit($attendee->error, 120) }}</div>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap items-center justify-end gap-3 text-xs">
                            @if ($attendee->status === 'issued')
                                <a href="{{ route('certificates.download', $attendee) }}"
                                   class="text-slate-700 hover:text-slate-900">PDF</a>
                            @endif
                            <form method="POST" action="{{ route('certificates.regenerate', $attendee) }}">
                                @csrf
                                <button class="text-slate-600 hover:text-slate-900">
                                    {{ $attendee->status === 'issued' ? 'Re-issue' : 'Issue' }}
                                </button>
                            </form>
                            <button type="button" onclick="toggleEdit({{ $attendee->id }})"
                                    class="text-slate-600 hover:text-slate-900">Edit</button>
                            <form method="POST" action="{{ route('attendees.destroy', $attendee) }}"
                                  onsubmit="return confirm('Remove {{ $attendee->serial }}?')">
                                @csrf
                                @method('DELETE')
                                <button class="text-rose-600 hover:text-rose-800">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <tr id="edit-{{ $attendee->id }}" class="hidden bg-slate-50">
                    <td colspan="6" class="px-4 py-4">
                        <form method="POST" action="{{ route('attendees.update', $attendee) }}" class="grid gap-3 md:grid-cols-5">
                            @csrf
                            @method('PUT')
                            <input name="name" value="{{ $attendee->name }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                            <input name="nrc" value="{{ $attendee->nrc }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                            <input name="pa" value="{{ $attendee->pa }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                            <input name="email" value="{{ $attendee->email }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                            <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm text-white hover:bg-slate-800">
                                Save &amp; mark for re-issue
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                        No attendees yet — import a list or add one above.
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-slate-200 px-4 py-3">{{ $attendees->links() }}</div>
</div>

<script>
    function toggleEdit(id) {
        document.getElementById('edit-' + id).classList.toggle('hidden');
    }
</script>
@endsection
