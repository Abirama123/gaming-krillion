<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GameDataSeeder extends Seeder
{
    public function run(): void
    {
        // Nonaktifkan query log agar RAM tidak penuh saat impor ratusan ribu baris
        DB::disableQueryLog();

        $gamesPath = database_path('data/games_clean.csv');
        $tagsPath = database_path('data/game_tags_clean.csv');

        // 1. IMPOR TABEL GAMES
        $this->command->info('Mengimpor data games...');
        if (($handle = fopen($gamesPath, 'r')) !== false) {
            $header = fgetcsv($handle);
            $batch = [];
            $now = now();

            while (($row = fgetcsv($handle)) !== false) {
                $data = array_combine($header, $row);
                $steamAppId = (int) $data['steam_app_id'];

                // Fallback jika slug kosong (judul berkarakter non-ASCII)
                $slug = trim($data['slug'] ?? '');
                if ($slug === '') {
                    $slug = 'game-' . $steamAppId;
                }

                $batch[] = [
                    'steam_app_id'      => $steamAppId,
                    'title'             => $data['title'],
                    'slug'              => $slug,
                    'release_year'      => (int) $data['release_year'],
                    'developers'        => $data['developers'] !== '' ? $data['developers'] : null,
                    'publishers'        => $data['publishers'] !== '' ? $data['publishers'] : null,
                    'genres'            => $data['genres'] !== '' ? $data['genres'] : null,
                    'metacritic_score'  => (int) $data['metacritic_score'],
                    'total_reviews'     => (int) $data['total_reviews'],
                    'base_rarity_score' => (float) $data['base_rarity_score'],
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];

                if (count($batch) >= 500) {
                    DB::table('games')->insertOrIgnore($batch);
                    $batch = [];
                }
            }

            if (!empty($batch)) {
                DB::table('games')->insertOrIgnore($batch);
            }
            fclose($handle);
        }

        // Ambil mapping steam_app_id => game_id untuk relasi tag
        $gameMap = DB::table('games')->pluck('id', 'steam_app_id')->toArray();

             // 2. IMPOR TABEL TAGS & PIVOT GAME_TAG (Hemat Memori - 2 Pass)
        $this->command->info('Mengimpor data tags...');
        if (($handle = fopen($tagsPath, 'r')) !== false) {
            fgetcsv($handle); // Lewati header
            $uniqueTags = [];

            // Pass 1: Kumpulkan nama tag unik saja (cuma ~534 item, sangat ringan)
            while (($row = fgetcsv($handle)) !== false) {
                $tagName = trim($row[1] ?? '');
                if ($tagName !== '') {
                    $uniqueTags[$tagName] = true;
                }
            }
            fclose($handle);

            // Masukkan daftar tag unik ke tabel tags
            $now = now();
            $tagRows = [];
            foreach (array_keys($uniqueTags) as $tagName) {
                $tagRows[] = [
                    'name'       => $tagName,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($tagRows, 500) as $chunk) {
                DB::table('tags')->insertOrIgnore($chunk);
            }
        }

        // Ambil mapping tag_name => tag_id
        $tagMap = DB::table('tags')->pluck('id', 'name')->toArray();

        // Pass 2: Baca ulang CSV dan langsung insert per 1000 baris tanpa ditumpuk di RAM
        $this->command->info('Mengimpor relasi game_tag...');
        if (($handle = fopen($tagsPath, 'r')) !== false) {
            fgetcsv($handle); // Lewati header
            $pivotBatch = [];

            while (($row = fgetcsv($handle)) !== false) {
                $steamAppId = (int) $row[0];
                $tagName = trim($row[1] ?? '');

                if ($tagName === '' || !isset($gameMap[$steamAppId]) || !isset($tagMap[$tagName])) {
                    continue;
                }

                $pivotBatch[] = [
                    'game_id' => $gameMap[$steamAppId],
                    'tag_id'  => $tagMap[$tagName],
                ];

                if (count($pivotBatch) >= 1000) {
                    DB::table('game_tag')->insertOrIgnore($pivotBatch);
                    $pivotBatch = []; // Kosongkan RAM setiap 1000 baris
                }
            }

            if (!empty($pivotBatch)) {
                DB::table('game_tag')->insertOrIgnore($pivotBatch);
            }
            fclose($handle);
        }

        $this->command->info('Selesai! Semua data game dan tag berhasil diimpor.');

    }
}
