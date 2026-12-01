<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class ArticleScraperService
{
    public function __construct(
        private readonly ArticleTextPreprocessor $preprocessor
    ) {}

    /**
     * @return array{
     *     url: string,
     *     sumber: string,
     *     judul: string,
     *     penulis: string|null,
     *     tanggal: string|null,
     *     tags: string,
     *     isi_artikel: string,
     *     isi_bersih: string
     * }
     */
    public function scrape(string $url): array
    {
        $url = trim($url);
        $this->validatePublicUrl($url);

        $response = Http::withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
        ])
            ->timeout(20)
            ->connectTimeout(10)
            ->withOptions(['allow_redirects' => ['max' => 5]])
            ->get($url);

        if ($response->failed()) {
            throw new RuntimeException(
                "Gagal mengambil halaman artikel (HTTP {$response->status()}). Situs mungkin memblokir akses otomatis—silakan gunakan mode Input Teks Manual."
            );
        }

        $html = $response->body();
        if (trim($html) === '') {
            throw new RuntimeException('Halaman artikel tidak mengembalikan konten HTML.');
        }

        // Guard against anti-bot / Cloudflare challenge pages
        if ($this->looksLikeBotChallenge($html)) {
            throw new RuntimeException(
                'Situs tujuan menampilkan halaman verifikasi/anti-bot sehingga isi artikel tidak bisa diambil otomatis. Gunakan mode Input Teks Manual untuk menyalin judul & isi artikel.'
            );
        }

        return $this->parseHtml($html, $url);
    }

    /**
     * @return array{
     *     url: string,
     *     sumber: string,
     *     judul: string,
     *     penulis: string|null,
     *     tanggal: string|null,
     *     tags: string,
     *     isi_artikel: string,
     *     isi_bersih: string
     * }
     */
    public function parseHtml(string $html, string $url): array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $sumber = $this->detectSourceName($host);

        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $encodedHtml = mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8');
        $dom->loadHTML('<?xml encoding="UTF-8">' . $encodedHtml, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($dom);
        $jsonLd = $this->extractJsonLd($xpath);

        $judul = $this->firstNonEmpty([
            $jsonLd['headline'] ?? null,
            $this->queryMeta($xpath, 'property', 'og:title'),
            $this->queryMeta($xpath, 'name', 'twitter:title'),
            $this->queryText($xpath, '//h1'),
            $this->queryText($xpath, '//title'),
        ]);

        // Clean portal suffix from title like " - DetikHealth" or " | KlikDokter"
        $judul = preg_replace('/\s*[\|\-–]\s*(detik[a-z]*|liputan6\.com|klikdokter|hellosehat|kompas\.com|antara\s*news|alodokter|halodoc).*$/iu', '', (string) $judul) ?? (string) $judul;
        $judul = trim(preg_replace('/\s+/u', ' ', $judul) ?? $judul);

        $penulis = $this->firstNonEmpty([
            $jsonLd['author'] ?? null,
            $this->queryMeta($xpath, 'name', 'author'),
            $this->queryMeta($xpath, 'property', 'article:author'),
        ]);

        $tanggal = $this->firstNonEmpty([
            $jsonLd['datePublished'] ?? null,
            $this->queryMeta($xpath, 'property', 'article:published_time'),
            $this->queryMeta($xpath, 'name', 'publishdate'),
            $this->queryMeta($xpath, 'name', 'pubdate'),
        ]);

        $tags = $this->firstNonEmpty([
            $this->queryMeta($xpath, 'name', 'keywords'),
            $this->queryMeta($xpath, 'name', 'news_keywords'),
            $this->queryMeta($xpath, 'property', 'article:tag'),
        ]) ?? '';

        // Remove noise nodes before extracting body paragraphs
        $this->removeNoiseNodes($xpath);

        $paragraphs = $this->extractParagraphs($xpath, $host);
        $isiArtikel = trim(preg_replace('/\s+/u', ' ', implode(' ', $paragraphs)) ?? '');

        if (mb_strlen($isiArtikel) < 120 && ! empty($jsonLd['articleBody'])) {
            $isiArtikel = trim(preg_replace('/\s+/u', ' ', (string) $jsonLd['articleBody']) ?? '');
        }

        if (mb_strlen($isiArtikel) < 120) {
            $metaDesc = $this->firstNonEmpty([
                $this->queryMeta($xpath, 'property', 'og:description'),
                $this->queryMeta($xpath, 'name', 'description'),
            ]);
            if ($metaDesc !== null) {
                $isiArtikel = trim($isiArtikel . ' ' . $metaDesc);
            }
        }

        if ($judul === '' && mb_strlen($isiArtikel) < 80) {
            throw new RuntimeException(
                'Konten artikel tidak dapat diekstrak dari URL tersebut (kemungkinan dirender via JavaScript/SPA). Silakan gunakan mode Input Teks Manual.'
            );
        }

        $isiBersih = $this->preprocessor->hapusBoilerplate($isiArtikel);

        return [
            'url' => $url,
            'sumber' => $sumber,
            'judul' => $judul !== '' ? $judul : 'Artikel Tanpa Judul',
            'penulis' => $penulis,
            'tanggal' => $tanggal,
            'tags' => $tags,
            'isi_artikel' => $isiArtikel,
            'isi_bersih' => $isiBersih,
        ];
    }

    private function validatePublicUrl(string $url): void
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('Format URL tidak valid. Pastikan diawali dengan http:// atau https://');
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('URL harus menggunakan protokol http:// atau https://.');
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.local')) {
            throw new RuntimeException('URL lokal/internal tidak diizinkan untuk pengambilan artikel.');
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            $isPublic = filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
            if ($isPublic === false) {
                throw new RuntimeException('Alamat IP tujuan termasuk jaringan privat dan tidak diizinkan.');
            }
        }
    }

    private function looksLikeBotChallenge(string $html): bool
    {
        $lower = mb_strtolower($html, 'UTF-8');

        return str_contains($lower, 'cf-browser-verification')
            || str_contains($lower, 'challenge-platform')
            || str_contains($lower, 'g-recaptcha')
            || str_contains($lower, 'just a moment...');
    }

    public function detectSourceName(string $host): string
    {
        if (str_contains($host, 'detik.com')) {
            return 'Detik';
        }
        if (str_contains($host, 'liputan6.com')) {
            return 'Liputan6';
        }
        if (str_contains($host, 'hellosehat.com')) {
            return 'HelloSehat';
        }
        if (str_contains($host, 'klikdokter.com')) {
            return 'KlikDokter';
        }
        if (str_contains($host, 'antaranews.com')) {
            return 'AntaraNews';
        }
        if (str_contains($host, 'kompas.com')) {
            return 'Kompas';
        }
        if (str_contains($host, 'alodokter.com')) {
            return 'Alodokter';
        }
        if (str_contains($host, 'halodoc.com')) {
            return 'Halodoc';
        }

        return preg_replace('/^www\./', '', $host) ?: 'Portal Berita';
    }

    /**
     * @return array<string, string>
     */
    private function extractJsonLd(\DOMXPath $xpath): array
    {
        $result = [];
        $nodes = $xpath->query('//script[@type="application/ld+json"]');
        if ($nodes === false) {
            return $result;
        }

        foreach ($nodes as $node) {
            $decoded = json_decode(trim($node->textContent), true);
            if (! is_array($decoded)) {
                continue;
            }

            $items = isset($decoded[0]) ? $decoded : ($decoded['@graph'] ?? [$decoded]);
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                if (empty($result['headline']) && ! empty($item['headline']) && is_string($item['headline'])) {
                    $result['headline'] = $item['headline'];
                }
                if (empty($result['articleBody']) && ! empty($item['articleBody']) && is_string($item['articleBody'])) {
                    $result['articleBody'] = $item['articleBody'];
                }
                if (empty($result['datePublished']) && ! empty($item['datePublished']) && is_string($item['datePublished'])) {
                    $result['datePublished'] = $item['datePublished'];
                }
                if (empty($result['author']) && ! empty($item['author'])) {
                    if (is_string($item['author'])) {
                        $result['author'] = $item['author'];
                    } elseif (is_array($item['author']['name'] ?? null) === false && ! empty($item['author']['name'])) {
                        $result['author'] = (string) $item['author']['name'];
                    } elseif (isset($item['author'][0]['name'])) {
                        $result['author'] = (string) $item['author'][0]['name'];
                    }
                }
            }
        }

        return $result;
    }

    private function removeNoiseNodes(\DOMXPath $xpath): void
    {
        $noiseQueries = [
            '//script',
            '//style',
            '//noscript',
            '//iframe',
            '//svg',
            '//nav',
            '//footer',
            '//aside',
            '//*[contains(@class, "baca-juga") or contains(@class, "bacajuga") or contains(@class, "related") or contains(@class, "komentar") or contains(@class, "comment") or contains(@class, "sidebar") or contains(@class, "ads") or contains(@class, "advert")]',
        ];

        foreach ($noiseQueries as $query) {
            $nodes = $xpath->query($query);
            if ($nodes === false) {
                continue;
            }
            foreach ($nodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    private function extractParagraphs(\DOMXPath $xpath, string $host): array
    {
        $selectors = [];

        if (str_contains($host, 'detik.com')) {
            $selectors[] = '//*[contains(@class, "detail__body-text")]//p';
        } elseif (str_contains($host, 'liputan6.com')) {
            $selectors[] = '//*[contains(@class, "article-content-body__item-content")]//p';
        } elseif (str_contains($host, 'klikdokter.com')) {
            $selectors[] = '//article//p';
            $selectors[] = '//*[contains(@class, "article")]//p';
        } elseif (str_contains($host, 'hellosehat.com')) {
            $selectors[] = '//article//p';
            $selectors[] = '//*[contains(@class, "entry-content")]//p';
        } elseif (str_contains($host, 'antaranews.com')) {
            $selectors[] = '//*[contains(@class, "post-content")]//p';
        } elseif (str_contains($host, 'kompas.com')) {
            $selectors[] = '//*[contains(@class, "read__content")]//p';
        }

        $selectors[] = '//article//p';
        $selectors[] = '//main//p';
        $selectors[] = '//p';

        foreach ($selectors as $query) {
            $nodes = $xpath->query($query);
            if ($nodes === false || $nodes->length === 0) {
                continue;
            }

            $paragraphs = [];
            foreach ($nodes as $node) {
                $text = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
                if (mb_strlen($text) < 25) {
                    continue;
                }
                if (preg_match('/^(baca juga|lihat juga|artikel lainnya|simak video|iklan|advertisement)/iu', $text)) {
                    continue;
                }
                $paragraphs[] = $text;
            }

            if (count($paragraphs) >= 2 || mb_strlen(implode(' ', $paragraphs)) >= 200) {
                return $paragraphs;
            }
        }

        return [];
    }

    private function queryMeta(\DOMXPath $xpath, string $attr, string $value): ?string
    {
        $nodes = $xpath->query(sprintf('//meta[@%s="%s"]/@content', $attr, $value));
        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $content = trim((string) $nodes->item(0)?->nodeValue);

        return $content !== '' ? $content : null;
    }

    private function queryText(\DOMXPath $xpath, string $query): ?string
    {
        $nodes = $xpath->query($query);
        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $text = trim(preg_replace('/\s+/u', ' ', (string) $nodes->item(0)?->textContent) ?? '');

        return $text !== '' ? $text : null;
    }

    /**
     * @param  array<int, string|null>  $candidates
     */
    private function firstNonEmpty(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if ($candidate !== null && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }
}
