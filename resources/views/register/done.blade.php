@extends('layouts.public')

@section('title', 'Registration received')

@section('content')
<div class="overflow-hidden rounded-lg border border-slate-300 bg-white shadow-sm">
    <div class="border-b border-slate-200 bg-slate-50 px-6 py-4">
        <h1 class="text-center text-xl font-semibold text-blue-600">CGA Registration</h1>
    </div>

    <div class="px-6 py-10 text-center">
        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-50 text-2xl text-emerald-600">
            ✓
        </div>
        <p class="mt-4 text-lg font-semibold text-slate-900">Registration received</p>
        <p class="mt-1 text-sm text-slate-500">
            {{ $seminar->month_label }} · {{ $seminar->certificateDate() }}
        </p>

        <dl class="mx-auto mt-6 max-w-md space-y-2 text-left text-sm">
            <div class="flex justify-between border-b border-slate-100 pb-2">
                <dt class="text-slate-500">Serial</dt>
                <dd class="font-mono font-medium text-slate-900">{{ $attendee->serial }}</dd>
            </div>
            <div class="flex justify-between border-b border-slate-100 pb-2">
                <dt class="text-slate-500">Name</dt>
                <dd class="text-slate-900">{{ $attendee->name }}</dd>
            </div>
            <div class="flex justify-between border-b border-slate-100 pb-2">
                <dt class="text-slate-500">NRC</dt>
                <dd class="text-slate-900">{{ $attendee->nrc }}</dd>
            </div>
            <div class="flex justify-between border-b border-slate-100 pb-2">
                <dt class="text-slate-500">PA No.</dt>
                <dd class="text-slate-900">{{ $attendee->pa ?: '—' }}</dd>
            </div>
        </dl>

        <p class="mt-6 text-xs text-slate-400">
            Keep this serial — it is printed on your certificate and can be used to verify it.
        </p>

        <a href="{{ route('register.create', $seminar->slug) }}"
           class="mt-6 inline-block text-sm text-blue-600 hover:underline">
            Register someone else
        </a>
    </div>
</div>
@endsection
