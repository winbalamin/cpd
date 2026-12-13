@extends('layouts.public')

@section('title', 'CGA Registration')

@section('content')
<div class="overflow-hidden rounded-lg border border-slate-300 bg-white shadow-sm">
    <div class="border-b border-slate-200 bg-slate-50 px-6 py-4">
        <h1 class="text-center text-xl font-semibold text-blue-600">CGA Registration</h1>
        @if ($seminar)
            <p class="mt-1 text-center text-sm text-slate-500">
                {{ $seminar->month_label }} · {{ $seminar->certificateDate() }} · {{ $seminar->time_text }}
            </p>
        @endif
    </div>

    @if ($closed)
        <div class="px-6 py-10 text-center">
            <p class="text-base font-medium text-slate-800">{{ $closed }}</p>
            <p class="mt-2 text-sm text-slate-500">
                Please contact the CGA office if you think this is a mistake.
            </p>
            <a href="{{ route('register.index') }}" class="mt-6 inline-block text-sm text-blue-600 hover:underline">
                See other open seminars
            </a>
        </div>
    @else
        <form method="POST" action="{{ route('register.store', $seminar->slug) }}" class="divide-y divide-slate-100">
            @csrf

            @if ($errors->any())
                <div class="bg-rose-50 px-6 py-3 text-sm text-rose-700">
                    <ul class="list-inside list-disc space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Name --}}
            <div class="grid gap-3 px-6 py-4 sm:grid-cols-4 sm:items-center">
                <label class="text-sm text-slate-600 sm:col-span-1">Name</label>
                <div class="flex gap-2 sm:col-span-3">
                    <select name="title" class="w-28 rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="U" @selected(old('title') === 'U')>U</option>
                        <option value="Daw" @selected(old('title', 'Daw') === 'Daw')>Daw</option>
                    </select>
                    <input name="name" value="{{ old('name') }}" placeholder="Enter your name" required
                           class="w-full max-w-md rounded border border-slate-300 px-3 py-2 text-sm">
                </div>
            </div>

            {{-- NRC --}}
            <div class="grid gap-3 px-6 py-4 sm:grid-cols-4 sm:items-center">
                <label class="text-sm text-slate-600 sm:col-span-1">NRC</label>
                <div class="grid grid-cols-2 gap-2 sm:col-span-3 sm:flex sm:flex-wrap">
                    <select name="nrc_state" id="nrc-state" class="rounded border border-slate-300 px-3 py-2 text-sm" required>
                        <option value="">State No.</option>
                        @foreach ($labels as $state => $label)
                            <option value="{{ $state }}" @selected((string) old('nrc_state') === (string) $state)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>

                    <select name="nrc_township" id="nrc-township" class="col-span-2 rounded border border-slate-300 px-3 py-2 text-sm" required>
                        <option value="">Township</option>
                    </select>

                    <select name="nrc_type" class="rounded border border-slate-300 px-3 py-2 text-sm">
                        @foreach ($types as $code => $label)
                            <option value="{{ $code }}" @selected(old('nrc_type', 'N') === $code)>({{ $code }})</option>
                        @endforeach
                    </select>

                    <input name="nrc_number" value="{{ old('nrc_number') }}" placeholder="000000" inputmode="numeric"
                           maxlength="6" pattern="[0-9]{1,6}" required
                           class="rounded border border-slate-300 px-3 py-2 text-sm">
                </div>
            </div>

            {{-- Phone --}}
            <div class="grid gap-3 px-6 py-4 sm:grid-cols-4 sm:items-center">
                <label class="text-sm text-slate-600 sm:col-span-1">Phone Number</label>
                <input name="phone" value="{{ old('phone') }}" placeholder="Enter your phone" required
                       class="w-full max-w-md rounded border border-slate-300 px-3 py-2 text-sm sm:col-span-3">
            </div>

            {{-- Email --}}
            <div class="grid gap-3 px-6 py-4 sm:grid-cols-4 sm:items-center">
                <label class="text-sm text-slate-600 sm:col-span-1">Email</label>
                <input type="email" name="email" value="{{ old('email') }}" placeholder="Enter your email"
                       class="w-full max-w-md rounded border border-slate-300 px-3 py-2 text-sm sm:col-span-3">
            </div>

            {{-- PA --}}
            <div class="grid gap-3 px-6 py-4 sm:grid-cols-4 sm:items-center">
                <label class="text-sm text-slate-600 sm:col-span-1">PA Number or ACCA</label>
                <input name="pa" value="{{ old('pa') }}" placeholder="Enter your PA Number/ACCA"
                       class="w-full max-w-md rounded border border-slate-300 px-3 py-2 text-sm sm:col-span-3">
            </div>

            {{-- Transaction --}}
            <div class="grid gap-3 px-6 py-4 sm:grid-cols-4 sm:items-center">
                <label class="text-sm text-slate-600 sm:col-span-1">Transaction_id</label>
                <input name="transaction_id" value="{{ old('transaction_id') }}" placeholder="Enter Transaction_id"
                       class="w-full max-w-md rounded border border-slate-300 px-3 py-2 text-sm sm:col-span-3">
            </div>

            <div class="px-6 py-5">
                <button class="w-full rounded bg-blue-600 py-2.5 text-sm font-medium text-white hover:bg-blue-700">
                    Register
                </button>
                <p class="mt-3 text-center text-xs text-slate-400">
                    Your certificate serial is issued automatically once you register.
                </p>
            </div>
        </form>
    @endif
</div>

<script>
    const TOWNSHIPS = @json($states);
    const selectedTownship = @json(old('nrc_township'));

    const stateEl = document.getElementById('nrc-state');
    const townEl = document.getElementById('nrc-township');

    function fillTownships() {
        const state = stateEl.value;
        townEl.innerHTML = '<option value="">Township</option>';

        const row = TOWNSHIPS.find((s) => String(s.state) === String(state));
        if (!row) {
            return;
        }

        for (const town of row.townships) {
            const opt = document.createElement('option');
            opt.value = town;
            opt.textContent = town;
            if (town === selectedTownship) {
                opt.selected = true;
            }
            townEl.appendChild(opt);
        }
    }

    stateEl.addEventListener('change', () => {
        townEl.dataset.keep = '';
        fillTownships();
    });

    if (stateEl.value) {
        fillTownships();
    }
</script>
@endsection
