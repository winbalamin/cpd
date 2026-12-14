<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'CPD Certificates') · CGA</title>
    {{-- Tailwind Play CDN, vendored so the admin works without internet. --}}
    <script src="{{ asset('vendor/tailwind.js') }}"></script>
    <style>
        body { font-family: ui-sans-serif, system-ui, "Segoe UI", Roboto, sans-serif; }
        .mm { font-family: "Pyidaungsu", "Myanmar Text", sans-serif; }
    </style>
</head>
<body class="h-full">
<div class="min-h-full">
    <nav class="bg-slate-900">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3">
            <div class="flex items-center gap-6">
                <a href="{{ route('dashboard') }}" class="text-white font-semibold tracking-tight">
                    CPD Certificates
                </a>
                <div class="hidden gap-4 text-sm text-slate-300 md:flex">
                    <a href="{{ route('dashboard') }}" class="hover:text-white">Dashboard</a>
                    <a href="{{ route('seminars.index') }}" class="hover:text-white">Seminars</a>
                    <a href="{{ route('contacts.index') }}" class="hover:text-white">Contacts</a>
                    <a href="{{ route('emails.index') }}" class="hover:text-white">Emails</a>
                    <a href="{{ route('ses.index') }}" class="hover:text-white">SES</a>
                    <a href="{{ route('verify.index') }}" class="hover:text-white">Verify</a>
                </div>
            </div>
            <div class="flex items-center gap-3 text-sm">
                @if (session('cpd_admin'))
                    <span class="hidden text-slate-400 sm:inline">{{ session('cpd_admin') }}</span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="rounded-md bg-slate-700 px-3 py-1.5 text-slate-200 hover:bg-slate-600">
                            Sign out
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="rounded-md bg-slate-700 px-3 py-1.5 text-slate-200 hover:bg-slate-600">
                        Sign in
                    </a>
                @endif
            </div>
        </div>
    </nav>

    <main class="mx-auto max-w-7xl px-4 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</div>
</body>
</html>
