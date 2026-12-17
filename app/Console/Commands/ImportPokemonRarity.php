<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ImportPokemonRarity extends Command
{
    protected $signature = 'trivia:import-pokemon-rarity {--path=storage/app/df_ranked.csv}';
    protected $description = 'Update base_rarity_score Pokémon di trivia_items berdasarkan voting df_ranked.csv (Gen 1–6)';

    public function handle(): int
    {
        $path = base_path((string) $this->option('path'));

        if (!is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");
            return self::FAILURE;
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            $this->error("Gagal membuka file: {$path}");
            return self::FAILURE;
        }

        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            $this->error('Header CSV kosong atau tidak valid.');
            return self::FAILURE;
        }

        // Bersihkan BOM UTF-8 jika ada
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);

        $votesById = [];
        $maxVotes = 0.0;

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < count($header)) {
                continue;
            }

            $data = array_combine($header, $row);
            $generation = (int) ($data['generation'] ?? 0);

            // Samakan cakupan dengan Pokemon.csv (Gen 1–6)
            if ($generation < 1 || $generation > 6) {
                continue;
            }

            // Kolom pertama (Unnamed: 0) adalah nomor Pokédex
            $pokedexId = (int) ($data['Unnamed: 0'] ?? $data[''] ?? 0);
            if ($pokedexId <= 0) {
                continue;
            }

            $votes = max(0.0, (float) ($data['votes'] ?? 0));
            $votesById[$pokedexId] = $votes;

            if ($votes > $maxVotes) {
                $maxVotes = $votes;
            }
        }

        fclose($handle);

        if (empty($votesById) || $maxVotes <= 0) {
            $this->error('Data voting Gen 1–6 tidak ditemukan atau format kolom tidak sesuai.');
            return self::FAILURE;
        }

        $logMax = log10($maxVotes + 1);
        $updated = 0;
        $now = now();

        foreach ($votesById as $pokedexId => $votes) {
            // Skala logaritma terbalik: makin populer, makin kecil skor rarity
            $rawScore = 100 - ((log10($votes + 1) / $logMax) * 88);
            $rarityScore = round(max(10, min(98, $rawScore)), 2);

            $affected = DB::table('trivia_items')
                ->where('domain', 'pokemon')
                ->where('external_id', $pokedexId)
                ->update([
                    'base_rarity_score' => $rarityScore,
                    'updated_at'        => $now,
                ]);

            $updated += $affected;
        }

        Cache::forget('gk_pokemon_index_v1');
        Cache::forget('gk_pokemon_index_v2');

        $this->info("Selesai! {$updated} baris Pokémon (termasuk Mega/form) berhasil diperbarui dari " . count($votesById) . ' Pokédex ID.');

        return self::SUCCESS;
    }
}
