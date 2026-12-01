<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Klasifikasi Topik Kesehatan Lansia — Big Data')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col">
    @php
        $badgeColors = [
            'Demensia & Gangguan Kognitif' => 'bg-purple-100 text-purple-800 border-purple-200',
            'Tulang, Sendi & Otot' => 'bg-amber-100 text-amber-800 border-amber-200',
            'Kardiometabolik (Jantung, Stroke, Diabetes)' => 'bg-rose-100 text-rose-800 border-rose-200',
            'Gangguan Mental & Tidur' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
            'Pernapasan & Infeksi' => 'bg-cyan-100 text-cyan-800 border-cyan-200',
            'Penyakit Lainnya' => 'bg-orange-100 text-orange-800 border-orange-200',
            'Kesehatan Lansia Umum' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            'Non-Kesehatan' => 'bg-slate-200 text-slate-800 border-slate-300',
        ];
    @endphp

    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-4 py-3.5">
                <a href="{{ route('home') }}" class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-teal-600 to-emerald-600 text-white flex items-center justify-center font-extrabold text-lg shadow-sm">
                        BD
                    </div>
                    <div>
                        <div class="font-bold text-slate-900 leading-tight text-base">LansiaNews Classifier</div>
                        <div class="text-xs text-slate-500">Big Data • Klasifikasi Topik Kesehatan Lansia</div>
                    </div>
                </a>

                <nav class="flex flex-wrap items-center gap-1.5 text-sm font-semibold">
                    <a href="{{ route('home') }}"
                       class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('home') ? 'bg-teal-50 text-teal-700' : 'text-slate-600 hover:bg-slate-100' }}">
                        Klasifikasi Link
                    </a>
                    <a href="{{ route('training.index') }}"
                       class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('training.*') ? 'bg-teal-50 text-teal-700' : 'text-slate-600 hover:bg-slate-100' }}">
                        Data Training
                    </a>
                    <a href="{{ route('analytics.index') }}"
                       class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('analytics.*') ? 'bg-teal-50 text-teal-700' : 'text-slate-600 hover:bg-slate-100' }}">
                        Dashboard Analitik
                    </a>
                    <a href="{{ route('history') }}"
                       class="px-3.5 py-2 rounded-lg transition {{ request()->routeIs('history') ? 'bg-teal-50 text-teal-700' : 'text-slate-600 hover:bg-slate-100' }}">
                        Riwayat
                    </a>
                </nav>

                <div class="hidden md:flex items-center gap-2 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-xs font-medium text-emerald-800">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span>MySQL: <strong class="font-bold">DatabaseBigdata</strong></span>
                </div>
            </div>
        </div>
    </header>

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-900 flex items-start gap-3">
                <svg class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div>{{ session('status') }}</div>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="bg-white border-t border-slate-200 mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-500">
            <div>Project Big Data — Analisis Topik Kesehatan Lansia pada Portal Berita Indonesia (Kelompok 1 • Teknik Informatika)</div>
            <div>Laravel {{ app()->version() }} • Database Laragon: <span class="font-semibold text-slate-700">DatabaseBigdata</span></div>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
