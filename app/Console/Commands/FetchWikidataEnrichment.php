<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class FetchWikidataEnrichment extends Command
{
    protected $signature = 'trivia:fetch-wikidata
                            {--query= : Cari satu judul game spesifik (opsional)}
                            {--limit=50 : Maksimal jumlah game yang diambil dari tabel games}
                            {--output=storage/app/sources/enrichment.json : Path file output JSON}';

    protected $description = 'Tarik alias, developer, publisher, tahun rilis, dan platform dari Wikidata SPARQL ke enrichment.json';

    public function handle(): int
    {
        $outputPath = base_path((string) $this->option('output'));
        $directory  = dirname($outputPath);
        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        // Muat isi enrichment.json lama supaya tidak menimpa data manual / sumber lain
        $existingEntries = [];
        if (File::exists($outputPath)) {
            $decoded = json_decode(File::get($outputPath), true);
            if (is_array($decoded)) {
                $existingEntries = $decoded;
            }
        }

        $singleQuery = trim((string) $this->option('query'));
        $limit       = max(1, (int) $this->option('limit'));

        if ($singleQuery !== '') {
            $titles = [$singleQuery];
        } elseif (Schema::hasTable('games')) {
            $query = DB::table('games');

            // Prioritaskan game populer terlebih dahulu
            if (Schema::hasColumn('games', 'total_reviews')) {
                $query->orderByDesc('total_reviews');
            }

            $titles = $query->limit($limit)
                ->pluck('title')
                ->filter()
                ->values()
                ->all();
        } else {
            $this->error('Tabel `games` tidak ditemukan. Gunakan opsi --query="Judul Game".');
            return self::FAILURE;
        }

        $fetched = 0;

        foreach ($titles as $rawTitle) {
            $rawTitle = trim((string) $rawTitle);
            if ($rawTitle === '') {
                continue;
            }

            $cleanedTitle = $this->cleanTitleForSearch($rawTitle);
            if ($cleanedTitle === '') {
                continue;
            }

            $result = $this->queryWikidata($cleanedTitle);

            // Jika gagal dan judul awalnya berbeda, coba sekali lagi dengan judul asli
            if (!$result && strcasecmp($cleanedTitle, $rawTitle) !== 0) {
                $result = $this->queryWikidata($rawTitle);
            }

            if (!$result) {
                $labelInfo = $cleanedTitle !== $rawTitle
                    ? "{$rawTitle} (dicari: {$cleanedTitle})"
                    : $rawTitle;
                $this->line("- Tidak ditemukan di Wikidata: {$labelInfo}");
                usleep(400000);
                continue;
            }

            $row   = $result;
            $label = trim((string) ($row['itemLabel']['value'] ?? $cleanedTitle));
            $uri   = (string) ($row['item']['value'] ?? '');
            $qid   = $uri !== '' ? basename($uri) : null;

            $splitPipe = static function (?string $raw): array {
                if (!$raw) {
                    return [];
                }
                return array_values(array_unique(array_filter(array_map('trim', explode('|', $raw)))));
            };

            $aliases = $splitPipe($row['aliases']['value'] ?? null);

            // Simpan judul asli Steam sebagai alias jika berbeda dari nama Wikidata
            if (strcasecmp($rawTitle, $label) !== 0) {
                $aliases[] = $rawTitle;
            }
            if (strcasecmp($cleanedTitle, $label) !== 0) {
                $aliases[] = $cleanedTitle;
            }

            $aliases = array_values(array_unique(array_filter(
                $aliases,
                fn ($a) => strcasecmp($a, $label) !== 0
            )));

            $releaseYear = isset($row['releaseYear']['value']) && $row['releaseYear']['value'] !== ''
                ? (int) $row['releaseYear']['value']
                : null;

            $entry = [
                'domain'     => 'game',
                'name'       => $label,
                'aliases'    => $aliases,
                'attributes' => [
                    'wikidata_id'  => $qid,
                    'release_year' => $releaseYear,
                    'developers'   => $splitPipe($row['developers']['value'] ?? null),
                    'publishers'   => $splitPipe($row['publishers']['value'] ?? null),
                    'genres'       => $splitPipe($row['genres']['value'] ?? null),
                    'platforms'    => $splitPipe($row['platforms']['value'] ?? null),
                    'source'       => 'wikidata',
                ],
            ];

            // Gabungkan jika sudah ada item dengan domain & nama yang sama di enrichment.json
            $foundIdx = null;
            foreach ($existingEntries as $idx => $item) {
                if (
                    ($item['domain'] ?? '') === 'game' &&
                    strcasecmp((string) ($item['name'] ?? ''), $entry['name']) === 0
                ) {
                    $foundIdx = $idx;
                    break;
                }
            }

            if ($foundIdx !== null) {
                $existingEntries[$foundIdx]['aliases'] = array_values(array_unique(array_merge(
                    $existingEntries[$foundIdx]['aliases'] ?? [],
                    $entry['aliases']
                )));
                $existingEntries[$foundIdx]['attributes'] = array_merge(
                    $existingEntries[$foundIdx]['attributes'] ?? [],
                    $entry['attributes']
                );
            } else {
                $existingEntries[] = $entry;
            }

            $fetched++;
            $yearText = $releaseYear ?: '-';
            $this->info("+ {$entry['name']} ({$yearText}) — " . count($entry['aliases']) . ' alias');

            // Jeda ringan supaya sopan terhadap rate limit Wikidata
            usleep(500000);
        }

        File::put(
            $outputPath,
            json_encode($existingEntries, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        $this->info("Selesai! {$fetched} game disimpan ke {$outputPath}");
        $this->line('Lanjutkan dengan: php artisan trivia:merge-sources');

        return self::SUCCESS;
    }

    /**
     * Bersihkan prefix dalam kurung siku [Publisher] dan suffix setelah pipe "| ..."
     * Contoh: "[Chilla's Art] Aka Manto | 赤マント" -> "Aka Manto"
     */
    private function cleanTitleForSearch(string $title): string
    {
        $clean = preg_replace('/^\[[^\]]+\]\s*/u', '', $title) ?? $title;
        $clean = preg_replace('/\s*\|.*$/u', '', $clean) ?? $clean;
        $clean = preg_replace('/\s{2,}/', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Kirim SPARQL query ke Wikidata untuk satu judul game.
     */
    private function queryWikidata(string $title): ?array
    {
        $escaped = addslashes($title);

        // Q7889 = video game
        $sparql = <<<SPARQL
SELECT ?item ?itemLabel
       (GROUP_CONCAT(DISTINCT ?altLabel; separator="|") AS ?aliases)
       (GROUP_CONCAT(DISTINCT ?devLabel; separator="|") AS ?developers)
       (GROUP_CONCAT(DISTINCT ?pubLabel; separator="|") AS ?publishers)
       (GROUP_CONCAT(DISTINCT ?platLabel; separator="|") AS ?platforms)
       (GROUP_CONCAT(DISTINCT ?genreLabel; separator="|") AS ?genres)
       (MIN(YEAR(?pubDate)) AS ?releaseYear)
WHERE {
  ?item wdt:P31/wdt:P279* wd:Q7889 .
  ?item rdfs:label "{$escaped}"@en .
  OPTIONAL { ?item skos:altLabel ?altLabel . FILTER(LANG(?altLabel) IN ("en", "id")) }
  OPTIONAL { ?item wdt:P178 ?dev . ?dev rdfs:label ?devLabel . FILTER(LANG(?devLabel) = "en") }
  OPTIONAL { ?item wdt:P123 ?pub . ?pub rdfs:label ?pubLabel . FILTER(LANG(?pubLabel) = "en") }
  OPTIONAL { ?item wdt:P400 ?plat . ?plat rdfs:label ?platLabel . FILTER(LANG(?platLabel) = "en") }
  OPTIONAL { ?item wdt:P136 ?genre . ?genre rdfs:label ?genreLabel . FILTER(LANG(?genreLabel) = "en") }
  OPTIONAL { ?item wdt:P577 ?pubDate . }
  SERVICE wikibase:label { bd:serviceParam wikibase:language "en,id". }
}
GROUP BY ?item ?itemLabel
LIMIT 1
SPARQL;

        $response = Http::timeout(15)
            ->withHeaders([
                'User-Agent' => 'GamingKrillionBot/1.0 (local-dev; laravel)',
                'Accept'     => 'application/sparql-results+json',
            ])
            ->get('https://query.wikidata.org/sparql', [
                'query' => $sparql,
            ]);

        if (!$response->successful()) {
            $this->warn("Gagal mengambil '{$title}' (HTTP {$response->status()})");
            sleep(1);
            return null;
        }

        $bindings = $response->json('results.bindings', []);
        return $bindings[0] ?? null;
    }
}
