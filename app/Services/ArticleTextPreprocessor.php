<?php

namespace App\Services;

class ArticleTextPreprocessor
{
    public const MIN_SKOR = 6;

    public const MIN_RASIO = 0.6;

    public const WORDS_PER_MIN = 200;

    public const KELAS_DEMENSIA = 'Demensia & Gangguan Kognitif';

    public const KELAS_TULANG = 'Tulang, Sendi & Otot';

    public const KELAS_KARDIO = 'Jantung, Hipertensi & Stroke';

    public const KELAS_METABOLIK = 'Diabetes, Kolesterol & Gizi';

    public const KELAS_MENTAL = 'Gangguan Mental & Tidur';

    public const KELAS_NAPAS = 'Pernapasan & Infeksi';

    public const KELAS_INDRA = 'Gangguan Indra & Mulut';

    public const KELAS_KANKER = 'Kanker';

    public const KELAS_LAIN = 'Penyakit Lainnya';

    public const KELAS_KARDIOMETA = 'Kardiometabolik (Jantung, Stroke, Diabetes)';

    public const KELAS_UMUM = 'Kesehatan Lansia Umum';

    public const KELAS_NON = 'Non-Kesehatan';

    public const ALL_CLASSES = [
        self::KELAS_DEMENSIA,
        self::KELAS_TULANG,
        self::KELAS_MENTAL,
        self::KELAS_NAPAS,
        self::KELAS_KARDIOMETA,
        self::KELAS_LAIN,
        self::KELAS_UMUM,
        self::KELAS_NON,
    ];

    public const SUMBER_KESEHATAN = ['HelloSehat', 'KlikDokter', 'Alodokter', 'Halodoc'];

    private const STOPWORDS = [
        'yang', 'dan', 'di', 'ke', 'dari', 'pada', 'untuk', 'dengan', 'atau', 'ini', 'itu',
        'juga', 'adalah', 'akan', 'dapat', 'bisa', 'ada', 'tidak', 'tak', 'karena', 'sebagai',
        'oleh', 'dalam', 'agar', 'saat', 'seperti', 'lebih', 'sudah', 'telah', 'masih', 'para',
        'serta', 'namun', 'tetapi', 'jika', 'bila', 'maka', 'hingga', 'sampai', 'antara',
        'setelah', 'sebelum', 'sangat', 'banyak', 'berbagai', 'beberapa', 'semua', 'setiap',
        'yaitu', 'yakni', 'kita', 'kami', 'anda', 'kamu', 'mereka', 'dia', 'ia', 'nya', 'lah',
        'pun', 'kah', 'saja', 'hanya', 'bagi', 'atas', 'bawah', 'selain', 'sehingga', 'tersebut',
        'terhadap', 'secara', 'merupakan', 'menjadi', 'mengalami', 'memiliki', 'melakukan',
        'menggunakan', 'dilakukan', 'digunakan', 'terjadi', 'bahwa', 'apa', 'apakah', 'bagaimana',
        'mengapa', 'kapan', 'dimana', 'siapa', 'cara', 'ketika', 'sementara', 'selama', 'yuk',
        'ayo', 'simak', 'ketahui', 'lansia', 'lanjut', 'usia', 'manula', 'kakek', 'nenek',
        'orang', 'tua', 'orangtua',
    ];

