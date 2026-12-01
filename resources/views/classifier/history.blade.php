@extends('layouts.app')

@section('title', 'Riwayat Klasifikasi Link Artikel — DatabaseBigdata')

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
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-slate-900">Riwayat Klasifikasi Artikel</h1>
            <p class="text-sm text-slate-500 mt-1">
                Seluruh link artikel yang pernah diuji tersimpan di tabel <code class="bg-slate-100 px-1.5 py-0.5 rounded">classification_histories</code> pada <code class="bg-slate-100 px-1.5 py-0.5 rounded">DatabaseBigdata</code>.
            </p>
        </div>
        <a href="{{ route('home') }}"
           class="rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-sm font-bold px-4 py-2.5 shadow-sm transition">
            + Klasifikasi Link Baru
        </a>
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('history') }}" class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap gap-3 items-center">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari judul, URL, atau domain..."
               class="flex-1 min-w-[220px] rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-teal-500 outline-none">
        <select name="label" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-teal-500 outline-none">
            <option value="">Semua Kelas Prediksi</option>
            @foreach ($allClasses as $cls)
                <option value="{{ $cls }}" @selected(request('label') === $cls)>{{ $cls }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-bold px-5 py-2 transition cursor-pointer">
            Filter
        </button>
        @if (request()->hasAny(['q', 'label']))
            <a href="{{ route('history') }}" class="text-sm font-semibold text-slate-500 hover:text-slate-800 px-2">Reset</a>
        @endif
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3.5 text-left">Artikel & URL</th>
                        <th class="px-4 py-3.5 text-left">Sumber</th>
                        <th class="px-4 py-3.5 text-left">Hasil Klasifikasi</th>
                        <th class="px-4 py-3.5 text-left">Keyakinan</th>
                        <th class="px-4 py-3.5 text-left">Waktu</th>
                        <th class="px-4 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($histories as $item)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-3.5 max-w-md">
                                @if ($item->status === 'success')
                                    <a href="{{ route('home', ['history' => $item->id]) }}" class="font-bold text-slate-900 hover:text-teal-700 block">
                                        {{ $item->judul }}
                                    </a>
                                @else
                                    <div class="font-bold text-rose-700">Gagal Ekstraksi URL</div>
                                    <div class="text-xs text-rose-600 mt-0.5">{{ \Illuminate\Support\Str::limit($item->error_message, 100) }}</div>
                                @endif
                                @if ($item->url)
                                    <div class="text-xs text-slate-400 truncate mt-0.5">{{ $item->url }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-xs font-semibold text-slate-600">
                                {{ $item->sumber_domain ?? '-' }}
                            </td>
                            <td class="px-4 py-3.5">
                                @if ($item->status === 'success')
                                    <span class="inline-block text-xs font-bold px-2.5 py-1 rounded-full border {{ $badgeColors[$item->predicted_label] ?? 'bg-slate-100 text-slate-700' }}">
                                        {{ $item->predicted_label }}
                                    </span>
                                    <div class="text-[11px] text-slate-500 mt-1">{{ $item->metode }}</div>
                                @else
                                    <span class="inline-block text-xs font-bold px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 border border-rose-200">
                                        Error
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-xs font-bold text-slate-800">
                                {{ $item->confidence !== null ? number_format($item->confidence * 100, 1) . '%' : '-' }}
                            </td>
                            <td class="px-4 py-3.5 text-xs text-slate-500 whitespace-nowrap">
                                {{ $item->created_at?->format('d M Y H:i') }}
                            </td>
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    @if ($item->status === 'success')
                                        <a href="{{ route('home', ['history' => $item->id]) }}"
                                           class="text-xs font-bold text-teal-600 hover:underline">Detail</a>
                                    @endif
                                    <form method="POST" action="{{ route('history.destroy', $item) }}" onsubmit="return confirm('Hapus riwayat ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline cursor-pointer">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-slate-500 text-sm">
                                Belum ada riwayat klasifikasi yang sesuai filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($histories->hasPages())
            <div class="px-5 py-4 border-t border-slate-200">
                {{ $histories->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
