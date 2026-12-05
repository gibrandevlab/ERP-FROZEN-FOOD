<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />

    <title>{{ config('app.name', 'Inventory Dashboard') }}</title>

    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}" />

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>

    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
        [x-cloak] {
            display: none !important;
        }
        .app-content > :first-child {
            margin-left: 0 !important;
            margin-right: 0 !important;
        }
        .app-bg {
            background: linear-gradient(160deg, #f7f8f5 0%, #f5f6f3 60%, #edf2ee 100%);
            min-height: 100vh;
        }
        .btn-sound {
            transition: transform 0.15s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.15s ease;
        }
        .btn-sound:active {
            transform: scale(0.97);
        }
        .scrollbar-thin::-webkit-scrollbar { width: 5px; height: 5px; }
        .scrollbar-thin::-webkit-scrollbar-track { background: transparent; }
        .scrollbar-thin::-webkit-scrollbar-thumb { background: #c8d0cc; border-radius: 9999px; }
        .scrollbar-thin::-webkit-scrollbar-thumb:hover { background: #9aa8a4; }

        /* Styling Clean untuk Markdown Rendering di Chat AI */
        .markdown-content {
            font-size: 0.875rem;
            line-height: 1.625;
            color: #172c35;
            word-break: break-word;
        }
        .markdown-content p {
            margin-top: 0.5rem;
            margin-bottom: 0.5rem;
        }
        .markdown-content p:first-child {
            margin-top: 0;
        }
        .markdown-content p:last-child {
            margin-bottom: 0;
        }
        .markdown-content ul, .markdown-content ol {
            margin-top: 0.5rem;
            margin-bottom: 0.5rem;
            padding-left: 1.25rem;
        }
        .markdown-content ul {
            list-style-type: disc;
        }
        .markdown-content ol {
            list-style-type: decimal;
        }
        .markdown-content li {
            margin-top: 0.25rem;
            margin-bottom: 0.25rem;
        }
        .markdown-content strong {
            font-weight: 700;
            color: #17343d;
        }
        .markdown-content h1, .markdown-content h2, .markdown-content h3, .markdown-content h4 {
            font-weight: 800;
            color: #17343d;
            margin-top: 1rem;
            margin-bottom: 0.5rem;
        }
        .markdown-content h1 { font-size: 1.15rem; }
        .markdown-content h2 { font-size: 1.05rem; }
        .markdown-content h3 { font-size: 0.95rem; }
        .markdown-content code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.8125rem;
            background-color: #eef2ee;
            color: #315b50;
            padding: 0.15rem 0.35rem;
            border-radius: 0.375rem;
            border: 1px solid #dce1de;
        }
        .markdown-content pre {
            background-color: #17343d;
            color: #b7d4ce;
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            overflow-x: auto;
            margin-top: 0.75rem;
            margin-bottom: 0.75rem;
            font-size: 0.8125rem;
            line-height: 1.5;
        }
        .markdown-content pre code {
            background-color: transparent;
            color: inherit;
            padding: 0;
            border: none;
        }
        .markdown-content blockquote {
            border-left: 3px solid #527c70;
            padding-left: 0.75rem;
            color: #52646a;
            margin-top: 0.5rem;
            margin-bottom: 0.5rem;
            font-style: italic;
        }
        .markdown-content table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0.75rem;
            margin-bottom: 0.75rem;
            font-size: 0.8125rem;
        }
        .markdown-content th, .markdown-content td {
            border: 1px solid #cbd3d0;
            padding: 0.4rem 0.65rem;
            text-align: left;
        }
        .markdown-content th {
            background-color: #eef2ee;
            font-weight: 700;
            color: #172c35;
        }
        .markdown-content tr:nth-child(even) {
            background-color: #f5f6f3;
        }
    </style>
</head>
<body class="{{ request()->routeIs('chat.*') ? 'h-screen w-screen overflow-hidden bg-[#f5f6f3]' : 'min-h-full app-bg' }} text-[#344950] antialiased" x-data="appShell()">

    @if (request()->routeIs('chat.*'))
        {{-- Fullscreen Mode Khusus Halaman Chat Main --}}
        <main class="h-screen w-screen overflow-hidden flex flex-col">
            {{ $slot }}
        </main>
    @else
        {{-- Normal App Layout untuk Halaman Lain --}}
        <div class="min-h-screen flex flex-col relative">
            {{-- Top Brand Bar --}}
            <header class="sticky top-0 z-30 border-b border-[#dce1de]/70 bg-white">
                <div class="mx-auto flex h-16 sm:h-20 max-w-[1600px] items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                    <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                        <button type="button" @click="toggleSidebar(); playClick()"
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-[#52646a] transition hover:bg-[#f5f6f3] hover:text-[#244e49]"
                                :aria-label="isMobile ? (sidebarOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi') : (sidebarCollapsed ? 'Perlebar menu navigasi' : 'Ciutkan menu navigasi')"
                                title="Buka atau ciutkan menu">
                            <svg x-show="isMobile || !sidebarCollapsed" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6h16M4 12h16M4 18h16"/></svg>
                            <svg x-show="!isMobile && sidebarCollapsed" x-cloak class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5l7 7-7 7"/></svg>
                        </button>
                        <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-3" @click="playClick()">
                            <span class="flex h-10 w-10 sm:h-12 sm:w-12 shrink-0 items-center justify-center rounded-lg bg-[#244e49] text-white shadow-none shadow-[#244e49]/15">
                                <svg class="h-5 w-5 sm:h-6 sm:w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                            </span>
                            <span class="min-w-0">
                                <span class="block truncate text-base sm:text-lg lg:text-xl font-extrabold tracking-tight text-[#172c35]">Inventory Dashboard</span>
                                <span class="hidden text-xs font-semibold text-[#315b50] sm:block">Sistem Manajemen Inventaris</span>
                            </span>
                        </a>
                    </div>
                    <div class="hidden items-center gap-3 sm:flex">
                        <a href="{{ route('chat.index') }}" wire:navigate @click="playClick()" class="flex items-center gap-2 py-2 px-3.5 rounded-lg bg-gradient-to-r from-[#244e49] to-[#17343d] text-white text-xs font-extrabold shadow-none hover:shadow-none hover:from-[#1b4038] hover:to-[#17343d] transition-all">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            <span>Asisten AI</span>
                        </a>
                        <div class="text-right">
                            <p class="text-xs sm:text-sm font-extrabold text-[#344950]">{{ now('Asia/Jakarta')->isoFormat('dddd, D MMMM Y') }}</p>
                            <p class="text-[10px] text-[#64747a]">Ringkasan Sistem</p>
                        </div>
                    </div>
                </div>
            </header>

            @if (session('success'))
                <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)" class="mx-4 mt-4 rounded-lg border border-[#c9dad3] bg-[#e8efeb] p-3.5 text-sm text-[#24483f] shadow-none sm:mx-6 lg:mx-8">
                    <div class="flex items-center justify-between gap-3"><span class="font-medium">✓ {{ session('success') }}</span><button @click="show = false" class="text-lg text-[#2f6b5c]">×</button></div>
                </div>
            @endif

            <div class="flex min-h-0 flex-1">
                <div x-show="sidebarOpen && isMobile" x-cloak x-transition.opacity
                     class="fixed inset-x-0 bottom-0 top-16 z-40 bg-[#172c35]/30 sm:top-20 md:hidden"
                     @click="sidebarOpen = false" aria-hidden="true"></div>
                <aside :class="[
                           sidebarOpen ? 'translate-x-0' : '-translate-x-full',
                           sidebarCollapsed ? 'md:w-[76px]' : 'md:w-64'
                       ]"
                       class="fixed bottom-0 left-0 top-16 z-50 w-72 border-r border-[#dce1de]/80 bg-[#f7f8f5] transition-all duration-200 sm:top-20 md:sticky md:top-20 md:h-[calc(100vh-5rem)] md:shrink-0 md:self-start md:translate-x-0">
                    @include('livewire.layout.navigation')
                </aside>

                <main class="app-content w-full min-w-0 flex-1 px-4 pb-8 pt-5 sm:px-6 sm:pt-7 lg:px-8">
                    {{ $slot }}
                </main>
            </div>

            {{-- Floating Mini AI Chat Widget --}}
            <livewire:chat.floating-widget />
        </div>
    @endif

    <script>
        document.addEventListener('alpine:init', () => {
            let audioCtx = null;
            Alpine.data('appShell', () => ({
                sidebarOpen: !window.matchMedia('(max-width: 767px)').matches,
                sidebarCollapsed: false,
                isMobile: window.matchMedia('(max-width: 767px)').matches,
                openGroups: [],
                init() {
                    this.openGroups = Array.from(document.querySelectorAll('[data-nav-group]'))
                        .map(group => group.dataset.navGroup);
                    this.syncActiveGroup();
                    document.addEventListener('livewire:navigate', () => {
                        window.kulkasSidebarNavScrollTop = document.querySelector('[data-sidebar-navigation]')?.scrollTop ?? 0;
                    });
                    document.addEventListener('livewire:navigated', () => {
                        this.syncActiveGroup();
                        requestAnimationFrame(() => {
                            const navigation = document.querySelector('[data-sidebar-navigation]');
                            if (navigation) navigation.scrollTop = window.kulkasSidebarNavScrollTop ?? 0;
                        });
                    });
                    window.addEventListener('resize', () => {
                        const isMobile = window.matchMedia('(max-width: 767px)').matches;
                        if (isMobile !== this.isMobile) {
                            this.sidebarOpen = !isMobile;
                            this.sidebarCollapsed = false;
                        }
                        this.isMobile = isMobile;
                    });
                },
                syncActiveGroup() {
                    const activeGroup = document.querySelector('[data-active-nav-group]');
                    if (activeGroup && !this.openGroups.includes(activeGroup.dataset.activeNavGroup)) {
                        this.openGroups.push(activeGroup.dataset.activeNavGroup);
                    }
                },
                toggleGroup(group) {
                    this.openGroups = this.openGroups.includes(group)
                        ? this.openGroups.filter(openGroup => openGroup !== group)
                        : [...this.openGroups, group];
                },
                toggleSidebar() {
                    if (this.isMobile) this.sidebarOpen = !this.sidebarOpen;
                    else this.sidebarCollapsed = !this.sidebarCollapsed;
                },
                initAudio() { if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)(); if (audioCtx.state === 'suspended') audioCtx.resume(); },
                playClick() { try { this.initAudio(); const osc = audioCtx.createOscillator(); const gainNode = audioCtx.createGain(); osc.type = 'sine'; osc.frequency.setValueAtTime(800, audioCtx.currentTime); osc.frequency.exponentialRampToValueAtTime(300, audioCtx.currentTime + 0.05); gainNode.gain.setValueAtTime(0.08, audioCtx.currentTime); gainNode.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.05); osc.connect(gainNode); gainNode.connect(audioCtx.destination); osc.start(); osc.stop(audioCtx.currentTime + 0.05); } catch(e) {} }
            }));
        });
    </script>
    @livewireScripts
    @stack('scripts')
</body>
</html>
