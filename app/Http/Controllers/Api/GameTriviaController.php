<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GameTriviaController extends Controller
{
      public function dailyPrompts(Request $request)
    {
        $excludeRaw = trim((string) $request->query('exclude', ''));
        $excludeIds = [];

        if ($excludeRaw !== '') {
            $excludeIds = array_values(array_unique(array_filter(
                array_map('intval', explode(',', $excludeRaw)),
                fn ($id) => $id > 0
            )));
        }

        $candidates = DB::table('prompts')
            ->select('id', 'question_text', 'filter_type', 'prompt_order', 'active_date')
            ->where('is_active', true)
            ->when(!empty($excludeIds), fn ($q) => $q->whereNotIn('id', $excludeIds))
            ->inRandomOrder()
            ->get();

        $picked = collect();
        $typeCounts = [];

        // Batasi maksimal 1 publisher, 1 developer, 1 metacritic_min per ronde
        $maxPerType = [
            'publisher'      => 1,
            'developer'      => 1,
            'metacritic_min' => 1,
        ];

        foreach ($candidates as $prompt) {
            if ($picked->count() >= 7) {
                break;
            }
            $type = $prompt->filter_type;
            $limit = $maxPerType[$type] ?? 7;

            if (($typeCounts[$type] ?? 0) >= $limit) {
                continue;
            }

            $picked->push($prompt);
            $typeCounts[$type] = ($typeCounts[$type] ?? 0) + 1;
        }

        // Fallback aman jika jumlah soal belum genap 7
        if ($picked->count() < 7) {
            $pickedIds = $picked->pluck('id')->toArray();
            $extra = DB::table('prompts')
                ->select('id', 'question_text', 'filter_type', 'prompt_order', 'active_date')
                ->where('is_active', true)
                ->when(!empty($pickedIds), fn ($q) => $q->whereNotIn('id', $pickedIds))
                ->inRandomOrder()
                ->limit(7 - $picked->count())
                ->get();

            $picked = $picked->concat($extra);
        }

        return response()->json([
            'data' => $picked->map(fn ($p) => [
                'id'            => $p->id,
                'question_text' => $p->question_text,
                'prompt_order'  => $p->prompt_order,
                'active_date'   => $p->active_date,
            ])->values(),
        ]);
    }


      public function submitAnswer(Request $request)
    {
        $validated = $request->validate([
            'prompt_id'   => 'required|integer|exists:prompts,id',
            'answer_text' => 'required|string|max:150',
            'session_id'  => 'required|string|max:100',
            'confirmed'   => 'sometimes|boolean',
            'is_timeout'  => 'sometimes|boolean',
        ]);

        $confirmed = (bool) ($validated['confirmed'] ?? false);
        $isTimeout = (bool) ($validated['is_timeout'] ?? false);

        $alreadyAnswered = DB::table('answer_logs')
            ->where('prompt_id', $validated['prompt_id'])
            ->where('session_id', $validated['session_id'])
            ->exists();

        if ($alreadyAnswered) {
            return response()->json([
                'valid'   => false,
                'locked'  => true,
                'message' => 'Kamu sudah menjawab benar soal ini sebelumnya.',
            ], 422);
        }

        $input  = trim($validated['answer_text']);
        $prompt = DB::table('prompts')->where('id', $validated['prompt_id'])->first();

        // Cari jawaban HANYA di antara game yang cocok/valid untuk soal ini (atau exact match untuk pesan error yang jelas)
        $match = $this->findGameWithSmartMatch($input, $prompt);

        if (!$match) {
            return response()->json([
                'valid'   => false,
                'found'   => false,
                'score'   => 0,
                'message' => "Jawaban \"{$input}\" tidak sesuai kategori soal atau tidak ditemukan. Coba lagi!",
            ]);
        }

        // Jika hasil auto-correct / prefix dari game VALID, minta konfirmasi dulu
        if ($match['needs_confirmation'] && !$confirmed && !$isTimeout) {
            return response()->json([
                'valid'              => false,
                'needs_confirmation' => true,
                'suggestion'         => $match['title'],
                'message'            => "Maksudmu \"{$match['title']}\"?",
            ]);
        }

        $game = DB::table('games')->where('id', $match['id'])->first();

        // Jika user mengetik judul persis (exact match) tapi ternyata salah kategori
        if (!$match['is_valid_for_prompt']) {
            return response()->json([
                'valid'   => false,
                'found'   => true,
                'game'    => ['id' => $game->id, 'title' => $game->title, 'release_year' => $game->release_year],
                'score'   => 0,
                'message' => "\"{$game->title}\" tidak sesuai dengan kategori soal. Coba lagi!",
            ]);
        }

        // Jawaban valid → hitung skor rarity
        $totalAnswersForPrompt = DB::table('answer_logs')
            ->where('prompt_id', $prompt->id)
            ->count();

        $sameGameCount = DB::table('answer_logs')
            ->where('prompt_id', $prompt->id)
            ->where('game_id', $game->id)
            ->count();

        $baseScore = (float) $game->base_rarity_score;

        if ($totalAnswersForPrompt >= 5) {
            $pickPercentage = ($sameGameCount / $totalAnswersForPrompt) * 100;
            $liveRarity = max(5, 100 - $pickPercentage);
            $finalScore = round(($baseScore * 0.7) + ($liveRarity * 0.3), 2);
        } else {
            $finalScore = round($baseScore, 2);
            $pickPercentage = $totalAnswersForPrompt === 0 ? 0 : round(($sameGameCount / $totalAnswersForPrompt) * 100, 1);
        }

        DB::table('answer_logs')->insert([
            'prompt_id'     => $prompt->id,
            'game_id'       => $game->id,
            'session_id'    => $validated['session_id'],
            'awarded_score' => $finalScore,
            'created_at'    => now(),
        ]);

        return response()->json([
            'valid'           => true,
            'found'           => true,
            'game'            => [
                'id'           => $game->id,
                'title'        => $game->title,
                'release_year' => $game->release_year,
            ],
            'score'           => $finalScore,
            'base_score'      => $baseScore,
            'pick_percentage' => round($pickPercentage, 1),
            'total_reviews'   => $game->total_reviews,
        ]);
    }

    private function findGameWithSmartMatch(string $input, object $prompt): ?array
    {
        $normalizedInput = $this->normalizeTitle($input);
        if (mb_strlen($normalizedInput) < 2) {
            return null;
        }

        $inputNumbers = $this->extractNumbers($normalizedInput);

        // Cache daftar ID game yang valid untuk soal ini selama 1 jam
        $validIds = Cache::remember("gk_prompt_valid_ids_{$prompt->id}", 3600, function () use ($prompt) {
            $value = trim($prompt->filter_value);
            return match ($prompt->filter_type) {
                'tag' => DB::table('game_tag')
                    ->join('tags', 'tags.id', '=', 'game_tag.tag_id')
                    ->where('tags.name', $value)
                    ->pluck('game_tag.game_id')
                    ->toArray(),
                'year_exact'     => DB::table('games')->where('release_year', (int) $value)->pluck('id')->toArray(),
                'year_before'    => DB::table('games')->where('release_year', '<', (int) $value)->pluck('id')->toArray(),
                'year_after'     => DB::table('games')->where('release_year', '>', (int) $value)->pluck('id')->toArray(),
                'developer'      => DB::table('games')->where('developers', 'like', "%{$value}%")->pluck('id')->toArray(),
                'publisher'      => DB::table('games')->where('publishers', 'like', "%{$value}%")->pluck('id')->toArray(),
                'metacritic_min' => DB::table('games')->where('metacritic_score', '>=', (int) $value)->pluck('id')->toArray(),
                default          => [],
            };
        });
        $validIdLookup = array_flip($validIds);

        $allGames = Cache::remember('gk_all_game_titles_v2', 3600, function () {
            return DB::table('games')
                ->select('id', 'title', 'total_reviews')
                ->orderByDesc('total_reviews')
                ->get()
                ->map(function ($g) {
                    $norm = $this->normalizeTitle($g->title);
                    return [
                        'id'            => $g->id,
                        'title'         => $g->title,
                        'norm'          => $norm,
                        'numbers'       => $this->extractNumbers($norm),
                        'total_reviews' => $g->total_reviews,
                    ];
                })
                ->toArray();
        });

        // 1. Exact normalized match (cek semua game supaya bisa beri pesan error akurat jika game ada tapi salah kategori)
        foreach ($allGames as $g) {
            if ($g['norm'] === $normalizedInput) {
                return [
                    'id'                  => $g['id'],
                    'title'               => $g['title'],
                    'needs_confirmation'  => false,
                    'is_valid_for_prompt' => isset($validIdLookup[$g['id']]),
                ];
            }
        }

        // 2. Prefix match — HANYA untuk game yang VALID di soal ini
        // Contoh: soal Capcom, ketik "resident" -> saran "Resident Evil"
        // Ketik "yakuza" -> dilewati karena bukan game Capcom
        if (empty($inputNumbers)) {
            foreach ($allGames as $g) {
                if (!isset($validIdLookup[$g['id']])) {
                    continue;
                }
                if (str_starts_with($g['norm'], $normalizedInput . ' ')) {
                    return [
                        'id'                  => $g['id'],
                        'title'               => $g['title'],
                        'needs_confirmation'  => true,
                        'is_valid_for_prompt' => true,
                    ];
                }
            }
        }

        // 3. Fuzzy match (typo) — HANYA untuk game yang VALID di soal ini & angka sama persis
        $bestMatch = null;
        $bestScore = 0.0;
        $inputLen = strlen($normalizedInput);

        foreach ($allGames as $g) {
            if (!isset($validIdLookup[$g['id']])) {
                continue;
            }
            if ($inputNumbers !== $g['numbers']) {
                continue;
            }

            $normTitle = $g['norm'];
            if ($normTitle === '') {
                continue;
            }

            if (abs(strlen($normTitle) - $inputLen) > max(3, (int) ($inputLen * 0.35))) {
                continue;
            }

            similar_text($normalizedInput, $normTitle, $percent);
            $maxDist = $inputLen <= 5 ? 1 : ($inputLen <= 10 ? 2 : 3);
            $dist = levenshtein($normalizedInput, $normTitle);

            if ($percent >= 80 || $dist <= $maxDist) {
                $score = $percent - ($dist * 3);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestMatch = [
                        'id'                  => $g['id'],
                        'title'               => $g['title'],
                        'needs_confirmation'  => true,
                        'is_valid_for_prompt' => true,
                    ];
                }
            }
        }

        return $bestMatch;
    }


    private function extractNumbers(string $normalized): array
    {
        preg_match_all('/\d+/', $normalized, $matches);
        return $matches[0] ?? [];
    }

    private function normalizeTitle(string $title): string
    {
        $title = mb_strtolower($title);
        $title = preg_replace('/[^a-z0-9\s]+/u', ' ', $title);
        $title = preg_replace('/\s+/', ' ', trim($title));
        return $title;
    }

    private function checkGameMatchesPrompt(object $game, object $prompt): bool
    {
        $value = trim($prompt->filter_value);

        return match ($prompt->filter_type) {
            'tag' => DB::table('game_tag')
                ->join('tags', 'tags.id', '=', 'game_tag.tag_id')
                ->where('game_tag.game_id', $game->id)
                ->where('tags.name', $value)
                ->exists(),
            'year_exact'     => (int) $game->release_year === (int) $value,
            'year_before'    => (int) $game->release_year < (int) $value,
            'year_after'     => (int) $game->release_year > (int) $value,
            'developer'      => stripos((string) $game->developers, $value) !== false,
            'publisher'      => stripos((string) $game->publishers, $value) !== false,
            'metacritic_min' => (int) $game->metacritic_score >= (int) $value,
            default          => false,
        };
    }
}
