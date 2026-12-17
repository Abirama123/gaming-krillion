<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportVctData extends Command
{
    protected $signature = 'trivia:import-vct {--dir=storage/app/vct}';
    protected $description = 'Import data Agent, Map, dan Tim VCT (2021–2026) ke tabel trivia_items';

    // Mapping role resmi untuk soal kategori role Agent
    private array $agentRoles = [
        'Astra'     => 'Controller',
        'Brimstone' => 'Controller',
        'Clove'     => 'Controller',
        'Harbor'    => 'Controller',
        'Omen'      => 'Controller',
        'Viper'     => 'Controller',
        'Breach'    => 'Initiator',
        'Fade'      => 'Initiator',
        'Gekko'     => 'Initiator',
        'KAY/O'     => 'Initiator',
        'Skye'      => 'Initiator',
        'Sova'      => 'Initiator',
        'Tejo'      => 'Initiator',
        'Iso'       => 'Duelist',
        'Jett'      => 'Duelist',
        'Neon'      => 'Duelist',
        'Phoenix'   => 'Duelist',
        'Raze'      => 'Duelist',
        'Reyna'     => 'Duelist',
        'Waylay'    => 'Duelist',
        'Yoru'      => 'Duelist',
        'Chamber'   => 'Sentinel',
        'Cypher'    => 'Sentinel',
        'Deadlock'  => 'Sentinel',
        'Killjoy'   => 'Sentinel',
        'Sage'      => 'Sentinel',
        'Vyse'      => 'Sentinel',
    ];

    public function handle(): int
    {
        $baseDir = base_path((string) $this->option('dir'));

        if (!is_dir($baseDir)) {
            $this->error("Folder tidak ditemukan: {$baseDir}");
            return self::FAILURE;
        }

        // Cari semua file teams_picked_agents.csv di dalam subfolder vct_20xx
        $files = glob($baseDir . DIRECTORY_SEPARATOR . 'vct_*' . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'teams_picked_agents.csv');
        if (empty($files)) {
            $files = glob($baseDir . DIRECTORY_SEPARATOR . 'vct_*' . DIRECTORY_SEPARATOR . 'teams_picked_agents.csv');
        }

        if (empty($files)) {
            $this->error("Tidak ada file teams_picked_agents.csv ditemukan di dalam {$baseDir}");
            return self::FAILURE;
        }

        sort($files);

        $agents = [];
        $maps   = [];
        $teams  = [];
        $seenMapGames = [];

        foreach ($files as $file) {
            $year = 0;
            if (preg_match('/vct_(20\d{2})/', $file, $m)) {
                $year = (int) $m[1];
            }

            $handle = fopen($file, 'r');
            if ($handle === false) {
                $this->warn("Gagal membuka file: {$file}");
                continue;
            }

            $header = fgetcsv($handle);
            if (!$header) {
                fclose($handle);
                continue;
            }

            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map('trim', $header);

            $rowsRead = 0;

            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) < count($header)) {
                    continue;
                }

                $data = array_combine($header, $row);
                $tournament = trim((string) ($data['Tournament'] ?? ''));
                $mapName    = trim((string) ($data['Map'] ?? ''));
                $gameId     = trim((string) ($data['Game ID'] ?? ''));
                $teamName   = trim((string) ($data['Team'] ?? ''));
                $result     = strtolower(trim((string) ($data['Result'] ?? '')));

                // Catat Map (deduplikasi per Game ID supaya 1 match tidak terhitung 2 kali)
                if ($mapName !== '') {
                    if (!isset($maps[$mapName])) {
                        $maps[$mapName] = ['games' => 0, 'years' => [], 'agents' => []];
                    }
                    $mapKey = "{$year}_{$gameId}_{$mapName}";
                    if ($gameId === '' || !isset($seenMapGames[$mapKey])) {
                        $maps[$mapName]['games']++;
                        if ($gameId !== '') {
                            $seenMapGames[$mapKey] = true;
                        }
                    }
                    if ($year > 0) {
                        $maps[$mapName]['years'][$year] = true;
                    }
                }

                // Catat Tim
                if ($teamName !== '') {
                    if (!isset($teams[$teamName])) {
                        $teams[$teamName] = [
                            'games'       => 0,
                            'wins'        => 0,
                            'years'       => [],
                            'tournaments' => [],
                            'maps'        => [],
                        ];
                    }
                    $teams[$teamName]['games']++;
                    if ($result === 'win') {
                        $teams[$teamName]['wins']++;
                    }
                    if ($year > 0) {
                        $teams[$teamName]['years'][$year] = true;
                    }
                    if ($tournament !== '') {
                        $teams[$teamName]['tournaments'][$tournament] = true;
                    }
                    if ($mapName !== '') {
                        $teams[$teamName]['maps'][$mapName] = true;
                    }
                }

                // Catat 5 Agent yang dipilih
                for ($i = 1; $i <= 5; $i++) {
                    $agentName = trim((string) ($data["Agent {$i}"] ?? ''));
                    if ($agentName === '' || strtolower($agentName) === 'nan') {
                        continue;
                    }

                    if (!isset($agents[$agentName])) {
                        $agents[$agentName] = [
                            'picks' => 0,
                            'wins'  => 0,
                            'maps'  => [],
                            'years' => [],
                        ];
                    }

                    $agents[$agentName]['picks']++;
                    if ($result === 'win') {
                        $agents[$agentName]['wins']++;
                    }
                    if ($mapName !== '') {
                        $agents[$agentName]['maps'][$mapName] = true;
                        $maps[$mapName]['agents'][$agentName] = true;
                    }
                    if ($year > 0) {
                        $agents[$agentName]['years'][$year] = true;
                    }
                }

                $rowsRead++;
            }

            fclose($handle);
            $this->line("Membaca " . basename(dirname($file, 2)) . " ({$rowsRead} baris)");
        }

        $now = now();

        // 1. Simpan Agent
        $maxAgentPicks = max(array_column($agents, 'picks') ?: [1]);
        foreach ($agents as $name => $stat) {
            $years = array_keys($stat['years']);
            sort($years);
            $role = $this->agentRoles[$name] ?? 'Unknown';

            DB::table('trivia_items')->updateOrInsert(
                ['domain' => 'valorant_agent', 'slug' => Str::slug($name)],
                [
                    'external_id' => null,
                    'name'        => $name,
                    'aliases'     => json_encode($name === 'KAY/O' ? ['kayo'] : []),
                    'attributes'  => json_encode([
                        'role'  => $role,
                        'picks' => $stat['picks'],
                        'wins'  => $stat['wins'],
                        'maps'  => array_keys($stat['maps']),
                        'years' => $years,
                    ]),
                    'base_rarity_score' => $this->calcRarity($stat['picks'], $maxAgentPicks),
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]
            );
        }

        // 2. Simpan Map
        $maxMapGames = max(array_column($maps, 'games') ?: [1]);
        foreach ($maps as $name => $stat) {
            $years = array_keys($stat['years']);
            sort($years);

            DB::table('trivia_items')->updateOrInsert(
                ['domain' => 'valorant_map', 'slug' => Str::slug($name)],
                [
                    'external_id' => null,
                    'name'        => $name,
                    'aliases'     => json_encode([]),
                    'attributes'  => json_encode([
                        'games'  => $stat['games'],
                        'years'  => $years,
                        'agents' => array_keys($stat['agents']),
                    ]),
                    'base_rarity_score' => $this->calcRarity($stat['games'], $maxMapGames),
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]
            );
        }

        // 3. Simpan Tim
        $maxTeamGames = max(array_column($teams, 'games') ?: [1]);
        foreach ($teams as $name => $stat) {
            $years = array_keys($stat['years']);
            sort($years);
            $tournaments = array_keys($stat['tournaments']);

            DB::table('trivia_items')->updateOrInsert(
                ['domain' => 'valorant_team', 'slug' => Str::slug($name)],
                [
                    'external_id' => null,
                    'name'        => $name,
                    'aliases'     => json_encode([]),
                    'attributes'  => json_encode([
                        'games'            => $stat['games'],
                        'wins'             => $stat['wins'],
                        'years'            => $years,
                        'tournaments'      => $tournaments,
                        'played_champions' => (bool) array_filter($tournaments, fn ($t) => stripos($t, 'Champions') !== false),
                        'played_masters'   => (bool) array_filter($tournaments, fn ($t) => stripos($t, 'Masters') !== false),
                    ]),
                    'base_rarity_score' => $this->calcRarity($stat['games'], $maxTeamGames),
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]
            );
        }

        Cache::forget('gk_valorant_index_v1');

        $this->info('Selesai import VCT!');
        $this->line('- valorant_agent: ' . count($agents));
        $this->line('- valorant_map:   ' . count($maps));
        $this->line('- valorant_team:  ' . count($teams));

        return self::SUCCESS;
    }

    private function calcRarity(int $count, int $maxCount): float
    {
        if ($count <= 0 || $maxCount <= 0) {
            return 98.00;
        }
        $raw = 100 - ((log10($count + 1) / log10($maxCount + 1)) * 88);
        return round(max(10, min(98, $raw)), 2);
    }
}
