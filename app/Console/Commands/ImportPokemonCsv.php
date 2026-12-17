<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportPokemonCsv extends Command
{
    protected $signature = 'trivia:import-pokemon-csv {--path=storage/app/Pokemon.csv} {--skip-mega}';
    protected $description = 'Import dataset Pokemon.csv ke tabel trivia_items';

    public function handle(): int
    {
        $path = base_path((string) $this->option('path'));
        $skipMega = (bool) $this->option('skip-mega');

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

        $count = 0;
        $now = now();

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < count($header)) {
                continue;
            }

            $data = array_combine($header, $row);
            $rawName = trim((string) ($data['Name'] ?? ''));
            if ($rawName === '') {
                continue;
            }

            $isMega = str_contains($rawName, 'Mega ');
            if ($skipMega && $isMega) {
                continue;
            }

            // Rapikan nama seperti "CharizardMega Charizard X" -> "Mega Charizard X"
            $name = $rawName;
            if (preg_match('/^.+?(Mega\s+.+)$/', $rawName, $m)) {
                $name = trim($m[1]);
            }

            $type1 = trim((string) ($data['Type 1'] ?? ''));
            $type2 = trim((string) ($data['Type 2'] ?? ''));
            $types = array_values(array_filter([$type1, $type2]));

            $total      = (int) ($data['Total'] ?? 0);
            $hp         = (int) ($data['HP'] ?? 0);
            $attack     = (int) ($data['Attack'] ?? 0);
            $defense    = (int) ($data['Defense'] ?? 0);
            $spAtk      = (int) ($data['Sp. Atk'] ?? 0);
            $spDef      = (int) ($data['Sp. Def'] ?? 0);
            $speed      = (int) ($data['Speed'] ?? 0);
            $generation = (int) ($data['Generation'] ?? 0);
            $legendary  = strtolower(trim((string) ($data['Legendary'] ?? 'false'))) === 'true';

            $pokedexId  = (int) ($data['#'] ?? 0);
            $slug       = Str::slug($name);

            $baseRarity = $this->estimateRarity($pokedexId, $legendary, $isMega, $generation);

            DB::table('trivia_items')->updateOrInsert(
                [
                    'domain' => 'pokemon',
                    'slug'   => $slug,
                ],
                [
                    'external_id' => $pokedexId,
                    'name'        => $name,
                    'aliases'     => json_encode($name !== $rawName ? [$rawName] : []),
                    'attributes'  => json_encode([
                        'types'        => $types,
                        'type_1'       => $type1,
                        'type_2'       => $type2 !== '' ? $type2 : null,
                        'type_count'   => count($types),
                        'total'        => $total,
                        'hp'           => $hp,
                        'attack'       => $attack,
                        'defense'      => $defense,
                        'sp_atk'       => $spAtk,
                        'sp_def'       => $spDef,
                        'speed'        => $speed,
                        'generation'   => $generation,
                        'is_legendary' => $legendary,
                        'is_mega'      => $isMega,
                    ]),
                    'base_rarity_score' => $baseRarity,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]
            );

            $count++;
        }

        fclose($handle);
        $this->info("Berhasil import {$count} Pokémon dari Pokemon.csv ke trivia_items.");

        return self::SUCCESS;
    }

    private function estimateRarity(int $pokedexId, bool $isLegendary, bool $isMega, int $gen): float
    {
        if ($isMega) {
            return 30.00;
        }
        if ($isLegendary) {
            return 28.00;
        }
        if ($pokedexId > 0 && $pokedexId <= 151) {
            return 38.00;
        }
        if ($gen >= 5) {
            return 72.00;
        }
        return 58.00;
    }
}