    /**
     * Exact disease dictionary from klasifikasi_artikel_lansia_(1).ipynb.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function penyakitDictionary(): array
    {
        return [
            // Demensia & Gangguan Kognitif
            'Demensia' => [self::KELAS_DEMENSIA, 'demensia|dementia|pikun'],
            'Alzheimer' => [self::KELAS_DEMENSIA, 'alzheimer'],
            'Parkinson' => [self::KELAS_DEMENSIA, 'parkinson'],
            'Afasia' => [self::KELAS_DEMENSIA, 'afasia'],
            'Gangguan Kognitif' => [self::KELAS_DEMENSIA, 'gangguan kognitif|penurunan kognitif|penurunan daya ingat|mild cognitive|delirium'],
            // Tulang, Sendi & Otot
            'Osteoporosis' => [self::KELAS_TULANG, 'osteoporosis|keropos|kepadatan tulang'],
            'Osteoartritis/Sendi' => [self::KELAS_TULANG, 'osteoartritis|pengapuran|nyeri lutut|radang sendi|artritis|rematik|nyeri sendi'],
            'Asam Urat' => [self::KELAS_TULANG, 'asam urat|\bgout\b'],
            'Sarcopenia' => [self::KELAS_TULANG, 'sarcopenia|sarkopenia|massa otot'],
            'Patah Tulang' => [self::KELAS_TULANG, 'patah tulang|fraktur|patah pinggul'],
            'Risiko Jatuh' => [self::KELAS_TULANG, 'risiko jatuh|mencegah jatuh|pencegahan jatuh|cedera jatuh'],
            // Jantung, Hipertensi & Stroke
            'Penyakit Jantung' => [self::KELAS_KARDIO, 'jantung|kardiovaskular|aritmia'],
            'Hipertensi' => [self::KELAS_KARDIO, 'hipertensi|darah tinggi|tekanan darah'],
            'Stroke' => [self::KELAS_KARDIO, '\bstroke\b|\bstrok\b'],
            // Diabetes, Kolesterol & Gizi
            'Diabetes' => [self::KELAS_METABOLIK, 'diabetes|kencing manis|gula darah'],
            'Kolesterol' => [self::KELAS_METABOLIK, 'kolesterol|dislipidemia'],
            'Obesitas' => [self::KELAS_METABOLIK, 'obesitas|kegemukan|berat badan berlebih'],
            'Malnutrisi' => [self::KELAS_METABOLIK, 'malnutrisi|kurang gizi|gizi buruk|susah makan|nafsu makan'],
            // Gangguan Mental & Tidur
            'Depresi' => [self::KELAS_MENTAL, 'depresi'],
            'Kecemasan/Stres' => [self::KELAS_MENTAL, 'kecemasan|ansietas|\bstres\b|kesepian|gangguan mental|kesehatan mental|midlife crisis'],
            'Insomnia' => [self::KELAS_MENTAL, 'insomnia|susah tidur|sulit tidur|gangguan tidur|kurang tidur|sleep apnea'],
            // Pernapasan & Infeksi
            'Asma' => [self::KELAS_NAPAS, '\basma\b'],
            'PPOK/Paru' => [self::KELAS_NAPAS, '\bppok\b|paru-paru|\bparu\b|pneumonia|bronkitis|pernapasan|sesak napas'],
            'COVID-19' => [self::KELAS_NAPAS, 'covid|corona|sars-cov'],
            'Influenza/Infeksi' => [self::KELAS_NAPAS, 'influenza|\bflu\b|\btbc\b|tuberkulosis|infeksi saluran'],
            // Gangguan Indra & Mulut
            'Katarak/Mata' => [self::KELAS_INDRA, 'katarak|glaukoma|penglihatan|degenerasi makula|mata kabur'],
            'Gangguan Pendengaran' => [self::KELAS_INDRA, 'gangguan pendengaran|penurunan pendengaran|tuli\b|alat bantu dengar'],
            'Gigi & Mulut' => [self::KELAS_INDRA, 'gigi|mulut|gusi'],
            // Kanker
            'Kanker' => [self::KELAS_KANKER, 'kanker|tumor|kemoterapi|karsinoma'],
            // Penyakit lainnya
            'Gagal Ginjal' => [self::KELAS_LAIN, 'ginjal'],
            'Prostat/Inkontinensia' => [self::KELAS_LAIN, 'prostat|\bbph\b|inkontinensia|anyang-anyangan|ngompol'],
            'Gangguan Pencernaan' => [self::KELAS_LAIN, 'sembelit|konstipasi|\bgerd\b|\bmaag\b|asam lambung'],
            'Herpes Zoster/Kulit' => [self::KELAS_LAIN, 'herpes zoster|cacar ular|kulit kering|penyakit kulit|dermatitis|eksim|kudis'],
            'Anemia' => [self::KELAS_LAIN, 'anemia'],
            'Gangguan Tiroid' => [self::KELAS_LAIN, 'tiroid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function gabungMap(): array
    {
        return [
            self::KELAS_KARDIO => self::KELAS_KARDIOMETA,
            self::KELAS_METABOLIK => self::KELAS_KARDIOMETA,
            self::KELAS_KANKER => self::KELAS_LAIN,
            self::KELAS_INDRA => self::KELAS_LAIN,
        ];
    }

    public function hapusBoilerplate(string $text): string
    {
        $patterns = [
            '/baca juga\s*:?[^.]{0,150}/iu',
            '/ditinjau oleh\s+(?:dr\.?|drg\.?|apt\.?)?\s*[A-Z][\w.\-]*(?:\s[A-Z][\w.\-]*){0,4}/iu',
            '/(?:kamu|anda) juga bisa menggunakan[^.]*\./iu',
            '/\(\s*\w+\/\w+\s*\)\s*$/u',
            '/https?:\/\/\S+/u',
        ];

        foreach ($patterns as $pattern) {
            $text = preg_replace($pattern, ' ', $text) ?? $text;
        }

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    public function bersihkanTeks(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $clean = preg_replace('/[^a-z\s]/', ' ', $lower) ?? $lower;
        $words = preg_split('/\s+/', trim($clean)) ?: [];
        $stopLookup = array_flip(self::STOPWORDS);

        $filtered = [];
        foreach ($words as $word) {
            if (strlen($word) >= 3 && ! isset($stopLookup[$word])) {
                $filtered[] = $word;
            }
        }

        return implode(' ', $filtered);
    }

    /**
     * @return array{
     *     label_aturan: string,
     *     yakin_aturan: bool,
     *     skor_teratas: int,
     *     skor_head: int,
     *     penyakit_utama: string|null,
     *     penyakit_terdeteksi: array<int, array<string, mixed>>
     * }
     */
    public function evaluateRules(string $judul, string $isiBersih, string $tags = '', string $sumber = ''): array
    {
        $judulLow = mb_strtolower($judul, 'UTF-8');
        $tagsLow = mb_strtolower($tags, 'UTF-8');
        $bodyLow = mb_strtolower($isiBersih, 'UTF-8');
        $leadLow = mb_substr($bodyLow, 0, 500, 'UTF-8');

        $gabung = $this->gabungMap();
        $skorTotal = [];
        $skorHead = [];
        $penyakitSkor = [];
        $detected = [];

        foreach ($this->penyakitDictionary() as $nama => [$kelompokDetail, $regex]) {
            $pattern = '/(?:' . $regex . ')/u';
            $cj = $this->countMatches($pattern, $judulLow);
            $ct = $this->countMatches($pattern, $tagsLow);
            $cl = $this->countMatches($pattern, $leadLow);
            $cb = $this->countMatches($pattern, $bodyLow);

            $head = (8 * $cj) + (4 * $ct) + (2 * $cl);
            $total = $head + min($cb, 5);
            $kelasAkhir = $gabung[$kelompokDetail] ?? $kelompokDetail;

            if ($cb > 0 || $cj > 0 || $ct > 0) {
                $detected[] = [
                    'penyakit' => $nama,
                    'kelompok_detail' => $kelompokDetail,
                    'kelas_klasifikasi' => $kelasAkhir,
                    'hit_judul' => $cj,
                    'hit_tags' => $ct,
                    'hit_isi' => $cb,
                    'skor' => $total,
                ];
            }

            if ($total > 0) {
                $skorTotal[$kelasAkhir] = ($skorTotal[$kelasAkhir] ?? 0) + $total;
                $skorHead[$kelasAkhir] = ($skorHead[$kelasAkhir] ?? 0) + $head;
                $penyakitSkor[] = ['skor' => $total, 'nama' => $nama];
            }
        }

        usort($detected, static fn (array $a, array $b): int => $b['skor'] <=> $a['skor']);
        arsort($skorTotal);

        $keys = array_keys($skorTotal);
        $topK = $keys[0] ?? null;
        $topS = $topK !== null ? $skorTotal[$topK] : 0;
        $secS = isset($keys[1]) ? $skorTotal[$keys[1]] : 0;
        $rasio = $topS > 0 ? ($topS / ($topS + $secS)) : 0.0;
        $headP = $skorHead !== [] ? max($skorHead) : 0;

        $nonKesehatanRegex = '/(?:tewas|dianiaya|penganiayaan|jambret|jambretan|pencuri|pencurian|maling|'
            . 'rampas|perampokan|penipuan|bunuh|dibunuh|pembunuhan|polisi|polres|polda|tersangka|ditangkap|'
            . 'korban|tim sar|basarnas|terseret|tenggelam|hanyut|kebakaran|tertabrak|kecelakaan|tabrak|'
            . 'banjir|longsor|gempa|puting beliung|evakuasi|disidang|pemerkosaan|mucikari|'
            . 'bansos|blsm|bantuan sosial|kartu lansia|pkh|wisata|pensiunan|mondok|haji|umrah|'
            . 'mensos|bappenas|\bmbg\b|panti jompo|akta kelahiran|dukcapil)/u';

        $kesehatanUmumRegex = '/(?:kesehatan|sehat|gizi|nutrisi|vitamin|olahraga|senam|latihan|obat|dokter|penyakit|'
            . 'gaya hidup|makanan|minum|cairan|tidur|otot|tulang|usia lanjut|menua|penuaan|panjang umur|awet muda)/u';

        $nh = (6 * $this->countMatches($nonKesehatanRegex, $judulLow))
            + (4 * $this->countMatches($nonKesehatanRegex, $tagsLow))
            + (2 * $this->countMatches($nonKesehatanRegex, $leadLow));

        $sehat = $this->countMatches($kesehatanUmumRegex, $judulLow)
            + $this->countMatches($kesehatanUmumRegex, $tagsLow)
            + $this->countMatches($kesehatanUmumRegex, $leadLow);

        $sumberSehat = in_array($sumber, self::SUMBER_KESEHATAN, true);

        if (! $sumberSehat && $nh >= 4 && $nh > $headP) {
            $label = self::KELAS_NON;
            $yakin = $nh >= 6;
        } elseif ($topK !== null && $topS >= self::MIN_SKOR && $rasio >= self::MIN_RASIO && $headP > 0) {
            $label = $topK;
            $yakin = true;
        } elseif ($headP === 0) {
            if ($sumberSehat || $sehat >= 2) {
                $label = self::KELAS_UMUM;
                $yakin = $sumberSehat;
            } else {
                $label = self::KELAS_NON;
                $yakin = $nh > 0;
            }
        } else {
            $label = $topK ?? self::KELAS_UMUM;
            $yakin = false;
        }

        $penyakitUtama = null;
        if ($penyakitSkor !== [] && ! in_array($label, [self::KELAS_NON, self::KELAS_UMUM], true)) {
            usort($penyakitSkor, static fn (array $a, array $b): int => $b['skor'] <=> $a['skor']);
            $penyakitUtama = $penyakitSkor[0]['nama'];
        }

        return [
            'label_aturan' => $label,
            'yakin_aturan' => $yakin,
            'skor_teratas' => $topS,
            'skor_head' => $headP,
            'penyakit_utama' => $penyakitUtama,
            'penyakit_terdeteksi' => $detected,
        ];
    }

    private function countMatches(string $pattern, string $text): int
    {
        if ($text === '') {
            return 0;
        }

        $count = preg_match_all($pattern, $text);

        return $count === false ? 0 : $count;
    }
}
