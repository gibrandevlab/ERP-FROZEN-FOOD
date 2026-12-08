<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>@yield('title', 'KULKAS ERP') — Mode Pameran</title>

    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .app-bg { background: linear-gradient(160deg, #f7f8f5 0%, #f5f6f3 60%, #edf2ee 100%); min-height: 100vh; }
    </style>
</head>
<body class="app-bg text-[#344950] antialiased">

    {{-- Bilah atas ringkas: tanpa menu/navigasi ERP, murni informasi publik --}}
    <header class="sticky top-0 z-20 border-b border-[#dce1de]/70 bg-white/95 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-[1200px] items-center justify-between gap-4 px-4 sm:px-6">
            <div class="flex min-w-0 items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-[#244e49] text-white">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-extrabold tracking-tight text-[#172c35]">@yield('heading', 'KULKAS ERP')</p>
                    <p class="truncate text-[11px] font-semibold text-[#315b50]">@yield('subheading', 'Pratinjau data operasional booth')</p>
                </div>
            </div>
            <span class="hidden shrink-0 items-center gap-1.5 rounded-full border border-[#c9dad3] bg-[#e8efeb] px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-[#2f6b5c] sm:inline-flex">
                <span class="h-1.5 w-1.5 rounded-full bg-[#2f6b5c]"></span> Mode Pameran · Read-only
            </span>
        </div>
    </header>

    <main class="mx-auto w-full max-w-[1200px] px-4 py-6 sm:px-6">
        @yield('content')
    </main>

</body>
</html>
