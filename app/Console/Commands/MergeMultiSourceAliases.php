<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MergeMultiSourceAliases extends Command
{
    protected $signature = 'trivia:merge-sources {--file=storage/app/sources/enrichment.json}';
    protected $description = 'Gabungkan alias & atribut dari IGDB/Wikidata/Steam/Wiki ke trivia_items memakai normalisasi judul';

    public function handle(): int
    {
        $path = base_path((string) $this->option('file'));
        if (!file_exists($path)) {
            $this->error("File tidak ditemukan: {$path}");
            $this->line('Format JSON: [{"domain":"valorant_team","name":"Team Vitality","aliases":["Vitality","VIT"],"attributes":{}}]');
            return self::FAILURE;
        }

        $entries = json_decode((string) file_get_contents($path), true);
        if (!is_array($entries)) {
            $this->error('Format JSON tidak valid.');
            return self::FAILURE;
        }

        $updated = 0;
        $inserted = 0;

        foreach ($entries as $entry) {
            $domain = trim((string) ($entry['domain'] ?? 'game'));
            $name   = trim((string) ($entry['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $normName = $this->normalizeTitle($name);
            $newAliases = array_filter(array_map('trim', $entry['aliases'] ?? []));
            $newAttrs   = is_array($entry['attributes'] ?? null) ? $entry['attributes'] : [];

            // Cari item yang sudah ada berdasarkan domain + normalisasi nama
            $existing = DB::table('trivia_items')
                ->where('domain', $domain)
                ->get()
                ->first(fn ($row) => $this->normalizeTitle($row->name) === $normName);

            if ($existing) {
                $currAliases = json_decode((string) ($existing->aliases ?? '[]'), true) ?: [];
                $currAttrs   = json_decode((string) ($existing->attributes ?? '{}'), true) ?: [];

                $mergedAliases = array_values(array_unique(array_merge($currAliases, $newAliases)));
                $mergedAttrs   = array_merge($currAttrs, $newAttrs);

                DB::table('trivia_items')
                    ->where('id', $existing->id)
                    ->update([
                        'aliases'    => json_encode($mergedAliases),
                        'attributes' => json_encode($mergedAttrs),
                        'updated_at' => now(),
                    ]);
                $updated++;
            } else {
                DB::table('trivia_items')->insert([
                    'domain'            => $domain,
                    'slug'              => Str::slug($name),
                    'external_id'       => null,
                    'name'              => $name,
                    'aliases'           => json_encode(array_values(array_unique($newAliases))),
                    'attributes'        => json_encode($newAttrs),
                    'base_rarity_score' => (float) ($entry['base_rarity_score'] ?? 60.0),
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);
                $inserted++;
            }
        }

        Cache::forget('gk_pokemon_index_v2');
        Cache::forget('gk_valorant_index_v1');
        Cache::forget('gk_general_games_index_v1');

        $this->info("Selesai merge sumber! Diperbarui: {$updated}, Ditambahkan: {$inserted}");
        return self::SUCCESS;
    }

    private function normalizeTitle(string $value): string
    {
        $ascii = Str::ascii(strtolower(trim($value)));
        return preg_replace('/[^a-z0-9]+/', '', $ascii) ?? '';
    }
}
