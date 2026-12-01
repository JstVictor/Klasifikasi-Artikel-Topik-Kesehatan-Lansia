@extends('layouts.app')

@section('title', 'Klasifikasi Link Artikel Lansia — DatabaseBigdata')

@section('content')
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

<div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
    {{-- Left / Main Column --}}
    <div class="lg:col-span-8 space-y-6">
        {{-- Hero Form Card --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-gradient-to-r from-teal-700 via-teal-600 to-emerald-600 px-6 py-6 text-white">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider bg-white/15 px-3 py-1 rounded-full">
                        8 Kelas Topik Kesehatan Lansia
                    </span>
                    <span class="text-xs text-teal-100">
                        Dilatih dari <strong>{{ number_format($totalTraining) }}</strong> artikel berlabel ({{ number_format($totalDataset) }} total CSV)
                    </span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold mt-3 tracking-tight">
                    Klasifikasi Link Artikel Berita Lansia
                </h1>
                <p class="text-sm text-teal-50 mt-1.5 max-w-2xl">
                    Masukkan link (URL) artikel portal berita atau kesehatan. Sistem akan mengekstrak isi artikel secara otomatis lalu mengklasifikasikannya menggunakan model TF-IDF & Aturan Kata Kunci yang dilatih dari tabel <code class="bg-white/15 px-1.5 py-0.5 rounded">training_articles</code> di <code class="bg-white/15 px-1.5 py-0.5 rounded">DatabaseBigdata</code>.
                </p>
            </div>

            <div class="p-6">
                @if (session('scrape_error'))
                    <div class="mb-5 rounded-xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-900">
                        <div class="font-bold mb-1">Gagal Mengambil Konten Link Artikel</div>
                        <p>{{ session('scrape_error') }}</p>
                    </div>
                @endif

                @if (session('classify_success'))
                    <div class="mb-5 rounded-xl bg-emerald-50 border border-emerald-200 p-4 text-sm text-emerald-900 font-medium">
                        {{ session('classify_success') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 rounded-xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-900">
                        <ul class="list-disc pl-5 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Mode Switch Tabs --}}
                <div class="flex border-b border-slate-200 mb-5 gap-4">
                    <button type="button" id="tab-url" onclick="switchMode('url')"
                            class="pb-2.5 text-sm font-bold border-b-2 border-teal-600 text-teal-700">
                        Via Link Artikel (URL)
                    </button>
                    <button type="button" id="tab-manual" onclick="switchMode('manual')"
                            class="pb-2.5 text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800">
                        Input Teks Manual (Cadangan)
                    </button>
                </div>

                {{-- URL Mode Form --}}
                <form id="form-url" action="{{ route('classify') }}" method="POST" class="space-y-4">
                    @csrf
                    <input type="hidden" name="input_mode" value="url">
                    <div>
                        <label for="url-input" class="block text-sm font-semibold text-slate-700 mb-1.5">
                            Link / URL Artikel Berita
                        </label>
                        <div class="flex flex-col sm:flex-row gap-3">
                            <input type="url" id="url-input" name="url" value="{{ old('url') }}" required
                                   placeholder="https://www.klikdokter.com/info-sehat/kesehatan-lansia/..."
                                   class="flex-1 rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-teal-500 focus:ring-2 focus:ring-teal-200 outline-none transition">
                            <button type="submit" id="btn-submit-url"
                                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold px-6 py-3 text-sm shadow-sm transition cursor-pointer shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                                <span>Klasifikasikan Artikel</span>
                            </button>
                        </div>
                    </div>

                    @if ($sampleArticles->isNotEmpty())
                        <div class="pt-1">
                            <div class="text-xs font-semibold text-slate-500 mb-2">Contoh link uji cepat (dari dataset):</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($sampleArticles as $sample)
                                    <button type="button"
                                            onclick="fillSampleUrl(@js($sample->url_artikel))"
                                            class="text-xs bg-slate-100 hover:bg-teal-50 hover:text-teal-800 border border-slate-200 hover:border-teal-200 rounded-lg px-2.5 py-1.5 transition text-left">
                                        <span class="font-bold">{{ $sample->sumber }}:</span>
                                        {{ \Illuminate\Support\Str::limit($sample->judul, 42) }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </form>

                {{-- Manual Fallback Mode Form --}}
                <form id="form-manual" action="{{ route('classify') }}" method="POST" class="space-y-4 hidden">
                    @csrf
                    <input type="hidden" name="input_mode" value="manual">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Judul Artikel</label>
                            <input type="text" name="judul" value="{{ old('judul') }}"
                                   placeholder="Contoh: Mengenal Gejala Awal Alzheimer pada Orang Tua"
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-teal-500 focus:ring-2 focus:ring-teal-200 outline-none">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">Sumber Portal (Opsional)</label>
                            <input type="text" name="sumber" value="{{ old('sumber') }}"
                                   placeholder="KlikDokter / Detik / Liputan6 / HelloSehat"
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-teal-500 focus:ring-2 focus:ring-teal-200 outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Isi Artikel</label>
                        <textarea name="isi_artikel" rows="5"
                                  placeholder="Tempelkan teks lengkap isi artikel di sini (minimal 50 karakter)..."
                                  class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-teal-500 focus:ring-2 focus:ring-teal-200 outline-none">{{ old('isi_artikel') }}</textarea>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit"
                                class="inline-flex items-center gap-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold px-6 py-2.5 text-sm shadow-sm transition cursor-pointer">
                            Klasifikasikan Teks
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Classification Result Card --}}
        @if ($selectedHistory && $selectedHistory->status === 'success')
            @php
                $badge = $badgeColors[$selectedHistory->predicted_label] ?? 'bg-slate-100 text-slate-800 border-slate-200';
                $confPct = number_format(((float) $selectedHistory->confidence) * 100, 1);
                $probs = $selectedHistory->probabilities_json ?? [];
                $diseases = $selectedHistory->penyakit_terdeteksi_json ?? [];
                $keywords = $selectedHistory->top_keywords_json ?? [];
            @endphp

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-5 border-b border-slate-200 bg-slate-50/70 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">
                            Hasil Klasifikasi Artikel
                        </div>
                        <h2 class="text-xl font-extrabold text-slate-900 leading-snug">
                            {{ $selectedHistory->judul }}
                        </h2>
                        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                            <span>Sumber: <strong class="text-slate-700">{{ $selectedHistory->sumber_domain }}</strong></span>
                            <span>Jumlah Kata: <strong class="text-slate-700">{{ number_format($selectedHistory->jumlah_kata) }} kata</strong></span>
                            <span>Estimasi Baca: <strong class="text-slate-700">{{ $selectedHistory->estimasi_waktu_baca_menit }} menit</strong></span>
                            @if ($selectedHistory->url)
                                <a href="{{ $selectedHistory->url }}" target="_blank" rel="noopener noreferrer"
                                   class="text-teal-600 hover:underline font-semibold">
                                    Buka Link Asli ↗
                                </a>
                            @endif
                        </div>
                    </div>
                    <div class="text-right shrink-0">
                        <span class="inline-block px-4 py-1.5 rounded-full border text-sm font-extrabold {{ $badge }}">
                            {{ $selectedHistory->predicted_label }}
                        </span>
                        <div class="text-xs text-slate-500 mt-1.5">
                            Keyakinan: <strong class="text-slate-800 text-sm">{{ $confPct }}%</strong>
                        </div>
                    </div>
                </div>

                <div class="p-6 space-y-6">
                    {{-- Method & Comparison Grid --}}
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4">
                            <div class="text-xs text-slate-500 font-semibold">Metode Penentuan</div>
                            <div class="text-sm font-bold text-slate-800 mt-1">{{ $selectedHistory->metode }}</div>
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4">
                            <div class="text-xs text-slate-500 font-semibold">Prediksi Aturan Kata Kunci</div>
                            <div class="text-sm font-bold text-slate-800 mt-1">
                                {{ $selectedHistory->rule_label }}
                                <span class="ml-1 text-xs font-semibold {{ $selectedHistory->rule_confident ? 'text-emerald-600' : 'text-amber-600' }}">
                                    ({{ $selectedHistory->rule_confident ? 'Yakin' : 'Ambigu' }})
                                </span>
                            </div>
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4">
                            <div class="text-xs text-slate-500 font-semibold">Prediksi Model ML (TF-IDF)</div>
                            <div class="text-sm font-bold text-slate-800 mt-1">
                                {{ $selectedHistory->ml_label }}
                                @if ($selectedHistory->penyakit_utama)
                                    <div class="text-xs text-teal-700 mt-0.5">Penyakit Utama: {{ $selectedHistory->penyakit_utama }}</div>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Probabilities across 8 classes --}}
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 mb-3">Distribusi Probabilitas 8 Kelas (Model DatabaseBigdata)</h3>
                        <div class="space-y-2.5">
                            @foreach ($probs as $cls => $prob)
                                @php
                                    $pct = round($prob * 100, 1);
                                    $isWinner = $cls === $selectedHistory->predicted_label;
                                @endphp
                                <div>
                                    <div class="flex justify-between text-xs mb-1">
                                        <span class="{{ $isWinner ? 'font-bold text-teal-800' : 'font-medium text-slate-600' }}">{{ $cls }}</span>
                                        <span class="{{ $isWinner ? 'font-bold text-teal-800' : 'text-slate-500' }}">{{ $pct }}%</span>
                                    </div>
                                    <div class="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full {{ $isWinner ? 'bg-teal-600' : 'bg-slate-300' }}"
                                             style="width: {{ max(2, min(100, $pct)) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Detected Diseases & Top TF-IDF Keywords --}}
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="rounded-xl border border-slate-200 p-4">
                            <h3 class="text-sm font-bold text-slate-800 mb-2.5">Penyakit Terdeteksi (Kamus Regex)</h3>
                            @if (count($diseases) > 0)
                                <div class="space-y-2">
                                    @foreach (array_slice($diseases, 0, 6) as $d)
                                        <div class="flex items-center justify-between text-xs bg-slate-50 px-3 py-2 rounded-lg">
                                            <div>
                                                <span class="font-bold text-slate-800">{{ $d['penyakit'] }}</span>
                                                <span class="text-slate-500 block">{{ $d['kelas_klasifikasi'] }}</span>
                                            </div>
                                            <span class="font-bold text-teal-700 bg-teal-50 px-2 py-0.5 rounded">
                                                Skor {{ $d['skor'] }} (J:{{ $d['hit_judul'] }}, I:{{ $d['hit_isi'] }})
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <p class="text-xs text-slate-500">Tidak ada kata kunci penyakit spesifik dari kamus regex yang cocok; klasifikasi ditentukan dari pola teks TF-IDF & sinyal konteks.</p>
                            @endif
                        </div>

                        <div class="rounded-xl border border-slate-200 p-4">
                            <h3 class="text-sm font-bold text-slate-800 mb-2.5">Kata Berpengaruh (TF-IDF × Bobot Kelas)</h3>
                            @if (count($keywords) > 0)
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($keywords as $kw)
                                        <span class="inline-flex items-center gap-1.5 text-xs bg-teal-50 text-teal-800 border border-teal-200 px-2.5 py-1 rounded-lg font-semibold">
                                            {{ $kw['kata'] }}
                                            <span class="text-[10px] text-teal-600">+{{ number_format($kw['skor'], 3) }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <p class="text-xs text-slate-500">Tidak ada fitur TF-IDF dominan yang terekam.</p>
                            @endif
                        </div>
                    </div>

                    {{-- Article Excerpt & Clean Text Preview --}}
                    <details class="rounded-xl border border-slate-200 bg-slate-50/50 p-4 text-xs">
                        <summary class="font-bold text-slate-700 cursor-pointer">
                            Lihat Pratinjau Teks Hasil Ekstraksi & Preprocessing
                        </summary>
                        <div class="mt-3 space-y-3 text-slate-600 leading-relaxed">
                            <div>
                                <div class="font-semibold text-slate-800 mb-1">Cuplikan Isi Artikel:</div>
                                <p>{{ \Illuminate\Support\Str::limit($selectedHistory->isi_artikel, 700) }}</p>
                            </div>
                            <div>
                                <div class="font-semibold text-slate-800 mb-1">Teks Clean (Lowercase, Tanpa Stopword & Tanda Baca):</div>
                                <p class="font-mono text-[11px] bg-white p-3 rounded border border-slate-200">{{ \Illuminate\Support\Str::limit($selectedHistory->teks_clean, 600) }}</p>
                            </div>
                        </div>
                    </details>
                </div>
            </div>
        @endif
    </div>

    {{-- Right Sidebar --}}
    <div class="lg:col-span-4 space-y-6">
        {{-- Model Status Card --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-extrabold text-slate-900">Status Model Training</h3>
                <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800">Aktif</span>
            </div>
            @if ($modelMeta)
                <div class="space-y-2.5 text-xs text-slate-600">
                    <div class="flex justify-between">
                        <span>Algoritma</span>
                        <span class="font-semibold text-slate-800 text-right">TF-IDF + OVR Logistic</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Sumber Training</span>
                        <span class="font-semibold text-slate-800">DatabaseBigdata</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Sampel Latih</span>
                        <span class="font-semibold text-slate-800">{{ number_format($modelMeta->training_count) }} artikel</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Kosakata TF-IDF</span>
                        <span class="font-semibold text-slate-800">{{ number_format($modelMeta->vocabulary_size) }} fitur</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Akurasi 5-Fold CV</span>
                        <span class="font-bold text-teal-700">{{ $modelMeta->cv_accuracy ? number_format($modelMeta->cv_accuracy * 100, 1) . '%' : '-' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Macro-F1 Score</span>
                        <span class="font-bold text-teal-700">{{ $modelMeta->cv_macro_f1 ? number_format($modelMeta->cv_macro_f1, 3) : '-' }}</span>
                    </div>
                </div>
            @else
                <p class="text-xs text-slate-500">Model akan dilatih otomatis dari tabel <code class="font-mono">training_articles</code> saat klasifikasi pertama dijalankan.</p>
            @endif

            <div class="mt-4 pt-4 border-t border-slate-100 flex gap-2">
                <a href="{{ route('training.index') }}"
                   class="flex-1 text-center text-xs font-bold py-2 px-3 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition">
                    Lihat Data Training
                </a>
                <a href="{{ route('analytics.index') }}"
                   class="flex-1 text-center text-xs font-bold py-2 px-3 rounded-lg bg-teal-50 hover:bg-teal-100 text-teal-700 transition">
                    Analitik Dataset
                </a>
            </div>
        </div>

        {{-- 8 Classification Classes --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <h3 class="text-sm font-extrabold text-slate-900 mb-3">8 Kelas Klasifikasi</h3>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($allClasses as $cls)
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-lg border {{ $badgeColors[$cls] ?? 'bg-slate-100 text-slate-700' }}">
                        {{ $cls }}
                    </span>
                @endforeach
            </div>
        </div>

        {{-- Recent Histories --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-extrabold text-slate-900">Klasifikasi Terakhir</h3>
                <a href="{{ route('history') }}" class="text-xs font-semibold text-teal-600 hover:underline">Semua →</a>
            </div>

            @if ($recentHistories->isEmpty())
                <p class="text-xs text-slate-500">Belum ada link artikel yang diklasifikasikan.</p>
            @else
                <div class="space-y-3">
                    @foreach ($recentHistories as $item)
                        <a href="{{ route('home', ['history' => $item->id]) }}"
                           class="block rounded-xl border border-slate-200 hover:border-teal-300 hover:bg-teal-50/30 p-3 transition">
                            <div class="text-xs font-bold text-slate-800 line-clamp-2">{{ $item->judul }}</div>
                            <div class="mt-1.5 flex items-center justify-between gap-2">
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded border {{ $badgeColors[$item->predicted_label] ?? 'bg-slate-100 text-slate-700' }}">
                                    {{ $item->predicted_label }}
                                </span>
                                <span class="text-[11px] text-slate-500 font-semibold">
                                    {{ number_format(((float) $item->confidence) * 100, 0) }}%
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function switchMode(mode) {
        const urlForm = document.getElementById('form-url');
        const manualForm = document.getElementById('form-manual');
        const tabUrl = document.getElementById('tab-url');
        const tabManual = document.getElementById('tab-manual');

        if (mode === 'manual') {
            urlForm.classList.add('hidden');
            manualForm.classList.remove('hidden');
            tabManual.className = 'pb-2.5 text-sm font-bold border-b-2 border-teal-600 text-teal-700';
            tabUrl.className = 'pb-2.5 text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800';
        } else {
            manualForm.classList.add('hidden');
            urlForm.classList.remove('hidden');
            tabUrl.className = 'pb-2.5 text-sm font-bold border-b-2 border-teal-600 text-teal-700';
            tabManual.className = 'pb-2.5 text-sm font-semibold border-b-2 border-transparent text-slate-500 hover:text-slate-800';
        }
    }

    function fillSampleUrl(url) {
        switchMode('url');
        const input = document.getElementById('url-input');
        input.value = url;
        input.focus();
    }

    document.getElementById('form-url')?.addEventListener('submit', function () {
        const btn = document.getElementById('btn-submit-url');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span>Mengambil & Mengklasifikasi...</span>';
        }
    });

    @if (old('input_mode') === 'manual')
        switchMode('manual');
    @endif
</script>
@endpush
