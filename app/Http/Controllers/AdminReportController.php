<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminReportController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->query('status', 'pending');
        if (!in_array($status, ['pending', 'approved', 'rejected', 'all'], true)) {
            $status = 'pending';
        }

        $query = DB::table('answer_reports as r')
            ->leftJoin('prompts as p', 'p.id', '=', 'r.prompt_id')
            ->select([
                'r.*',
                'p.filter_value',
            ])
            ->orderByDesc('r.created_at');

        if ($status !== 'all') {
            $query->where('r.status', $status);
        }

        $reports = $query->paginate(20)->withQueryString();

        $counts = [
            'pending'  => DB::table('answer_reports')->where('status', 'pending')->count(),
            'approved' => DB::table('answer_reports')->where('status', 'approved')->count(),
            'rejected' => DB::table('answer_reports')->where('status', 'rejected')->count(),
            'all'      => DB::table('answer_reports')->count(),
        ];

        return view('admin.reports', compact('reports', 'counts', 'status'));
    }

    public function approve(Request $request, int $id)
    {
        $report = DB::table('answer_reports')->where('id', $id)->first();
        if (!$report) {
            return back()->with('error', "Laporan #{$id} tidak ditemukan.");
        }

        $prompt = DB::table('prompts')->where('id', $report->prompt_id)->first();

        $targetName = trim((string) $request->input('target_name', ''));
        $rarityScore = $request->filled('rarity_score')
            ? max(1.0, min(100.0, (float) $request->input('rarity_score')))
            : ($report->ai_rarity_score !== null ? (float) $report->ai_rarity_score : null);

        $effectiveName = $targetName !== ''
            ? $targetName
            : trim((string) ($report->ai_matched_name ?: $report->submitted_answer));

        $filterType  = (string) ($prompt->filter_type ?? $report->filter_type ?? '');
        $filterValue = (string) ($prompt->filter_value ?? '');

        $actionMessage = '';

        if ($effectiveName !== '') {
            $result = $this->upsertTriviaItemOrAlias(
                $effectiveName,
                (string) $report->submitted_answer,
                $filterType,
                $filterValue,
                $rarityScore
            );

            $actionMessage = match ($result) {
                'alias_added'    => " & ditambahkan sebagai alias untuk \"{$effectiveName}\".",
                'item_created'   => " & item baru \"{$effectiveName}\" otomatis ditambahkan ke trivia_items.",
                'missing_domain' => " (tapi \"{$effectiveName}\" belum ada di trivia_items domain Pokémon/Valorant — hanya status yang diubah).",
                default          => '',
            };
        }

        DB::table('answer_reports')
            ->where('id', $id)
            ->update([
                'status'          => 'approved',
                'ai_matched_name' => $effectiveName !== '' ? $effectiveName : $report->ai_matched_name,
                'ai_rarity_score' => $rarityScore,
                'updated_at'      => now(),
            ]);

        return back()->with('success', "Laporan #{$id} (\"{$report->submitted_answer}\") disetujui{$actionMessage}");
    }

    public function reject(int $id)
    {
        $report = DB::table('answer_reports')->where('id', $id)->first();
        if (!$report) {
            return back()->with('error', "Laporan #{$id} tidak ditemukan.");
        }

        DB::table('answer_reports')
            ->where('id', $id)
            ->update([
                'status'     => 'rejected',
                'updated_at' => now(),
            ]);

        return back()->with('success', "Laporan #{$id} (\"{$report->submitted_answer}\") ditolak.");
    }

    public function runAiCheck()
    {
        Artisan::call('trivia:verify-reports', ['--limit' => 5]);
        $output = trim(Artisan::output());

        return back()->with('ai_output', $output !== '' ? $output : 'Tidak ada laporan baru untuk dicek.');
    }

    private function upsertTriviaItemOrAlias(
        string $matchedName,
        string $newAlias,
        string $filterType,
        string $filterValue,
        ?float $rarityScore
    ): string {
        $normTarget = preg_replace('/[^a-z0-9]+/', '', Str::ascii(strtolower($matchedName))) ?? '';

        $domainFilter = match (true) {
            str_starts_with($filterType, 'pokemon_')        => ['pokemon'],
            str_starts_with($filterType, 'valorant_agent_') => ['valorant_agent'],
            str_starts_with($filterType, 'valorant_map_')   => ['valorant_map'],
            str_starts_with($filterType, 'valorant_team_')  => ['valorant_team'],
            default                                         => null,
        };

        $query = DB::table('trivia_items');
        if ($domainFilter) {
            $query->whereIn('domain', $domainFilter);
        }

        $item = $query->get(['id', 'name', 'aliases'])->first(function ($row) use ($normTarget) {
            $normName = preg_replace('/[^a-z0-9]+/', '', Str::ascii(strtolower($row->name))) ?? '';
            return $normName === $normTarget;
        });

        // 1. Jika sudah ada di trivia_items, cukup tambahkan alias
        if ($item) {
            $aliases = json_decode((string) ($item->aliases ?? '[]'), true) ?: [];
            if ($newAlias !== '' && !in_array($newAlias, $aliases, true)) {
                $aliases[] = $newAlias;
            }

            DB::table('trivia_items')
                ->where('id', $item->id)
                ->update([
                    'aliases'    => json_encode(array_values(array_unique($aliases))),
                    'updated_at' => now(),
                ]);

            $this->clearTriviaCaches();
            return 'alias_added';
        }

        // 2. Untuk Pokémon/Valorant, jangan buat item kosong karena butuh atribut lengkap
        if ($domainFilter !== null) {
            return 'missing_domain';
        }

        // 3. Untuk Game Umum: coba salin atribut dari tabel games jika ada
        $attributes = [
            'release_year'     => null,
            'developers'       => '',
            'publishers'       => '',
            'genres'           => '',
            'platforms'        => '',
            'stores'           => '',
            'esrb_rating'      => '',
            'playtime'         => null,
            'metacritic_score' => null,
            'total_reviews'    => 0,
        ];

        $finalRarity = $rarityScore ?? 50.0;

        if (Schema::hasTable('games')) {
            $gameRow = DB::table('games')->get([
                'title',
                'release_year',
                'developers',
                'publishers',
                'genres',
                'platforms',
                'stores',
                'esrb_rating',
                'playtime',
                'metacritic_score',
                'total_reviews',
                'base_rarity_score',
            ])->first(function ($row) use ($normTarget) {
                $normTitle = preg_replace('/[^a-z0-9]+/', '', Str::ascii(strtolower((string) $row->title))) ?? '';
                return $normTitle === $normTarget;
            });

            if ($gameRow) {
                $attributes = [
                    'release_year'     => $gameRow->release_year !== null ? (int) $gameRow->release_year : null,
                    'developers'       => (string) ($gameRow->developers ?? ''),
                    'publishers'       => (string) ($gameRow->publishers ?? ''),
                    'genres'           => (string) ($gameRow->genres ?? ''),
                    'platforms'        => (string) ($gameRow->platforms ?? ''),
                    'stores'           => (string) ($gameRow->stores ?? ''),
                    'esrb_rating'      => (string) ($gameRow->esrb_rating ?? ''),
                    'playtime'         => $gameRow->playtime !== null ? (float) $gameRow->playtime : null,
                    'metacritic_score' => $gameRow->metacritic_score !== null ? (float) $gameRow->metacritic_score : null,
                    'total_reviews'    => (int) ($gameRow->total_reviews ?? 0),
                ];
                if ($rarityScore === null && $gameRow->base_rarity_score !== null) {
                    $finalRarity = (float) $gameRow->base_rarity_score;
                }
            }
        }

        // 4. Pastikan atribut memenuhi syarat filter soal yang dilaporkan
        $trimmedValue = trim($filterValue);
        if ($trimmedValue !== '') {
            switch ($filterType) {
                case 'developer':
                    $attributes['developers'] = $this->appendCsvValue((string) $attributes['developers'], $trimmedValue);
                    break;
                case 'publisher':
                    $attributes['publishers'] = $this->appendCsvValue((string) $attributes['publishers'], $trimmedValue);
                    break;
                case 'platform':
                    $attributes['platforms'] = $this->appendCsvValue((string) $attributes['platforms'], $trimmedValue);
                    break;
                case 'store':
                    $attributes['stores'] = $this->appendCsvValue((string) $attributes['stores'], $trimmedValue);
                    break;
                case 'tag':
                    $attributes['genres'] = $this->appendCsvValue((string) $attributes['genres'], $trimmedValue);
                    break;
                case 'esrb':
                    $attributes['esrb_rating'] = $trimmedValue;
                    break;
                case 'metacritic_min':
                    if ($attributes['metacritic_score'] === null || (float) $attributes['metacritic_score'] < (float) $trimmedValue) {
                        $attributes['metacritic_score'] = (float) $trimmedValue;
                    }
                    break;
                case 'playtime_min':
                    if ($attributes['playtime'] === null || (float) $attributes['playtime'] < (float) $trimmedValue) {
                        $attributes['playtime'] = (float) $trimmedValue;
                    }
                    break;
                case 'year_exact':
                    $attributes['release_year'] = (int) $trimmedValue;
                    break;
                case 'year_after':
                    if ($attributes['release_year'] === null || (int) $attributes['release_year'] <= (int) $trimmedValue) {
                        $attributes['release_year'] = (int) $trimmedValue + 1;
                    }
                    break;
                case 'year_before':
                    if ($attributes['release_year'] === null || (int) $attributes['release_year'] >= (int) $trimmedValue) {
                        $attributes['release_year'] = max(1970, (int) $trimmedValue - 1);
                    }
                    break;
            }
        }

        $aliases = [];
        if ($newAlias !== '' && strcasecmp($newAlias, $matchedName) !== 0) {
            $aliases[] = $newAlias;
        }

        // Pastikan slug unik
        $baseSlug = Str::slug($matchedName) ?: 'game-item';
        $slug = $baseSlug;
        $counter = 2;
        while (DB::table('trivia_items')->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        DB::table('trivia_items')->insert([
            'domain'            => 'game',
            'name'              => $matchedName,
            'slug'              => $slug,
            'aliases'           => json_encode(array_values(array_unique($aliases))),
            'attributes'        => json_encode($attributes),
            'base_rarity_score' => round($finalRarity, 2),
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        $this->clearTriviaCaches();
        return 'item_created';
    }

    private function appendCsvValue(string $existing, string $value): string
    {
        if (str_contains(strtolower($existing), strtolower($value))) {
            return $existing;
        }
        return trim($existing) !== '' ? "{$existing}, {$value}" : $value;
    }

    private function clearTriviaCaches(): void
    {
        Cache::forget('gk_pokemon_index_v3');
        Cache::forget('gk_valorant_index_v2');
        Cache::forget('gk_general_games_index_v3');
    }
}
