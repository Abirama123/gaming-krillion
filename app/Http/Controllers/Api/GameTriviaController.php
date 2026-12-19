<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class GameTriviaController extends Controller
{
    /**
     * Ambil daftar soal aktif untuk satu sesi permainan (maksimal 7 soal).
     * - Mendukung filter kategori via query `?categories=general,pokemon,valorant`
     * - Tidak ada soal duplikat dalam 1 sesi.
     * - Menjaga variasi domain secara dinamis sesuai kategori yang dipilih.
     */
    public function dailyPrompts(Request $request)
    {
        $limit = (int) $request->query('limit', 7);
        $limit = max(1, min(15, $limit));

        $excludeRaw = (string) $request->query('exclude', '');
        $excludeIds = array_values(array_filter(array_map('intval', explode(',', $excludeRaw))));

        // Parsing kategori yang dipilih user (default: semua kategori aktif)
        $allowedCategories = ['general', 'pokemon', 'valorant'];
        $categoriesRaw = strtolower(trim((string) $request->query('categories', '')));

        if ($categoriesRaw !== '') {
            $parsed = array_map(function ($c) {
                $c = trim($c);
                return $c === 'games' ? 'general' : $c;
            }, explode(',', $categoriesRaw));

            $selectedCategories = array_values(array_intersect(array_unique($parsed), $allowedCategories));
        } else {
            $selectedCategories = $allowedCategories;
        }

        if (empty($selectedCategories)) {
            $selectedCategories = $allowedCategories;
        }

        $query = DB::table('prompts')
            ->where('is_active', true)
            ->orderBy('prompt_order');

        // Filter query berdasarkan kategori terpilih
        if (count($selectedCategories) < count($allowedCategories)) {
            $query->where(function ($q) use ($selectedCategories) {
                if (in_array('pokemon', $selectedCategories, true)) {
                    $q->orWhere('filter_type', 'like', 'pokemon_%');
                }
                if (in_array('valorant', $selectedCategories, true)) {
                    $q->orWhere('filter_type', 'like', 'valorant_%');
                }
                if (in_array('general', $selectedCategories, true)) {
                    $q->orWhere(function ($sub) {
                        $sub->where('filter_type', 'not like', 'pokemon_%')
                            ->where('filter_type', 'not like', 'valorant_%');
                    });
                }
            });
        }

        if (!empty($excludeIds)) {
            $filtered = (clone $query)->whereNotIn('id', $excludeIds)->get();
            $activePrompts = $filtered->count() >= $limit ? $filtered : $query->get();
        } else {
            $activePrompts = $query->get();
        }

        // Pastikan tidak ada duplikat ID dari awal
        $shuffled = $activePrompts->unique('id')->shuffle();

        // Sesuaikan batas soal per domain berdasarkan jumlah kategori yang dipilih
        $catCount = count($selectedCategories);
        if ($catCount === 1) {
            $maxPerDomain = [
                'valorant' => $limit,
                'pokemon'  => $limit,
                'general'  => $limit,
            ];
            $maxPerTypeDefault = 3;
        } elseif ($catCount === 2) {
            $maxPerDomain = [
                'valorant' => (int) ceil($limit / 2),
                'pokemon'  => (int) ceil($limit / 2),
                'general'  => $limit - 2,
            ];
            $maxPerTypeDefault = 2;
        } else {
            $maxPerDomain = [
                'valorant' => 2,
                'pokemon'  => 2,
                'general'  => 5,
            ];
            $maxPerTypeDefault = 2;
        }

        $maxPerType = $catCount === 3 ? [
            // Valorant / VCT
            'valorant_agent_role'    => 1,
            'valorant_agent_map'     => 1,
            'valorant_map_year'      => 1,
            'valorant_team_event'    => 1,
            'valorant_team_year'     => 1,
            // Pokémon
            'pokemon_type'           => 1,
            'pokemon_dual_type'      => 1,
            'pokemon_gen'            => 1,
            'pokemon_legendary'      => 1,
            'pokemon_mega'           => 1,
            'pokemon_mono_type'      => 1,
            'pokemon_dual_any'       => 1,
            'pokemon_stat_min'       => 1,
            'pokemon_stat_max'       => 1,
            'pokemon_non_legend_bst' => 1,
            'pokemon_stat_compare'   => 1,
            'pokemon_color'          => 1,
            'pokemon_egg_group'      => 1,
            'pokemon_ability'        => 1,
            'pokemon_hidden_ability' => 1,
            'pokemon_baby'           => 1,
            'pokemon_mythical'       => 1,
        ] : [];

        $selected    = [];
        $selectedIds = [];
        $typeCount   = [];
        $domainCount = [];

        $getDomain = static function (string $type): string {
            if (str_starts_with($type, 'valorant_')) {
                return 'valorant';
            }
            if (str_starts_with($type, 'pokemon_')) {
                return 'pokemon';
            }
            return 'general';
        };

        // Pass 1: Patuhi batas per tipe & batas maksimal per domain
        foreach ($shuffled as $prompt) {
            if (count($selected) >= $limit) {
                break;
            }
            if (in_array($prompt->id, $selectedIds, true)) {
                continue;
            }

            $type   = (string) $prompt->filter_type;
            $domain = $getDomain($type);

            $typeCap   = $maxPerType[$type] ?? $maxPerTypeDefault;
            $domainCap = $maxPerDomain[$domain] ?? $maxPerTypeDefault;

            if (($typeCount[$type] ?? 0) >= $typeCap) {
                continue;
            }
            if (($domainCount[$domain] ?? 0) >= $domainCap) {
                continue;
            }

            $selected[]           = $prompt;
            $selectedIds[]        = $prompt->id;
            $typeCount[$type]     = ($typeCount[$type] ?? 0) + 1;
            $domainCount[$domain] = ($domainCount[$domain] ?? 0) + 1;
        }

        // Pass 2: Jika masih kurang, longgarkan batas tipe tapi tetap patuhi batas domain & anti-duplikat
        if (count($selected) < $limit) {
            foreach ($shuffled as $prompt) {
                if (count($selected) >= $limit) {
                    break;
                }
                if (in_array($prompt->id, $selectedIds, true)) {
                    continue;
                }

                $domain    = $getDomain((string) $prompt->filter_type);
                $domainCap = $maxPerDomain[$domain] ?? $limit;

                if (($domainCount[$domain] ?? 0) >= $domainCap) {
                    continue;
                }

                $selected[]           = $prompt;
                $selectedIds[]        = $prompt->id;
                $domainCount[$domain] = ($domainCount[$domain] ?? 0) + 1;
            }
        }

        // Pass 3: Fallback terakhir hanya jika pool soal sangat sedikit (tetap anti-duplikat ID)
        if (count($selected) < $limit) {
            foreach ($shuffled as $prompt) {
                if (count($selected) >= $limit) {
                    break;
                }
                if (!in_array($prompt->id, $selectedIds, true)) {
                    $selected[]    = $prompt;
                    $selectedIds[] = $prompt->id;
                }
            }
        }

        return response()->json([
            'data'       => array_values($selected),
            'categories' => $selectedCategories,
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

        $items = Cache::remember('gk_pokemon_index_v4', 3600, function () {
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
        $value  = trim((string) $prompt->filter_value);
        $needle = strtolower($value);

        return match ($prompt->filter_type) {
            // Tipe & Status lama
            'pokemon_type' => strcasecmp((string) ($attrs['type_1'] ?? ''), $value) === 0
                || strcasecmp((string) ($attrs['type_2'] ?? ''), $value) === 0,
            'pokemon_dual_type' => $this->matchesDualType($attrs, $value),
            'pokemon_gen'       => (int) ($attrs['generation'] ?? 0) === (int) $value,
            'pokemon_legendary' => (bool) ($attrs['is_legendary'] ?? false) === true,
            'pokemon_mega'      => (bool) ($attrs['is_mega'] ?? false) === true,

            // Tipe tunggal / ganda
            'pokemon_mono_type' => trim((string) ($attrs['type_2'] ?? '')) === '',
            'pokemon_dual_any'  => trim((string) ($attrs['type_2'] ?? '')) !== '',

            // Statistik (format filter_value: "stat:nilai", contoh "hp:100")
            'pokemon_stat_min' => (function () use ($attrs, $value) {
                [$stat, $min] = array_pad(explode(':', $value, 2), 2, '');
                $val = $attrs[strtolower(trim($stat))] ?? null;
                return $val !== null && (int) $val >= (int) $min;
            })(),
            'pokemon_stat_max' => (function () use ($attrs, $value) {
                [$stat, $max] = array_pad(explode(':', $value, 2), 2, '');
                $val = $attrs[strtolower(trim($stat))] ?? null;
                return $val !== null && (int) $val <= (int) $max;
            })(),

            // Non-Legendary dengan Total Stat minimal
            'pokemon_non_legend_bst' => !(bool) ($attrs['is_legendary'] ?? false)
                && (int) ($attrs['total'] ?? 0) >= (int) $value,

            // Perbandingan antar stat (format: "attack>sp_atk")
            'pokemon_stat_compare' => (function () use ($attrs, $value) {
                [$left, $right] = array_pad(explode('>', $value, 2), 2, '');
                $leftVal  = $attrs[strtolower(trim($left))] ?? null;
                $rightVal = $attrs[strtolower(trim($right))] ?? null;
                return $leftVal !== null && $rightVal !== null && (int) $leftVal > (int) $rightVal;
            })(),

            // Baru (Pokemon_extended.csv): Warna, Egg Group, Ability, Hidden Ability, Baby, Mythical
            'pokemon_color'          => $needle !== '' && strtolower(trim((string) ($attrs['color'] ?? ''))) === $needle,
            'pokemon_egg_group'      => $needle !== '' && in_array($needle, array_map('strtolower', (array) ($attrs['egg_groups'] ?? [])), true),
            'pokemon_ability'        => $needle !== '' && in_array($needle, array_map('strtolower', (array) ($attrs['abilities'] ?? [])), true),
            'pokemon_hidden_ability' => $needle !== '' && strtolower(trim((string) ($attrs['hidden_ability'] ?? ''))) === $needle,
            'pokemon_baby'           => (bool) ($attrs['is_baby'] ?? false) === true,
            'pokemon_mythical'       => (bool) ($attrs['is_mythical'] ?? false) === true,

            default => false,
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

        $allItems = Cache::remember('gk_valorant_index_v2', 3600, function () {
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

        $items = Cache::remember('gk_general_games_index_v3', 3600, function () {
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
                        if ($this->hasDifferentNumberSuffix($normalizedInput, $norm)) {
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
        $type   = (string) $prompt->filter_type;
        $value  = trim((string) $prompt->filter_value);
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
     * LIVE RARITY HELPER (Aman dari Race Condition / Duplicate Entry 1062)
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

        $existingLog = DB::table('answer_logs')
            ->where('prompt_id', $promptId)
            ->where('session_id', $sessionId)
            ->first();

        if ($existingLog) {
            $existingTotal = DB::table('answer_logs')
                ->where('prompt_id', $promptId)
                ->count();

            $existingItem = DB::table('answer_logs')
                ->where('prompt_id', $promptId)
                ->where('domain', $existingLog->domain)
                ->where('item_id', $existingLog->item_id)
                ->count();

            $pickPercentage = $existingTotal > 0
                ? round(($existingItem / $existingTotal) * 100, 2)
                : 0.0;

            return [
                'final_score'     => (float) $existingLog->awarded_score,
                'base_score'      => $baseScore,
                'pick_percentage' => $pickPercentage,
                'total_picks'     => $existingTotal,
            ];
        }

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

        try {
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
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                $duplicateLog = DB::table('answer_logs')
                    ->where('prompt_id', $promptId)
                    ->where('session_id', $sessionId)
                    ->first();

                if ($duplicateLog) {
                    return [
                        'final_score'     => (float) $duplicateLog->awarded_score,
                        'base_score'      => $baseScore,
                        'pick_percentage' => $pickPercentage,
                        'total_picks'     => max(1, $existingTotal),
                    ];
                }
            } else {
                throw $e;
            }
        }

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
        $text = mb_strtolower(trim($value), 'UTF-8');
        $text = str_replace(['®', '™', '©', '℠', '&'], [' ', ' ', ' ', ' ', ' and '], $text);
        $text = Str::ascii($text);
        $text = preg_replace('/[^a-z0-9\s]/', ' ', $text) ?? '';
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        if ($text === '') {
            return '';
        }

        $aliasPatterns = [
            '/^gta\b/'                => 'grand theft auto',
            '/^fc\s*(\d{2})\b/'       => 'ea sports fc $1',
            '/^ea\s+fc\s*(\d{2})\b/'  => 'ea sports fc $1',
            '/^cod\b/'                => 'call of duty',
            '/^rdr\b/'                => 'red dead redemption',
            '/^csgo\b/'               => 'counter strike global offensive',
            '/^cs\s*2\b/'             => 'counter strike 2',
            '/^lol\b/'                => 'league of legends',
            '/^pubg\b/'               => 'playerunknowns battlegrounds',
            '/^ff\s*(\d+)\b/'         => 'final fantasy $1',
        ];

        foreach ($aliasPatterns as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        $romanToArabic = [
            '/\bvi$/'  => '6',
            '/\bv$/'   => '5',
            '/\biv$/'  => '4',
            '/\biii$/' => '3',
            '/\bii$/'  => '2',
        ];

        foreach ($romanToArabic as $pattern => $num) {
            $text = preg_replace($pattern, $num, $text) ?? $text;
        }

        return preg_replace('/[^a-z0-9]+/', '', $text) ?? '';
    }

    private function hasDifferentNumberSuffix(string $input, string $candidate): bool
    {
        $hasNumA = preg_match('/(\d+)$/', $input, $matchA);
        $hasNumB = preg_match('/(\d+)$/', $candidate, $matchB);

        return $hasNumA && $hasNumB && $matchA[1] !== $matchB[1];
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
