<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class GameTriviaController extends Controller
{
    /**
     * Ambil daftar soal aktif untuk satu sesi permainan (maksimal 7 soal).
     */
    public function dailyPrompts(Request $request)
    {
        $limit = (int) $request->query('limit', 7);
        $limit = max(1, min(15, $limit));

        $excludeRaw = (string) $request->query('exclude', '');
        $excludeIds = array_values(array_filter(array_map('intval', explode(',', $excludeRaw))));

        $query = DB::table('prompts')
            ->where('is_active', true)
            ->orderBy('prompt_order');

        if (!empty($excludeIds)) {
            $filtered = (clone $query)->whereNotIn('id', $excludeIds)->get();
            $activePrompts = $filtered->count() >= $limit ? $filtered : $query->get();
        } else {
            $activePrompts = $query->get();
        }

        $maxPerType = [
            // Valorant / VCT
            'valorant_agent_role' => 1,
            'valorant_agent_map'  => 1,
            'valorant_map_year'   => 1,
            'valorant_team_event' => 1,
            'valorant_team_year'  => 1,
            // Pokémon
            'pokemon_type'        => 1,
            'pokemon_dual_type'   => 1,
            'pokemon_gen'         => 1,
            'pokemon_legendary'   => 1,
            'pokemon_mega'        => 1,
        ];

        $shuffled = $activePrompts->shuffle();
        $selected = [];
        $typeCount = [];

        foreach ($shuffled as $prompt) {
            if (count($selected) >= $limit) {
                break;
            }

            $type = (string) $prompt->filter_type;
            $cap  = $maxPerType[$type] ?? 2;
            $curr = $typeCount[$type] ?? 0;

            if ($curr >= $cap) {
                continue;
            }

            $selected[] = $prompt;
            $typeCount[$type] = $curr + 1;
        }

        if (count($selected) < $limit) {
            $selectedIds = array_column($selected, 'id');
            foreach ($shuffled as $prompt) {
                if (count($selected) >= $limit) {
                    break;
                }
                if (!in_array($prompt->id, $selectedIds, true)) {
                    $selected[] = $prompt;
                    $selectedIds[] = $prompt->id;
                }
            }
        }

        return response()->json([
            'data' => array_values($selected),
        ]);
    }

    /**
     * Validasi jawaban pemain berdasarkan tipe soal (Pokémon, Valorant/VCT, atau Game Umum).
     */
    public function submitAnswer(Request $request)
    {
        $isTimeout = (bool) $request->input('is_timeout', false);

        if ($isTimeout) {
            return response()->json([
                'valid'   => false,
                'found'   => false,
                'score'   => 0,
                'timeout' => true,
                'message' => 'Waktu habis!',
            ]);
        }

        $rawAnswer = $request->input('answer_text')
            ?? $request->input('answer')
            ?? '';

        $request->merge([
            'answer_text' => is_string($rawAnswer) ? trim($rawAnswer) : '',
            'session_id'  => $request->input('session_id', 'default-session'),
        ]);

        $validated = $request->validate([
            'prompt_id'   => 'required|integer',
            'answer_text' => 'required|string|max:120',
            'session_id'  => 'required|string|max:100',
            'confirmed'   => 'sometimes|boolean',
            'is_timeout'  => 'sometimes|boolean',
        ]);

        $input     = trim($validated['answer_text']);
        $confirmed = (bool) ($validated['confirmed'] ?? false);

        $prompt = DB::table('prompts')
            ->where('id', $validated['prompt_id'])
            ->first();

        if (!$prompt) {
            return response()->json([
                'valid'   => false,
                'found'   => false,
                'score'   => 0,
                'message' => 'Soal tidak ditemukan.',
            ], 404);
        }

        if (str_starts_with((string) $prompt->filter_type, 'pokemon_')) {
            return $this->handlePokemonAnswer($input, $prompt, $validated['session_id'], $confirmed);
        }

        if (str_starts_with((string) $prompt->filter_type, 'valorant_')) {
            return $this->handleValorantAnswer($input, $prompt, $validated['session_id'], $confirmed);
        }

        return $this->handleGeneralGameAnswer($input, $prompt, $validated['session_id'], $confirmed);
    }

    /* =========================================================================
     * POKÉMON (domain: pokemon)
     * ========================================================================= */

    private function handlePokemonAnswer(string $input, object $prompt, string $sessionId, bool $confirmed)
    {
        $normalizedInput = $this->normalizeTitle($input);
        $inputLen = strlen($normalizedInput);

        if ($inputLen < 1) {
            return response()->json([
                'valid'   => false,
                'found'   => false,
                'score'   => 0,
                'message' => 'Jawaban tidak boleh kosong.',
            ]);
        }

        $items = Cache::remember('gk_pokemon_index_v2', 3600, function () {
            $rows = DB::table('trivia_items')
                ->where('domain', 'pokemon')
                ->get(['id', 'name', 'aliases', 'attributes', 'base_rarity_score']);

            return $rows->map(function ($row) {
                $attrs   = json_decode((string) $row->attributes, true) ?: [];
                $aliases = json_decode((string) ($row->aliases ?? '[]'), true) ?: [];
                $norms   = [$this->normalizeTitle($row->name)];

                foreach ($aliases as $alias) {
                    $n = $this->normalizeTitle((string) $alias);
                    if ($n !== '') {
                        $norms[] = $n;
                    }
                }

                return [
                    'id'         => $row->id,
                    'name'       => $row->name,
                    'norms'      => array_values(array_unique($norms)),
                    'attributes' => $attrs,
                    'rarity'     => (float) $row->base_rarity_score,
                ];
            })->all();
        });

        $matchedItem = null;
        foreach ($items as $item) {
            if (in_array($normalizedInput, $item['norms'], true)) {
                $matchedItem = $item;
                break;
            }
        }

        if (!$matchedItem && $inputLen >= 4) {
            $partialMatch = null;
            foreach ($items as $item) {
                if (!$this->checkPokemonMatchesPrompt($item['attributes'], $prompt)) {
                    continue;
                }
                foreach ($item['norms'] as $norm) {
                    if (str_starts_with($norm, $normalizedInput) || str_contains($norm, $normalizedInput)) {
                        $partialMatch = $item;
                        break 2;
                    }
                }
            }

            if ($partialMatch) {
                if (!$confirmed) {
                    return response()->json([
                        'valid'              => false,
                        'needs_confirmation' => true,
                        'suggestion'         => $partialMatch['name'],
                        'message'            => "Maksud kamu: {$partialMatch['name']}?",
                    ]);
                }
                $matchedItem = $partialMatch;
            }
        }

        if (!$matchedItem) {
            $maxDist = $this->maxAllowedTypoDistance($inputLen);
            if ($maxDist > 0) {
                $bestDist = PHP_INT_MAX;
                $bestItem = null;

                foreach ($items as $item) {
                    if (!$this->checkPokemonMatchesPrompt($item['attributes'], $prompt)) {
                        continue;
                    }
                    foreach ($item['norms'] as $norm) {
                        if (abs(strlen($norm) - $inputLen) > $maxDist) {
                            continue;
                        }
                        $dist = levenshtein($normalizedInput, $norm);
                        if ($dist <= $maxDist && $dist < $bestDist) {
                            $bestDist = $dist;
                            $bestItem = $item;
                        }
                    }
                }

                if ($bestItem && !$confirmed) {
                    return response()->json([
                        'valid'              => false,
                        'needs_confirmation' => true,
                        'suggestion'         => $bestItem['name'],
                        'message'            => "Maksud kamu: {$bestItem['name']}?",
                    ]);
                }

                $matchedItem = $bestItem;
            }
        }

        if (!$matchedItem) {
            return response()->json([
                'valid'   => false,
                'found'   => false,
                'score'   => 0,
                'message' => "Pokémon \"{$input}\" tidak ditemukan di dataset (Gen 1–6). Coba lagi!",
            ]);
        }

        if (!$this->checkPokemonMatchesPrompt($matchedItem['attributes'], $prompt)) {
            return response()->json([
                'valid'   => false,
                'found'   => true,
                'game'    => [
                    'id'           => $matchedItem['id'],
                    'title'        => $matchedItem['name'],
                    'release_year' => null,
                ],
                'score'   => 0,
                'message' => "\"{$matchedItem['name']}\" tidak sesuai dengan kategori soal. Coba lagi!",
            ]);
        }

        $rarityData = $this->recordAndCalculateLiveRarity(
            (int) $prompt->id,
            'pokemon',
            (int) $matchedItem['id'],
            (string) $matchedItem['name'],
            $sessionId,
            (float) $matchedItem['rarity']
        );

        $gen = (int) ($matchedItem['attributes']['generation'] ?? 0);

        return response()->json([
            'valid'           => true,
            'found'           => true,
            'game'            => [
                'id'           => $matchedItem['id'],
                'title'        => $matchedItem['name'],
                'release_year' => $gen > 0 ? "Gen {$gen}" : null,
            ],
            'score'           => $rarityData['final_score'],
            'base_score'      => $rarityData['base_score'],
            'pick_percentage' => $rarityData['pick_percentage'],
            'total_picks'     => $rarityData['total_picks'],
            'total_reviews'   => (int) ($matchedItem['attributes']['total'] ?? 0),
        ]);
    }

    private function checkPokemonMatchesPrompt(array $attrs, object $prompt): bool
    {
        $value = trim((string) $prompt->filter_value);

        return match ($prompt->filter_type) {
            'pokemon_type' => strcasecmp((string) ($attrs['type_1'] ?? ''), $value) === 0
                || strcasecmp((string) ($attrs['type_2'] ?? ''), $value) === 0,
            'pokemon_dual_type' => $this->matchesDualType($attrs, $value),
            'pokemon_gen'       => (int) ($attrs['generation'] ?? 0) === (int) $value,
            'pokemon_legendary' => (bool) ($attrs['is_legendary'] ?? false) === true,
            'pokemon_mega'      => (bool) ($attrs['is_mega'] ?? false) === true,
            default             => false,
        };
    }

    private function matchesDualType(array $attrs, string $filterValue): bool
    {
        $requiredTypes = array_values(array_filter(array_map(
            fn ($t) => strtolower(trim($t)),
            explode(',', $filterValue)
        )));

        if (count($requiredTypes) !== 2) {
            return false;
        }

        $pokemonTypes = array_values(array_filter([
            strtolower(trim((string) ($attrs['type_1'] ?? ''))),
            strtolower(trim((string) ($attrs['type_2'] ?? ''))),
        ]));

        return count(array_diff($requiredTypes, $pokemonTypes)) === 0;
    }

    /* =========================================================================
     * VALORANT / VCT (domain: valorant_agent, valorant_map, valorant_team)
     * ========================================================================= */

    private function handleValorantAnswer(string $input, object $prompt, string $sessionId, bool $confirmed)
    {
        $normalizedInput = $this->normalizeTitle($input);
        $inputLen = strlen($normalizedInput);

        if ($inputLen < 1) {
            return response()->json([
                'valid'   => false,
                'found'   => false,
                'score'   => 0,
                'message' => 'Jawaban tidak boleh kosong.',
            ]);
        }

        $targetDomain = match (true) {
            str_starts_with($prompt->filter_type, 'valorant_agent_') => 'valorant_agent',
            str_starts_with($prompt->filter_type, 'valorant_map_')   => 'valorant_map',
            default                                                  => 'valorant_team',
        };

        $allItems = Cache::remember('gk_valorant_index_v1', 3600, function () {
            $rows = DB::table('trivia_items')
                ->whereIn('domain', ['valorant_agent', 'valorant_map', 'valorant_team'])
                ->get(['id', 'domain', 'name', 'aliases', 'attributes', 'base_rarity_score']);

            return $rows->map(function ($row) {
                $attrs   = json_decode((string) $row->attributes, true) ?: [];
                $aliases = json_decode((string) ($row->aliases ?? '[]'), true) ?: [];
                $norms   = [$this->normalizeTitle($row->name)];

                foreach ($aliases as $alias) {
                    $n = $this->normalizeTitle((string) $alias);
                    if ($n !== '') {
                        $norms[] = $n;
                    }
                }

                return [
                    'id'         => $row->id,
                    'domain'     => $row->domain,
                    'name'       => $row->name,
                    'norms'      => array_values(array_unique($norms)),
                    'attributes' => $attrs,
                    'rarity'     => (float) $row->base_rarity_score,
                ];
            })->all();
        });

        $items = array_values(array_filter($allItems, fn ($i) => $i['domain'] === $targetDomain));

        $matchedItem = null;
        foreach ($items as $item) {
            if (in_array($normalizedInput, $item['norms'], true)) {
                $matchedItem = $item;
                break;
            }
        }

        if (!$matchedItem && $inputLen >= 4) {
            $partialMatch = null;
            foreach ($items as $item) {
                if (!$this->checkValorantMatchesPrompt($item['attributes'], $prompt)) {
                    continue;
                }
                foreach ($item['norms'] as $norm) {
                    if (str_contains($norm, $normalizedInput)) {
                        $partialMatch = $item;
                        break 2;
                    }
                }
            }

            if ($partialMatch) {
                if (!$confirmed) {
                    return response()->json([
                        'valid'              => false,
                        'needs_confirmation' => true,
                        'suggestion'         => $partialMatch['name'],
                        'message'            => "Maksud kamu: {$partialMatch['name']}?",
                    ]);
                }
                $matchedItem = $partialMatch;
            }
        }

        if (!$matchedItem) {
            $maxDist = $this->maxAllowedTypoDistance($inputLen);
            if ($maxDist > 0) {
                $bestDist = PHP_INT_MAX;
                $bestItem = null;

                foreach ($items as $item) {
                    if (!$this->checkValorantMatchesPrompt($item['attributes'], $prompt)) {
                        continue;
                    }
                    foreach ($item['norms'] as $norm) {
                        if (abs(strlen($norm) - $inputLen) > $maxDist) {
                            continue;
                        }
                        $dist = levenshtein($normalizedInput, $norm);
                        if ($dist <= $maxDist && $dist < $bestDist) {
                            $bestDist = $dist;
                            $bestItem = $item;
                        }
                    }
                }

                if ($bestItem && !$confirmed) {
                    return response()->json([
                        'valid'              => false,
                        'needs_confirmation' => true,
                        'suggestion'         => $bestItem['name'],
                        'message'            => "Maksud kamu: {$bestItem['name']}?",
                    ]);
                }

                $matchedItem = $bestItem;
            }
        }

        if (!$matchedItem) {
            return response()->json([
                'valid'   => false,
                'found'   => false,
                'score'   => 0,
                'message' => "\"{$input}\" tidak ditemukan di data VCT. Coba lagi!",
            ]);
        }

        if (!$this->checkValorantMatchesPrompt($matchedItem['attributes'], $prompt)) {
            return response()->json([
                'valid'   => false,
                'found'   => true,
                'game'    => [
                    'id'           => $matchedItem['id'],
                    'title'        => $matchedItem['name'],
                    'release_year' => null,
                ],
                'score'   => 0,
                'message' => "\"{$matchedItem['name']}\" tidak sesuai dengan kategori soal. Coba lagi!",
            ]);
        }

        $rarityData = $this->recordAndCalculateLiveRarity(
            (int) $prompt->id,
            $targetDomain,
            (int) $matchedItem['id'],
            (string) $matchedItem['name'],
            $sessionId,
            (float) $matchedItem['rarity']
        );

        $metaLabel = match ($targetDomain) {
            'valorant_agent' => $matchedItem['attributes']['role'] ?? null,
            'valorant_map'   => 'VCT Map',
            default          => 'VCT Team',
        };
        $countMetric = (int) ($matchedItem['attributes']['picks'] ?? $matchedItem['attributes']['games'] ?? 0);

        return response()->json([
            'valid'           => true,
            'found'           => true,
            'game'            => [
                'id'           => $matchedItem['id'],
                'title'        => $matchedItem['name'],
                'release_year' => $metaLabel,
            ],
            'score'           => $rarityData['final_score'],
            'base_score'      => $rarityData['base_score'],
            'pick_percentage' => $rarityData['pick_percentage'],
            'total_picks'     => $rarityData['total_picks'],
            'total_reviews'   => $countMetric,
        ]);
    }

    private function checkValorantMatchesPrompt(array $attrs, object $prompt): bool
    {
        $value = trim((string) $prompt->filter_value);

        return match ($prompt->filter_type) {
            'valorant_agent_role' => strcasecmp((string) ($attrs['role'] ?? ''), $value) === 0,
            'valorant_agent_map'  => in_array(
                strtolower($value),
                array_map('strtolower', $attrs['maps'] ?? []),
                true
            ),
            'valorant_map_year'   => strtolower($value) === 'any'
                || in_array((int) $value, array_map('intval', $attrs['years'] ?? []), true),
            'valorant_team_event' => match (strtolower($value)) {
                'champions' => (bool) ($attrs['played_champions'] ?? false),
                'masters'   => (bool) ($attrs['played_masters'] ?? false),
                default     => false,
            },
            'valorant_team_year'  => in_array((int) $value, array_map('intval', $attrs['years'] ?? []), true),
            default               => false,
        };
    }

    /* =========================================================================
     * GAME UMUM (Fallback: tabel games + trivia_items domain game & alias)
     * ========================================================================= */

    private function handleGeneralGameAnswer(string $input, object $prompt, string $sessionId, bool $confirmed)
    {
        $normalizedInput = $this->normalizeTitle($input);
        $inputLen = strlen($normalizedInput);

        if ($inputLen < 1) {
            return response()->json([
                'valid'   => false,
                'found'   => false,
                'score'   => 0,
                'message' => 'Jawaban tidak boleh kosong.',
            ]);
        }

        $items = Cache::remember('gk_general_games_index_v2', 3600, function () {
            $aliasMap = [];
            $triviaGameItems = [];

            if (Schema::hasTable('trivia_items')) {
                $triviaRows = DB::table('trivia_items')
                    ->whereNotIn('domain', ['pokemon', 'valorant_agent', 'valorant_map', 'valorant_team'])
                    ->get(['id', 'name', 'aliases', 'attributes', 'base_rarity_score']);

                foreach ($triviaRows as $tr) {
                    $normName = $this->normalizeTitle((string) $tr->name);
                    if ($normName === '') {
                        continue;
                    }

                    $aliases = json_decode((string) ($tr->aliases ?? '[]'), true) ?: [];
                    $norms = [$normName];

                    foreach ($aliases as $alias) {
                        $normAlias = $this->normalizeTitle((string) $alias);
                        if ($normAlias !== '') {
                            $aliasMap[$normName][] = $normAlias;
                            $norms[] = $normAlias;
                        }
                    }

                    $attrs = json_decode((string) ($tr->attributes ?? '{}'), true) ?: [];

                    $triviaGameItems[$normName] = [
                        'id'               => $tr->id,
                        'title'            => $tr->name,
                        'norm'             => $normName,
                        'norms'            => array_values(array_unique(array_filter($norms))),
                        'release_year'     => isset($attrs['release_year']) ? (int) $attrs['release_year'] : (isset($attrs['year']) ? (int) $attrs['year'] : null),
                        'developers'       => $this->normalizeFieldToText($attrs['developers'] ?? ''),
                        'publishers'       => $this->normalizeFieldToText($attrs['publishers'] ?? ''),
                        'genres'           => $this->normalizeFieldToText($attrs['genres'] ?? ($attrs['tags'] ?? '')),
                        'platforms'        => $this->normalizeFieldToText($attrs['platforms'] ?? ''),
                        'stores'           => $this->normalizeFieldToText($attrs['stores'] ?? ''),
                        'esrb_rating'      => strtolower(trim((string) ($attrs['esrb_rating'] ?? ''))),
                        'playtime'         => isset($attrs['playtime']) && is_numeric($attrs['playtime']) ? (float) $attrs['playtime'] : null,
                        'metacritic_score' => isset($attrs['metacritic_score']) && is_numeric($attrs['metacritic_score']) ? (float) $attrs['metacritic_score'] : null,
                        'total_reviews'    => (int) ($attrs['total_reviews'] ?? 0),
                        'rarity'           => (float) ($tr->base_rarity_score ?? 50.0),
                        'from_games'       => false,
                    ];
                }
            }

            $results = [];
            $seenNorms = [];

            if (Schema::hasTable('games')) {
                $gameRows = DB::table('games')->get([
                    'id',
                    'title',
                    'release_year',
                    'developers',
                    'publishers',
                    'genres',
                    'platforms',
                    'playtime',
                    'esrb_rating',
                    'stores',
                    'metacritic_score',
                    'total_reviews',
                    'base_rarity_score',
                ]);

                foreach ($gameRows as $row) {
                    $normTitle = $this->normalizeTitle((string) $row->title);
                    $norms = [$normTitle];

                    if (!empty($aliasMap[$normTitle])) {
                        $norms = array_merge($norms, $aliasMap[$normTitle]);
                    }

                    $seenNorms[$normTitle] = true;
                    $results[] = [
                        'id'               => $row->id,
                        'title'            => $row->title,
                        'norm'             => $normTitle,
                        'norms'            => array_values(array_unique(array_filter($norms))),
                        'release_year'     => $row->release_year !== null ? (int) $row->release_year : null,
                        'developers'       => $this->normalizeFieldToText($row->developers ?? ''),
                        'publishers'       => $this->normalizeFieldToText($row->publishers ?? ''),
                        'genres'           => $this->normalizeFieldToText($row->genres ?? ''),
                        'platforms'        => $this->normalizeFieldToText($row->platforms ?? ''),
                        'stores'           => $this->normalizeFieldToText($row->stores ?? ''),
                        'esrb_rating'      => strtolower(trim((string) ($row->esrb_rating ?? ''))),
                        'playtime'         => $row->playtime !== null && is_numeric($row->playtime) ? (float) $row->playtime : null,
                        'metacritic_score' => $row->metacritic_score !== null && is_numeric($row->metacritic_score) ? (float) $row->metacritic_score : null,
                        'total_reviews'    => (int) ($row->total_reviews ?? 0),
                        'rarity'           => (float) ($row->base_rarity_score ?? 50.0),
                        'from_games'       => true,
                    ];
                }
            }

            // Tambahkan item dari trivia_items yang tidak ada persis di tabel games (mis. "Grand Theft Auto V")
            foreach ($triviaGameItems as $normName => $trItem) {
                if (!isset($seenNorms[$normName])) {
                    $results[] = $trItem;
                }
            }

            return $results;
        });

        // 1. Exact match (judul atau alias)
        $matched = null;
        foreach ($items as $item) {
            if (in_array($normalizedInput, $item['norms'], true)) {
                $matched = $item;
                break;
            }
        }

        // 2. Partial match (hanya untuk game yang sesuai kategori soal)
        if (!$matched && $inputLen >= 4) {
            $partialMatch = null;
            foreach ($items as $item) {
                if (!$this->checkGeneralGameMatchesPrompt($item, $prompt)) {
                    continue;
                }
                foreach ($item['norms'] as $norm) {
                    if (str_starts_with($norm, $normalizedInput) || str_contains($norm, $normalizedInput)) {
                        $partialMatch = $item;
                        break 2;
                    }
                }
            }

            if ($partialMatch) {
                if (!$confirmed) {
                    return response()->json([
                        'valid'              => false,
                        'needs_confirmation' => true,
                        'suggestion'         => $partialMatch['title'],
                        'message'            => "Maksud kamu: {$partialMatch['title']}?",
                    ]);
                }
                $matched = $partialMatch;
            }
        }

        // 3. Typo tolerance / Levenshtein (hanya untuk game yang sesuai kategori soal)
        if (!$matched) {
            $maxDist = $this->maxAllowedTypoDistance($inputLen);
            if ($maxDist > 0) {
                $bestDist = PHP_INT_MAX;
                $bestItem = null;

                foreach ($items as $item) {
                    if (!$this->checkGeneralGameMatchesPrompt($item, $prompt)) {
                        continue;
                    }
                    foreach ($item['norms'] as $norm) {
                        if (abs(strlen($norm) - $inputLen) > $maxDist) {
                            continue;
                        }
                        $dist = levenshtein($normalizedInput, $norm);
                        if ($dist <= $maxDist && $dist < $bestDist) {
                            $bestDist = $dist;
                            $bestItem = $item;
                        }
                    }
                }

                if ($bestItem && !$confirmed) {
                    return response()->json([
                        'valid'              => false,
                        'needs_confirmation' => true,
                        'suggestion'         => $bestItem['title'],
                        'message'            => "Maksud kamu: {$bestItem['title']}?",
                    ]);
                }

                $matched = $bestItem;
            }
        }

        if (!$matched) {
            return response()->json([
                'valid'   => false,
                'found'   => false,
                'score'   => 0,
                'message' => "Game \"{$input}\" tidak ditemukan. Coba lagi!",
            ]);
        }

        if (!$this->checkGeneralGameMatchesPrompt($matched, $prompt)) {
            return response()->json([
                'valid'   => false,
                'found'   => true,
                'game'    => [
                    'id'           => $matched['id'],
                    'title'        => $matched['title'],
                    'release_year' => $matched['release_year'],
                ],
                'score'   => 0,
                'message' => "\"{$matched['title']}\" tidak sesuai dengan kategori soal. Coba lagi!",
            ]);
        }

        $rarityData = $this->recordAndCalculateLiveRarity(
            (int) $prompt->id,
            'game',
            (int) $matched['id'],
            (string) $matched['title'],
            $sessionId,
            (float) $matched['rarity'],
            (bool) ($matched['from_games'] ?? true)
        );

        return response()->json([
            'valid'           => true,
            'found'           => true,
            'game'            => [
                'id'           => $matched['id'],
                'title'        => $matched['title'],
                'release_year' => $matched['release_year'],
            ],
            'score'           => $rarityData['final_score'],
            'base_score'      => $rarityData['base_score'],
            'pick_percentage' => $rarityData['pick_percentage'],
            'total_picks'     => $rarityData['total_picks'],
            'total_reviews'   => $matched['total_reviews'],
        ]);
    }

    private function checkGeneralGameMatchesPrompt(array $item, object $prompt): bool
    {
        $type  = (string) $prompt->filter_type;
        $value = trim((string) $prompt->filter_value);
        $needle = strtolower($value);

        return match ($type) {
            'developer'      => $needle !== '' && str_contains((string) ($item['developers'] ?? ''), $needle),
            'publisher'      => $needle !== '' && str_contains((string) ($item['publishers'] ?? ''), $needle),
            'platform'       => $needle !== '' && str_contains((string) ($item['platforms'] ?? ''), $needle),
            'store'          => $needle !== '' && str_contains((string) ($item['stores'] ?? ''), $needle),
            'tag'            => $needle !== '' && str_contains((string) ($item['genres'] ?? ''), $needle),
            'esrb'           => $needle !== '' && strcasecmp((string) ($item['esrb_rating'] ?? ''), $value) === 0,
            'metacritic_min' => ($item['metacritic_score'] ?? null) !== null && (float) $item['metacritic_score'] >= (float) $value,
            'playtime_min'   => ($item['playtime'] ?? null) !== null && (float) $item['playtime'] >= (float) $value,
            'year_exact'     => (int) ($item['release_year'] ?? 0) === (int) $value,
            'year_after'     => (int) ($item['release_year'] ?? 0) > (int) $value,
            'year_before'    => (int) ($item['release_year'] ?? 0) > 0 && (int) $item['release_year'] < (int) $value,
            default          => true,
        };
    }

    /* =========================================================================
     * LIVE RARITY HELPER
     * ========================================================================= */

    private function recordAndCalculateLiveRarity(
        int $promptId,
        string $domain,
        int $itemId,
        string $itemName,
        string $sessionId,
        float $baseRarity,
        bool $setGameId = true
    ): array {
        $baseScore = round($baseRarity, 2);

        if (!Schema::hasTable('answer_logs')) {
            return [
                'final_score'     => $baseScore,
                'base_score'      => $baseScore,
                'pick_percentage' => 0.0,
                'total_picks'     => 0,
            ];
        }

        // Hitung statistik live sebelum insert agar awarded_score konsisten
        $existingTotal = DB::table('answer_logs')
            ->where('prompt_id', $promptId)
            ->count();

        $existingItem = DB::table('answer_logs')
            ->where('prompt_id', $promptId)
            ->where('domain', $domain)
            ->where('item_id', $itemId)
            ->count();

        $totalPicks = $existingTotal + 1;
        $itemPicks  = $existingItem + 1;

        $pickPercentage = round(($itemPicks / $totalPicks) * 100, 2);

        if ($totalPicks < 5) {
            $finalScore = $baseScore;
        } else {
            $liveWeight = min(0.70, $totalPicks / 50);
            $baseWeight = 1.0 - $liveWeight;
            $liveScore  = max(1.0, 100.0 - $pickPercentage);
            $finalScore = round(($baseScore * $baseWeight) + ($liveScore * $liveWeight), 2);
        }

        // Simpan log jawaban (game_id hanya diisi jika item berasal dari tabel games)
        DB::table('answer_logs')->insert([
            'prompt_id'     => $promptId,
            'domain'        => $domain,
            'item_id'       => $itemId,
            'item_name'     => $itemName,
            'game_id'       => ($domain === 'game' && $setGameId) ? $itemId : null,
            'session_id'    => $sessionId,
            'awarded_score' => $finalScore,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        return [
            'final_score'     => $finalScore,
            'base_score'      => $baseScore,
            'pick_percentage' => $pickPercentage,
            'total_picks'     => $totalPicks,
        ];
    }

    /* =========================================================================
     * HELPER
     * ========================================================================= */

    private function normalizeFieldToText(mixed $value): string
    {
        if (is_array($value)) {
            return strtolower(implode(', ', array_map('strval', $value)));
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed !== '' && ($trimmed[0] === '[' || $trimmed[0] === '{')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    return strtolower(implode(', ', array_map('strval', $decoded)));
                }
            }
            return strtolower($trimmed);
        }

        return strtolower((string) $value);
    }

    private function normalizeTitle(string $value): string
    {
        $ascii = Str::ascii(strtolower(trim($value)));
        return preg_replace('/[^a-z0-9]+/', '', $ascii) ?? '';
    }

    private function maxAllowedTypoDistance(int $inputLen): int
    {
        if ($inputLen <= 3) {
            return 0;
        }
        if ($inputLen <= 6) {
            return 1;
        }
        if ($inputLen <= 10) {
            return 2;
        }
        return 3;
    }
}
