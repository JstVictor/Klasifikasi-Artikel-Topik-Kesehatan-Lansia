@extends('layouts.app')

@section('title', 'Dashboard Analitik Interaktif — LansiaNews Classifier')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 text-xs font-bold text-teal-700 bg-teal-50 border border-teal-200 px-3 py-1 rounded-full mb-2">
                <span class="w-2 h-2 rounded-full bg-teal-500 animate-pulse"></span>
                Interactive Cross-Filtering • Klik Grafik untuk Filter Data
            </div>
            <h1 class="text-2xl font-extrabold text-slate-900">Dashboard Analitik Interaktif Big Data</h1>
            <p class="text-sm text-slate-500 mt-1">
                Eksplorasi interaktif langsung dari <code class="bg-slate-100 px-1.5 py-0.5 rounded">DatabaseBigdata.training_articles</code> & evaluasi model. Klik batang atau segmen grafik mana saja untuk menyaring seluruh dasbor secara real-time.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <span id="loading-badge" class="hidden text-xs font-semibold text-teal-700 bg-teal-50 px-3 py-1.5 rounded-lg border border-teal-200">
                Memperbarui grafik...
            </span>
            <button type="button" id="btn-reset-all" onclick="resetAllFilters()"
                    class="hidden rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold px-4 py-2.5 shadow-sm transition cursor-pointer">
                ✕ Reset Semua Filter
            </button>
        </div>
    </div>

    {{-- Interactive Filter Bar --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div>
                <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Cari Kata / Penyakit</label>
                <input type="text" id="filter-q" placeholder="Ketik kata kunci judul..."
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-teal-500 outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Kelas Topik</label>
                <select id="filter-label" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none">
                    <option value="">Semua 8 Kelas</option>
                    @foreach ($allClasses as $cls)
                        <option value="{{ $cls }}">{{ $cls }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Portal Berita</label>
                <select id="filter-sumber" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none">
                    <option value="">Semua Portal</option>
                    @foreach ($sources as $src)
                        <option value="{{ $src }}">{{ $src }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Tahun Terbit</label>
                <select id="filter-tahun" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none">
                    <option value="">Semua Tahun</option>
                    @foreach ($years as $yr)
                        <option value="{{ $yr }}">{{ $yr }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Subset Data</label>
                <select id="filter-scope" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none">
                    <option value="">Semua Artikel (1.131)</option>
                    <option value="latih">Data Latih (850)</option>
                    <option value="yakin">Yakin Aturan Kata Kunci</option>
                    <option value="review">Perlu Review Manual</option>
                </select>
            </div>
        </div>

        {{-- Active Filter Chips --}}
        <div id="active-chips" class="hidden flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100 text-xs">
            <span class="font-semibold text-slate-500">Filter Aktif:</span>
        </div>
    </div>

    {{-- Dynamic Summary KPIs --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-slate-500">Artikel Terfilter</div>
            <div id="kpi-total" class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">
                {{ number_format($initialPayload['summary']['total_articles']) }}
            </div>
            <div id="kpi-words" class="text-xs text-slate-400 mt-1">
                Rata-rata {{ number_format($initialPayload['summary']['avg_word_count']) }} kata
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-slate-500">Masuk Data Latih</div>
            <div id="kpi-training" class="text-2xl sm:text-3xl font-extrabold text-teal-700 mt-1">
                {{ number_format($initialPayload['summary']['training_articles']) }}
            </div>
            <div class="text-xs text-slate-400 mt-1">Subset berlabel yakin</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-slate-500">Rata-rata Keyakinan ML</div>
            <div id="kpi-conf" class="text-2xl sm:text-3xl font-extrabold text-sky-700 mt-1">
                {{ number_format($initialPayload['summary']['avg_confidence'] * 100, 1) }}%
            </div>
            <div id="kpi-review" class="text-xs text-amber-600 font-semibold mt-1">
                {{ number_format($initialPayload['summary']['review_count']) }} perlu review
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-slate-500">Akurasi Model (5-Fold CV)</div>
            <div class="text-2xl sm:text-3xl font-extrabold text-emerald-700 mt-1">
                {{ $modelMeta && $modelMeta->cv_accuracy ? number_format($modelMeta->cv_accuracy * 100, 1) . '%' : '-' }}
            </div>
            <div class="text-xs text-slate-400 mt-1">Macro-F1: {{ $modelMeta && $modelMeta->cv_macro_f1 ? number_format($modelMeta->cv_macro_f1, 3) : '-' }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm col-span-2 lg:col-span-1">
            <div class="text-xs font-semibold text-slate-500">Link Diuji Pengguna</div>
            <div class="text-2xl sm:text-3xl font-extrabold text-indigo-700 mt-1">
                {{ number_format($initialPayload['summary']['total_classified']) }}
            </div>
            <div class="text-xs text-slate-400 mt-1">
                <a href="{{ route('history') }}" class="text-indigo-600 hover:underline font-semibold">Lihat Riwayat →</a>
            </div>
        </div>
    </div>

    {{-- Charts Row 1 --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-900">Distribusi Kelas Topik (Label Final)</h2>
                    <p class="text-[11px] text-slate-400">Klik batang/segmen untuk memfilter kelas</p>
                </div>
                <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-xs font-semibold">
                    <button type="button" onclick="setClassChartType('bar')" id="btn-class-bar"
                            class="px-2.5 py-1 rounded-md bg-white text-slate-800 shadow-sm cursor-pointer">Bar</button>
                    <button type="button" onclick="setClassChartType('doughnut')" id="btn-class-doughnut"
                            class="px-2.5 py-1 rounded-md text-slate-500 cursor-pointer">Donat</button>
                </div>
            </div>
            <div class="h-72">
                <canvas id="chartClasses"></canvas>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-900">Tren Artikel per Tahun Terbit</h2>
                    <p class="text-[11px] text-slate-400">Klik tahun untuk menyaring periode</p>
                </div>
                <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-xs font-semibold">
                    <button type="button" onclick="setYearMode('stacked')" id="btn-year-stacked"
                            class="px-2.5 py-1 rounded-md bg-white text-slate-800 shadow-sm cursor-pointer">Stacked Kelas</button>
                    <button type="button" onclick="setYearMode('total')" id="btn-year-total"
                            class="px-2.5 py-1 rounded-md text-slate-500 cursor-pointer">Total</button>
                </div>
            </div>
            <div class="h-72">
                <canvas id="chartYears"></canvas>
            </div>
        </div>
    </div>

    {{-- Charts Row 2 --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div class="mb-4">
                <h2 class="text-sm font-extrabold text-slate-900">Top 15 Penyakit Paling Sering Dibahas</h2>
                <p class="text-[11px] text-slate-400">Klik nama penyakit untuk melihat artikelnya di bawah</p>
            </div>
            <div class="h-80">
                <canvas id="chartDiseases"></canvas>
            </div>
        </div>

        <div class="lg:col-span-3 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div class="mb-4">
                <h2 class="text-sm font-extrabold text-slate-900">Sumber Portal Berita</h2>
                <p class="text-[11px] text-slate-400">Klik segmen untuk filter portal</p>
            </div>
            <div class="h-80">
                <canvas id="chartSources"></canvas>
            </div>
        </div>

        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div class="mb-4">
                <h2 class="text-sm font-extrabold text-slate-900">Distribusi Skor Keyakinan ML</h2>
                <p class="text-[11px] text-slate-400">Sebaran tingkat kepercayaan prediksi model</p>
            </div>
            <div class="h-80">
                <canvas id="chartConfidence"></canvas>
            </div>
        </div>
    </div>

    {{-- Live Drill-Down Articles Table --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-slate-900">Eksplorasi Artikel Terfilter (Live Drill-Down)</h2>
                <p class="text-xs text-slate-500 mt-0.5">Menampilkan hingga 15 artikel teratas sesuai filter aktif dari <code class="font-mono">DatabaseBigdata</code>.</p>
            </div>
            <a id="link-full-training" href="{{ route('training.index') }}" class="text-xs font-bold text-teal-600 hover:underline">
                Buka di Halaman Data Training →
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3 text-left">ID</th>
                        <th class="px-4 py-3 text-left">Sumber</th>
                        <th class="px-4 py-3 text-left">Judul Artikel</th>
                        <th class="px-4 py-3 text-left">Kelas Final</th>
                        <th class="px-4 py-3 text-left">Penyakit</th>
                        <th class="px-4 py-3 text-right">Keyakinan ML</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="drilldown-tbody" class="divide-y divide-slate-100"></tbody>
            </table>
        </div>
    </div>

    {{-- Model Evaluation Table --}}
    @if ($modelMeta && !empty($modelMeta->metrics_json['per_class']))
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-900">Evaluasi Model Klasifikasi (5-Fold Stratified Cross-Validation)</h2>
                    <p class="text-xs text-slate-500 mt-0.5">{{ $modelMeta->model_name }} • Fitur TF-IDF: {{ number_format($modelMeta->vocabulary_size) }}</p>
                </div>
                <span class="text-xs font-semibold text-slate-500">Terakhir dilatih: {{ $modelMeta->trained_at?->format('d M Y H:i') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-6 py-3 text-left">Kelas Klasifikasi</th>
                            <th class="px-4 py-3 text-right">Precision</th>
                            <th class="px-4 py-3 text-right">Recall</th>
                            <th class="px-4 py-3 text-left">F1-Score</th>
                            <th class="px-6 py-3 text-right">Support</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($modelMeta->metrics_json['per_class'] as $cls => $m)
                            @php $f1Pct = round($m['f1'] * 100); @endphp
                            <tr class="hover:bg-slate-50 cursor-pointer" onclick="toggleFilter('label', @js($cls))">
                                <td class="px-6 py-3 font-semibold text-slate-800">{{ $cls }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ number_format($m['precision'], 3) }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ number_format($m['recall'], 3) }}</td>
                                <td class="px-4 py-3 min-w-[170px]">
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden">
                                            <div class="h-full rounded-full {{ $f1Pct >= 80 ? 'bg-emerald-500' : ($f1Pct >= 50 ? 'bg-amber-500' : 'bg-rose-500') }}"
                                                 style="width: {{ $f1Pct }}%"></div>
                                        </div>
                                        <span class="font-mono text-xs font-bold text-slate-700 w-11 text-right">{{ number_format($m['f1'], 3) }}</span>
                                    </div>
                                </td>
                                <td class="px-6 py-3 text-right font-mono text-slate-600">{{ $m['support'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

{{-- Preview Modal --}}
<div id="modal-preview" class="fixed inset-0 bg-slate-900/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto shadow-xl p-6 space-y-4">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-3">
            <div>
                <div id="pv-meta" class="text-xs font-bold text-teal-700"></div>
                <h2 id="pv-judul" class="text-lg font-extrabold text-slate-900 mt-0.5"></h2>
            </div>
            <button type="button" onclick="document.getElementById('modal-preview').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-700 font-bold text-lg cursor-pointer">✕</button>
        </div>
        <div class="text-xs text-slate-600 space-y-2">
            <div><a id="pv-url" href="#" target="_blank" rel="noopener noreferrer" class="text-teal-600 hover:underline break-all"></a></div>
            <div class="grid grid-cols-3 gap-2 bg-slate-50 p-3 rounded-xl border border-slate-200">
                <div><span class="text-slate-400 block">Label Final</span><strong id="pv-final"></strong></div>
                <div><span class="text-slate-400 block">Penyakit Utama</span><strong id="pv-penyakit"></strong></div>
                <div><span class="text-slate-400 block">Keyakinan ML</span><strong id="pv-conf"></strong></div>
            </div>
            <div>
                <div class="font-bold text-slate-800 mb-1">Isi Artikel Bersih:</div>
                <p id="pv-isi" class="max-h-56 overflow-y-auto bg-slate-50 p-3 rounded-xl border border-slate-200 leading-relaxed"></p>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const CLASS_COLORS = {
        'Non-Kesehatan': '#64748b',
        'Demensia & Gangguan Kognitif': '#8b5cf6',
        'Kesehatan Lansia Umum': '#10b981',
        'Tulang, Sendi & Otot': '#f59e0b',
        'Penyakit Lainnya': '#f97316',
        'Kardiometabolik (Jantung, Stroke, Diabetes)': '#ef4444',
        'Gangguan Mental & Tidur': '#6366f1',
        'Pernapasan & Infeksi': '#06b6d4',
    };

    const SOURCE_COLORS = ['#0d9488', '#0284c7', '#f59e0b', '#8b5cf6', '#ec4899'];

    let currentPayload = @json($initialPayload);
    let state = {
        label: '',
        sumber: '',
        tahun: '',
        penyakit: '',
        scope: '',
        q: '',
        classChartType: 'bar',
        yearMode: 'stacked',
    };

    let charts = { classes: null, years: null, diseases: null, sources: null, confidence: null };
    let searchTimer = null;

    function syncControlsFromState() {
        document.getElementById('filter-label').value = state.label;
        document.getElementById('filter-sumber').value = state.sumber;
        document.getElementById('filter-tahun').value = state.tahun;
        document.getElementById('filter-scope').value = state.scope;
        document.getElementById('filter-q').value = state.q;
        renderChips();
    }

    function renderChips() {
        const container = document.getElementById('active-chips');
        const resetBtn = document.getElementById('btn-reset-all');
        const chipSpecs = [
            { key: 'q', name: 'Cari', val: state.q },
            { key: 'label', name: 'Kelas', val: state.label },
            { key: 'sumber', name: 'Portal', val: state.sumber },
            { key: 'tahun', name: 'Tahun', val: state.tahun },
            { key: 'penyakit', name: 'Penyakit', val: state.penyakit },
            { key: 'scope', name: 'Subset', val: state.scope },
        ].filter(c => c.val !== '');

        if (chipSpecs.length === 0) {
            container.classList.add('hidden');
            resetBtn.classList.add('hidden');
            return;
        }

        container.classList.remove('hidden');
        resetBtn.classList.remove('hidden');
        container.innerHTML = '<span class="font-semibold text-slate-500">Filter Aktif:</span>' + chipSpecs.map(c => `
            <button type="button" onclick="clearSingleFilter('${c.key}')"
                    class="inline-flex items-center gap-1.5 bg-teal-50 hover:bg-rose-50 text-teal-800 hover:text-rose-700 border border-teal-200 hover:border-rose-200 px-2.5 py-1 rounded-full font-semibold transition cursor-pointer">
                <span>${c.name}: <strong>${escapeHtml(c.val)}</strong></span>
                <span>✕</span>
            </button>
        `).join('');
    }

    function toggleFilter(key, value) {
        state[key] = (state[key] === value) ? '' : value;
        syncControlsFromState();
        fetchAnalytics();
    }

    function clearSingleFilter(key) {
        state[key] = '';
        syncControlsFromState();
        fetchAnalytics();
    }

    function resetAllFilters() {
        state.label = '';
        state.sumber = '';
        state.tahun = '';
        state.penyakit = '';
        state.scope = '';
        state.q = '';
        syncControlsFromState();
        fetchAnalytics();
    }

    function setClassChartType(type) {
        state.classChartType = type;
        document.getElementById('btn-class-bar').className = type === 'bar'
            ? 'px-2.5 py-1 rounded-md bg-white text-slate-800 shadow-sm cursor-pointer'
            : 'px-2.5 py-1 rounded-md text-slate-500 cursor-pointer';
        document.getElementById('btn-class-doughnut').className = type === 'doughnut'
            ? 'px-2.5 py-1 rounded-md bg-white text-slate-800 shadow-sm cursor-pointer'
            : 'px-2.5 py-1 rounded-md text-slate-500 cursor-pointer';
        renderClassChart();
    }

    function setYearMode(mode) {
        state.yearMode = mode;
        document.getElementById('btn-year-stacked').className = mode === 'stacked'
            ? 'px-2.5 py-1 rounded-md bg-white text-slate-800 shadow-sm cursor-pointer'
            : 'px-2.5 py-1 rounded-md text-slate-500 cursor-pointer';
        document.getElementById('btn-year-total').className = mode === 'total'
            ? 'px-2.5 py-1 rounded-md bg-white text-slate-800 shadow-sm cursor-pointer'
            : 'px-2.5 py-1 rounded-md text-slate-500 cursor-pointer';
        renderYearChart();
    }

    async function fetchAnalytics() {
        const badge = document.getElementById('loading-badge');
        badge.classList.remove('hidden');

        const params = new URLSearchParams();
        ['label', 'sumber', 'tahun', 'penyakit', 'scope', 'q'].forEach(k => {
            if (state[k]) params.set(k, state[k]);
        });

        try {
            const res = await fetch(`{{ route('analytics.data') }}?${params.toString()}`);
            currentPayload = await res.json();
            renderAll();
        } finally {
            badge.classList.add('hidden');
        }
    }

    function renderAll() {
        const s = currentPayload.summary;
        document.getElementById('kpi-total').innerText = Number(s.total_articles).toLocaleString('id-ID');
        document.getElementById('kpi-words').innerText = `Rata-rata ${Number(s.avg_word_count).toLocaleString('id-ID')} kata`;
        document.getElementById('kpi-training').innerText = Number(s.training_articles).toLocaleString('id-ID');
        document.getElementById('kpi-conf').innerText = `${(Number(s.avg_confidence) * 100).toFixed(1)}%`;
        document.getElementById('kpi-review').innerText = `${Number(s.review_count).toLocaleString('id-ID')} perlu review`;

        renderClassChart();
        renderYearChart();
        renderDiseasesChart();
        renderSourcesChart();
        renderConfidenceChart();
        renderDrilldownTable();
    }

    function renderClassChart() {
        charts.classes?.destroy();
        const items = currentPayload.classDistribution;
        const labels = items.map(i => i.label);
        const data = items.map(i => i.total);
        const colors = labels.map(l => {
            const base = CLASS_COLORS[l] || '#0d9488';
            return (!state.label || state.label === l) ? base : base + '40';
        });

        charts.classes = new Chart(document.getElementById('chartClasses'), {
            type: state.classChartType,
            data: {
                labels,
                datasets: [{
                    label: 'Jumlah Artikel',
                    data,
                    backgroundColor: colors,
                    borderRadius: state.classChartType === 'bar' ? 6 : 0,
                }]
            },
            options: {
                indexAxis: state.classChartType === 'bar' ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                onClick: (_, elements) => {
                    if (elements.length > 0) {
                        toggleFilter('label', labels[elements[0].index]);
                    }
                },
                plugins: {
                    legend: { display: state.classChartType === 'doughnut', position: 'right', labels: { boxWidth: 12, font: { size: 11 } } },
                    tooltip: {
                        callbacks: {
                            label: ctx => {
                                const total = data.reduce((a, b) => a + b, 0) || 1;
                                const val = ctx.raw;
                                return ` ${val} artikel (${((val / total) * 100).toFixed(1)}%)`;
                            }
                        }
                    }
                },
                scales: state.classChartType === 'bar' ? { x: { beginAtZero: true } } : {}
            }
        });
    }

    function renderYearChart() {
        charts.years?.destroy();
        const labels = currentPayload.yearly.labels;
        const isStacked = state.yearMode === 'stacked';
        const datasets = isStacked
            ? currentPayload.yearly.stacked.map(s => ({
                label: s.label,
                data: s.data,
                backgroundColor: CLASS_COLORS[s.label] || '#0d9488',
                borderRadius: 3,
            }))
            : [{
                label: 'Total Artikel',
                data: currentPayload.yearly.totals,
                backgroundColor: labels.map(y => (!state.tahun || state.tahun === y) ? '#0284c7' : '#0284c740'),
                borderRadius: 6,
            }];

        charts.years = new Chart(document.getElementById('chartYears'), {
            type: 'bar',
            data: { labels, datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                onClick: (_, elements) => {
                    if (elements.length > 0) {
                        toggleFilter('tahun', labels[elements[0].index]);
                    }
                },
                plugins: {
                    legend: { display: isStacked, position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } }
                },
                scales: {
                    x: { stacked: isStacked },
                    y: { stacked: isStacked, beginAtZero: true }
                }
            }
        });
    }

    function renderDiseasesChart() {
        charts.diseases?.destroy();
        const items = currentPayload.topDiseases;
        const labels = items.map(i => i.label);
        const data = items.map(i => i.total);
        const colors = labels.map(d => (!state.penyakit || state.penyakit === d) ? '#6366f1' : '#6366f140');

        charts.diseases = new Chart(document.getElementById('chartDiseases'), {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: 'Artikel',
                    data,
                    backgroundColor: colors,
                    borderRadius: 6,
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                onClick: (_, elements) => {
                    if (elements.length > 0) {
                        toggleFilter('penyakit', labels[elements[0].index]);
                    }
                },
                plugins: { legend: { display: false } },
                scales: { x: { beginAtZero: true } }
            }
        });
    }

    function renderSourcesChart() {
        charts.sources?.destroy();
        const items = currentPayload.sourceDistribution;
        const labels = items.map(i => i.label);
        const data = items.map(i => i.total);
        const colors = labels.map((s, idx) => {
            const base = SOURCE_COLORS[idx % SOURCE_COLORS.length];
            return (!state.sumber || state.sumber === s) ? base : base + '40';
        });

        charts.sources = new Chart(document.getElementById('chartSources'), {
            type: 'doughnut',
            data: {
                labels,
                datasets: [{ data, backgroundColor: colors }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                onClick: (_, elements) => {
                    if (elements.length > 0) {
                        toggleFilter('sumber', labels[elements[0].index]);
                    }
                },
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } }
            }
        });
    }

    function renderConfidenceChart() {
        charts.confidence?.destroy();
        const items = currentPayload.confidenceBuckets;

        charts.confidence = new Chart(document.getElementById('chartConfidence'), {
            type: 'bar',
            data: {
                labels: items.map(i => i.label),
                datasets: [{
                    label: 'Jumlah Artikel',
                    data: items.map(i => i.total),
                    backgroundColor: ['#f43f5e', '#f59e0b', '#0284c7', '#10b981'],
                    borderRadius: 6,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } }
            }
        });
    }

    function renderDrilldownTable() {
        const tbody = document.getElementById('drilldown-tbody');
        const articles = currentPayload.articles || [];

        if (articles.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">Tidak ada artikel yang cocok dengan filter saat ini.</td></tr>';
            return;
        }

        tbody.innerHTML = articles.map(row => {
            const conf = row.kepercayaan_ml !== null ? `${(Number(row.kepercayaan_ml) * 100).toFixed(1)}%` : '-';
            return `
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 text-xs font-mono text-slate-500">#${row.id_artikel}</td>
                    <td class="px-4 py-3 text-xs font-bold text-slate-700 whitespace-nowrap">${escapeHtml(row.sumber)}</td>
                    <td class="px-4 py-3 max-w-md">
                        <div class="font-semibold text-slate-900 line-clamp-2">${escapeHtml(row.judul)}</div>
                    </td>
                    <td class="px-4 py-3 text-xs font-bold text-teal-700">${escapeHtml(row.label_final || '-')}</td>
                    <td class="px-4 py-3 text-xs text-slate-600">${escapeHtml(row.penyakit_utama || '-')}</td>
                    <td class="px-4 py-3 text-right text-xs font-mono font-bold text-slate-800">${conf}</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <button type="button" onclick="openPreview(${row.id})"
                                class="text-xs font-bold text-teal-600 hover:underline cursor-pointer">
                            Pratinjau
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    async function openPreview(id) {
        const res = await fetch(`{{ url('/training-data') }}/${id}`);
        const data = await res.json();
        document.getElementById('pv-meta').innerText = `#${data.id_artikel} • ${data.sumber} • ${data.tanggal_publikasi_clean ?? '-'}`;
        document.getElementById('pv-judul').innerText = data.judul;
        document.getElementById('pv-url').href = data.url_artikel;
        document.getElementById('pv-url').innerText = data.url_artikel;
        document.getElementById('pv-final').innerText = data.label_final ?? '-';
        document.getElementById('pv-penyakit').innerText = data.penyakit_utama || '-';
        document.getElementById('pv-conf').innerText = data.kepercayaan_ml !== null ? `${(Number(data.kepercayaan_ml) * 100).toFixed(1)}%` : '-';
        document.getElementById('pv-isi').innerText = data.isi_bersih || data.isi_artikel;
        document.getElementById('modal-preview').classList.remove('hidden');
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    ['filter-label', 'filter-sumber', 'filter-tahun', 'filter-scope'].forEach(id => {
        document.getElementById(id).addEventListener('change', e => {
            const key = id.replace('filter-', '');
            state[key] = e.target.value;
            renderChips();
            fetchAnalytics();
        });
    });

    document.getElementById('filter-q').addEventListener('input', e => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.q = e.target.value.trim();
            renderChips();
            fetchAnalytics();
        }, 300);
    });

    renderAll();
</script>
@endpush
