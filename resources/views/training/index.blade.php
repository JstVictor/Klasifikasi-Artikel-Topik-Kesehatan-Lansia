@extends('layouts.app')

@section('title', 'Data Training (DatabaseBigdata) — Klasifikasi Lansia')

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

<div class="space-y-6">
    {{-- Header & Retrain Action --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-slate-900">Dataset Training (<code class="text-teal-700">DatabaseBigdata</code>)</h1>
            <p class="text-sm text-slate-500 mt-1">
                Data bersumber dari <code class="bg-slate-100 px-1.5 py-0.5 rounded">artikel_penyakit_lansia_clean.csv</code> yang telah diimpor ke tabel MySQL <code class="bg-slate-100 px-1.5 py-0.5 rounded">training_articles</code>.
            </p>
        </div>

        <div class="flex flex-wrap gap-2.5">
            <button type="button" onclick="document.getElementById('modal-add').classList.remove('hidden')"
                    class="rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-slate-800 text-sm font-bold px-4 py-2.5 transition cursor-pointer">
                + Tambah Data Training
            </button>
            <form action="{{ route('training.retrain') }}" method="POST"
                  onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').innerText='Melatih Ulang Model...';">
                @csrf
                <button type="submit"
                        class="rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-sm font-bold px-4 py-2.5 shadow-sm transition cursor-pointer">
                    ↻ Latih Ulang Model dari Database
                </button>
            </form>
        </div>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-slate-500">Total Artikel di DB</div>
            <div class="text-2xl font-extrabold text-slate-900 mt-1">{{ number_format($stats['total']) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-slate-500">Data Latih Berlabel</div>
            <div class="text-2xl font-extrabold text-teal-700 mt-1">{{ number_format($stats['latih']) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-slate-500">Yakin Aturan Kata Kunci</div>
            <div class="text-2xl font-extrabold text-emerald-700 mt-1">{{ number_format($stats['yakin_aturan']) }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div class="text-xs font-semibold text-slate-500">Perlu Review Manual</div>
            <div class="text-2xl font-extrabold text-amber-600 mt-1">{{ number_format($stats['perlu_review']) }}</div>
        </div>
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('training.index') }}" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-3 items-center">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari judul, penyakit, atau URL..."
               class="flex-1 min-w-[220px] rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-teal-500 outline-none">
        <select name="label" class="rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none">
            <option value="">Semua Kelas Final</option>
            @foreach ($allClasses as $cls)
                <option value="{{ $cls }}" @selected(request('label') === $cls)>{{ $cls }}</option>
            @endforeach
        </select>
        <select name="sumber" class="rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none">
            <option value="">Semua Sumber</option>
            @foreach ($sources as $src)
                <option value="{{ $src }}" @selected(request('sumber') === $src)>{{ $src }}</option>
            @endforeach
        </select>
        <select name="filter" class="rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none">
            <option value="">Semua Status</option>
            <option value="latih" @selected(request('filter') === 'latih')>Hanya Data Latih (850)</option>
            <option value="review" @selected(request('filter') === 'review')>Perlu Review Manual</option>
        </select>
        <button type="submit" class="rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-bold px-5 py-2 cursor-pointer">
            Filter
        </button>
        @if (request()->hasAny(['q', 'label', 'sumber', 'filter']))
            <a href="{{ route('training.index') }}" class="text-sm font-semibold text-slate-500 hover:text-slate-800 px-2">Reset</a>
        @endif
    </form>

    {{-- Dataset Table --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3.5 text-left">ID</th>
                        <th class="px-4 py-3.5 text-left">Sumber & Tanggal</th>
                        <th class="px-4 py-3.5 text-left">Judul Artikel</th>
                        <th class="px-4 py-3.5 text-left">Label Final</th>
                        <th class="px-4 py-3.5 text-left">Penyakit & Skor</th>
                        <th class="px-4 py-3.5 text-right">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($articles as $row)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 text-xs font-mono text-slate-500">#{{ $row->id_artikel }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="text-xs font-bold text-slate-800">{{ $row->sumber }}</div>
                                <div class="text-[11px] text-slate-500">{{ $row->tanggal_publikasi_clean?->format('Y-m-d') ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3 max-w-md">
                                <div class="font-semibold text-slate-900 line-clamp-2">{{ $row->judul }}</div>
                                <div class="text-[11px] text-slate-400 truncate mt-0.5">{{ $row->url_artikel }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-block text-xs font-bold px-2.5 py-1 rounded-full border {{ $badgeColors[$row->label_final] ?? 'bg-slate-100 text-slate-700' }}">
                                    {{ $row->label_final }}
                                </span>
                                <div class="text-[11px] text-slate-500 mt-1">
                                    Sumber: <strong>{{ $row->sumber_label }}</strong>
                                    @if ($row->label_latih)
                                        <span class="text-teal-700">• Data Latih</span>
                                    @endif
                                    @if ($row->perlu_review)
                                        <span class="text-amber-600 font-semibold">• Perlu Review</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 whitespace-nowrap">
                                <div>{{ $row->penyakit_utama ?: '-' }}</div>
                                <div class="text-[11px] text-slate-400">
                                    ML: {{ $row->kepercayaan_ml !== null ? number_format($row->kepercayaan_ml * 100, 1) . '%' : '-' }}
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <button type="button" onclick="openDetail({{ $row->id }})"
                                        class="text-xs font-bold text-teal-600 hover:underline cursor-pointer">
                                    Lihat / Edit Label
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500 text-sm">
                                Tidak ada data artikel yang cocok.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($articles->hasPages())
            <div class="px-5 py-4 border-t border-slate-200">
                {{ $articles->links() }}
            </div>
        @endif
    </div>
</div>

{{-- Detail & Update Label Modal --}}
<div id="modal-detail" class="fixed inset-0 bg-slate-900/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto shadow-xl p-6 space-y-4">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-3">
            <div>
                <div id="det-meta" class="text-xs font-bold text-teal-700"></div>
                <h2 id="det-judul" class="text-lg font-extrabold text-slate-900 mt-0.5"></h2>
            </div>
            <button type="button" onclick="document.getElementById('modal-detail').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-700 font-bold text-lg cursor-pointer">✕</button>
        </div>

        <div class="text-xs text-slate-600 space-y-2">
            <div><a id="det-url" href="#" target="_blank" rel="noopener noreferrer" class="text-teal-600 hover:underline break-all"></a></div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 bg-slate-50 p-3 rounded-xl border border-slate-200">
                <div><span class="text-slate-400 block">Label Aturan</span><strong id="det-aturan"></strong></div>
                <div><span class="text-slate-400 block">Label ML</span><strong id="det-ml"></strong></div>
                <div><span class="text-slate-400 block">Label Final</span><strong id="det-final"></strong></div>
                <div><span class="text-slate-400 block">Penyakit</span><strong id="det-penyakit"></strong></div>
            </div>
            <div>
                <div class="font-bold text-slate-800 mb-1">Isi Artikel Bersih:</div>
                <p id="det-isi" class="max-h-48 overflow-y-auto bg-slate-50 p-3 rounded-xl border border-slate-200 leading-relaxed"></p>
            </div>
        </div>

        <form id="form-edit-label" method="POST" action="" class="border-t border-slate-200 pt-4 flex flex-wrap items-center gap-3">
            @csrf
            @method('PATCH')
            <label class="text-xs font-bold text-slate-700">Ubah Label Manual (Data Latih):</label>
            <select id="det-label-select" name="label_manual" class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold">
                @foreach ($allClasses as $cls)
                    <option value="{{ $cls }}">{{ $cls }}</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold px-4 py-2 cursor-pointer">
                Simpan ke DB
            </button>
        </form>
    </div>
</div>

{{-- Add Training Data Modal --}}
<div id="modal-add" class="fixed inset-0 bg-slate-900/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-xl w-full shadow-xl p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <h2 class="text-lg font-extrabold text-slate-900">Tambah Data Training ke DatabaseBigdata</h2>
            <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')"
                    class="text-slate-400 hover:text-slate-700 font-bold text-lg cursor-pointer">✕</button>
        </div>

        <form action="{{ route('training.store') }}" method="POST" class="space-y-3.5 text-sm">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Sumber Portal</label>
                    <input type="text" name="sumber" required placeholder="KlikDokter / Detik / HelloSehat"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Label Kelas Training</label>
                    <select name="label_latih" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        @foreach ($allClasses as $cls)
                            <option value="{{ $cls }}">{{ $cls }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">URL Artikel</label>
                <input type="url" name="url_artikel" required placeholder="https://..."
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Judul Artikel</label>
                <input type="text" name="judul" required
                       class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Isi Artikel</label>
                <textarea name="isi_artikel" rows="4" required minlength="50"
                          class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-add').classList.add('hidden')"
                        class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-bold text-slate-700 cursor-pointer">Batal</button>
                <button type="submit" class="rounded-xl bg-teal-600 hover:bg-teal-700 text-white px-5 py-2 text-xs font-bold cursor-pointer">
                    Simpan ke DatabaseBigdata
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    async function openDetail(id) {
        const res = await fetch(`{{ url('/training-data') }}/${id}`);
        const data = await res.json();

        document.getElementById('det-meta').innerText = `#${data.id_artikel} • ${data.sumber} • ${data.tanggal_publikasi_clean ?? '-'}`;
        document.getElementById('det-judul').innerText = data.judul;
        document.getElementById('det-url').href = data.url_artikel;
        document.getElementById('det-url').innerText = data.url_artikel;
        document.getElementById('det-aturan').innerText = data.label_aturan ?? '-';
        document.getElementById('det-ml').innerText = data.label_ml ?? '-';
        document.getElementById('det-final').innerText = data.label_final ?? '-';
        document.getElementById('det-penyakit').innerText = data.penyakit_utama || '-';
        document.getElementById('det-isi').innerText = data.isi_bersih || data.isi_artikel;

        document.getElementById('form-edit-label').action = `{{ url('/training-data') }}/${id}/label`;
        if (data.label_final) {
            document.getElementById('det-label-select').value = data.label_final;
        }
        document.getElementById('modal-detail').classList.remove('hidden');
    }
</script>
@endpush
