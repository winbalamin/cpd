@extends('layouts.public')

@section('title', 'CGA Registration')

@section('content')
<div class="overflow-hidden rounded-lg border border-slate-300 bg-white shadow-sm">
    <div class="border-b border-slate-200 bg-slate-50 px-6 py-4">
        <h1 class="text-center text-xl font-semibold text-blue-600">CGA Registration</h1>
    </div>

    @if ($single)
        <div class="px-6 py-10 text-center">
            <p class="text-base text-slate-700">Registration is open for</p>
            <p class="mt-2 text-lg font-semibold text-slate-900">{{ $single->month_label }}</p>
            <p class="mt-1 text-sm text-slate-500">
                {{ $single->certificateDate() }} · {{ $single->time_text }} · {{ $single->cpd_hours_text }}
            </p>
            <a href="{{ route('register.create', $single->slug) }}"
               class="mt-6 inline-block rounded bg-blue-600 px-8 py-2.5 text-sm font-medium text-white hover:bg-blue-700">
                Register
            </a>
        </div>
    @elseif ($seminars->isEmpty())
        <div class="px-6 py-12 text-center">
            <p class="text-base font-medium text-slate-800">No seminar is open for registration right now.</p>
            <p class="mt-2 text-sm text-slate-500">Please check back later or contact the CGA office.</p>
        </div>
    @else
        <ul class="divide-y divide-slate-100">
            @foreach ($seminars as $seminar)
                <li class="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
                    <div>
                        <div class="font-medium text-slate-900">{{ $seminar->month_label }}</div>
                        <div class="text-sm text-slate-500">
                            {{ $seminar->certificateDate() }} · {{ $seminar->time_text }} · {{ $seminar->cpd_hours_text }}
                        </div>
                    </div>
                    <a href="{{ route('register.create', $seminar->slug) }}"
                       class="rounded bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700">
                        Register
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
