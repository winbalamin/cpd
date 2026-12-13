<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'CGA Registration')</title>
    <script src="{{ asset('vendor/tailwind.js') }}"></script>
    <style>
        body { font-family: ui-sans-serif, system-ui, "Segoe UI", Roboto, sans-serif; }
        .mm { font-family: "Pyidaungsu", "Myanmar Text", sans-serif; }
    </style>
</head>
<body class="min-h-full">
<main class="mx-auto w-full max-w-5xl px-4 py-10">
    <nav class="mb-6 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-sm text-slate-500">
        <a href="{{ route('register.index') }}" class="hover:text-blue-600">Register</a>
        <span class="text-slate-300">·</span>
        <a href="{{ route('certificates.index') }}" class="hover:text-blue-600">Download certificate</a>
        <span class="text-slate-300">·</span>
        <a href="{{ route('verify.index') }}" class="hover:text-blue-600">Verify</a>
    </nav>

    @yield('content')

    <p class="mt-6 text-center text-xs text-slate-400">
        Commerce Graduates' Association · CPD Programme
    </p>
</main>
</body>
</html>
