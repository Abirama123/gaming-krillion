<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class VerifyAnswerReports extends Command
{
    protected $signature = 'trivia:verify-reports
                            {--limit=10 : Maksimal jumlah laporan yang dicek sekali jalan}
                            {--dry-run : Hanya tampilkan hasil analisis AI tanpa mengubah database}';

    protected $description = 'Verifikasi semi-otomatis laporan jawaban pending menggunakan Gemini API';

    public function handle(): int
    {
        $apiKey = (string) config('services.gemini.api_key');
        $model  = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');

        if ($apiKey === '') {
            $this->error('GEMINI_API_KEY belum diisi di .env / config/services.php');
            return self::FAILURE;
        }

        $limit  = max(1, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $reports = DB::table('answer_reports as r')
            ->leftJoin('prompts as p', 'p.id', '=', 'r.prompt_id')
            ->where('r.status', 'pending')
            ->whereNull('r.ai_checked_at')
            ->orderBy('r.created_at')
            ->limit($limit)
            ->get([
                'r.id',
                'r.prompt_id',
                'r.question_text',
                'r.filter_type',
                'r.submitted_answer',
                'p.filter_value',
            ]);

        if ($reports->isEmpty()) {
            $this->info('Tidak ada laporan pending yang perlu dicek.');
            return self::SUCCESS;
        }

        foreach ($reports as $report) {
            $this->line("Mengecek #{$report->id}: \"{$report->submitted_answer}\" — {$report->question_text}");

            $analysis = $this->askGemini($apiKey, $model, $report);
            if (!$analysis) {
                $this->warn("  ! Gagal mendapat respons AI untuk laporan #{$report->id}");
                sleep(1);
                continue;
            }

            $verdict     = strtolower(trim((string) ($analysis['verdict'] ?? 'review')));
            $confidence  = max(0.0, min(1.0, (float) ($analysis['confidence'] ?? 0)));
            $matchedName = trim((string) ($analysis['matched_existing_name'] ?? ''));
            $rarityScore = isset($analysis['estimated_rarity_score']) && is_numeric($analysis['estimated_rarity_score'])
                ? max(1.0, min(100.0, (float) $analysis['estimated_rarity_score']))
                : null;
            $reason      = Str::limit(trim((string) ($analysis['reason'] ?? '')), 250, '');

            // Pengaman: jangan auto-reject jika alasan hanya karena keterbatasan tanggal rilis / knowledge cutoff AI
            if ($verdict === 'reject' && $this->reasonLooksLikeCutoffIssue($reason)) {
                $verdict = 'review';
                $confidence = min($confidence, 0.50);
                $this->warn('  ! Penolakan ditahan (indikasi game baru/knowledge cutoff), tetap pending untuk cek manual.');
            }

            $this->line(
                "  -> verdict={$verdict}, confidence={$confidence}, rarity=" . ($rarityScore ?? '-') . ", match=\"{$matchedName}\", reason=\"{$reason}\""
            );

            if ($dryRun) {
                sleep(1);
                continue;
            }

            $newStatus = 'pending';

            // Auto-approve hanya jika yakin >= 0.90 dan item memang ada di trivia_items
            if ($verdict === 'approve' && $confidence >= 0.90 && $matchedName !== '') {
                $added = $this->attachAliasToTriviaItem(
                    $matchedName,
                    (string) $report->submitted_answer,
                    (string) $report->filter_type
                );

                if ($added) {
                    $newStatus = 'approved';
                    $this->info("  ✓ Auto-approved & ditambahkan sebagai alias untuk \"{$matchedName}\"");
                } else {
                    $this->warn("  ? Item \"{$matchedName}\" tidak ditemukan di trivia_items, tetap pending untuk cek manual.");
                }
            } elseif ($verdict === 'reject' && $confidence >= 0.90) {
                $newStatus = 'rejected';
                $this->info('  ✗ Auto-rejected');
            }

            DB::table('answer_reports')
                ->where('id', $report->id)
                ->update([
                    'status'          => $newStatus,
                    'ai_verdict'      => $verdict,
                    'ai_confidence'   => $confidence,
                    'ai_matched_name' => $matchedName !== '' ? $matchedName : null,
                    'ai_rarity_score' => $rarityScore,
                    'ai_reason'       => $reason !== '' ? $reason : null,
                    'ai_checked_at'   => now(),
                    'updated_at'      => now(),
                ]);

            // Jeda ringan antar request agar aman dari rate limit
            sleep(1);
        }

        return self::SUCCESS;
    }

    private function reasonLooksLikeCutoffIssue(string $reason): bool
    {
        $lower = mb_strtolower($reason, 'UTF-8');
        $keywords = [
            'belum dirilis',
            'belum rilis',
            'belum keluar',
            'belum tersedia',
            'belum memiliki skor',
            'unreleased',
            'not yet released',
            'not released',
            'upcoming game',
            'knowledge cutoff',
        ];

        foreach ($keywords as $keyword) {
            if (str_contains($lower, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function askGemini(string $apiKey, string $model, object $report): ?array
    {
        $today = now()->toDateString();

        $prompt = <<<TEXT
Kamu adalah moderator trivia game "Gaming Krillion".
Tanggal hari ini adalah: {$today}.
Evaluasi laporan jawaban pemain ini dan balas HANYA dalam format JSON valid (tanpa markdown).

Aturan ketat dataset:
- Jika filter_type diawali "pokemon_": hanya berlaku Pokémon Generasi 1 sampai 6.
- Jika filter_type diawali "valorant_": hanya berlaku data turnamen VCT 2021–2026 (bukan ranked biasa).
- Setujui sebagai alias (verdict: "approve") hanya jika jawaban pemain adalah singkatan resmi, salah ketik ringan, atau nama alternatif sah dari entitas yang benar-benar cocok dengan soal.
- Tolak (verdict: "reject") jika jelas salah kategori, di luar aturan generasi/turnamen, atau ngasal/spam.
- PENTING (anti salah tolak): JANGAN gunakan verdict "reject" jika kamu menganggap sebuah game "belum dirilis", "belum punya skor Metacritic", atau kamu tidak yakin dengan rilisan terbaru (karena keterbatasan batas pengetahuan/cutoff). Dalam kasus tersebut, WAJIB gunakan verdict: "review" dengan confidence <= 0.50 agar dicek manual oleh admin.
- Jika ragu atau entitas mungkin benar tapi kamu tidak 100% yakin, gunakan verdict: "review".

Panduan estimated_rarity_score (skala 1–100, semakin jarang diketahui pemain semakin tinggi):
- 10–35: sangat populer/mainstream (hampir semua gamer langsung kepikiran, contoh: GTA V, Pikachu, Jett).
- 40–65: cukup dikenal/populer di kalangannya (contoh: Fatal Frame, Salamence).
- 70–95: niche/obscure/jarang disebut.
- Isi null jika verdict adalah "reject".

Data laporan:
- Soal: {$report->question_text}
- Filter type: {$report->filter_type}
- Filter value: {$report->filter_value}
- Jawaban yang dilaporkan pemain: {$report->submitted_answer}

Format JSON wajib:
{
  "verdict": "approve",
  "confidence": 0.95,
  "matched_existing_name": "Nama Resmi Entitas di Dataset atau string kosong",
  "estimated_rarity_score": 60,
  "reason": "Alasan singkat bahasa Indonesia maksimal 1 kalimat"
}
TEXT;

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        try {
            $response = Http::connectTimeout(10)
                ->timeout(30)
                ->withOptions([
                    'curl' => [
                        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                    ],
                ])
                ->post($url, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature'      => 0.1,
                    ],
                ]);
        } catch (\Throwable $e) {
            $this->error('  [Connection Error] ' . $e->getMessage());
            return null;
        }

        if (!$response->successful()) {
            $this->error("  [HTTP {$response->status()}] " . $response->body());
            return null;
        }

        $text    = (string) $response->json('candidates.0.content.parts.0.text', '');
        $decoded = json_decode($text, true);

        if (!is_array($decoded)) {
            $this->error('  [Invalid JSON] ' . $text);
            return null;
        }

        return $decoded;
    }

    private function attachAliasToTriviaItem(string $matchedName, string $newAlias, string $filterType): bool
    {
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

        if (!$item) {
            return false;
        }

        $aliases = json_decode((string) ($item->aliases ?? '[]'), true) ?: [];
        if (!in_array($newAlias, $aliases, true)) {
            $aliases[] = $newAlias;
        }

        DB::table('trivia_items')
            ->where('id', $item->id)
            ->update([
                'aliases'    => json_encode(array_values(array_unique($aliases))),
                'updated_at' => now(),
            ]);

        // Sinkron dengan key cache terbaru di GameTriviaController
        Cache::forget('gk_pokemon_index_v3');
        Cache::forget('gk_valorant_index_v2');
        Cache::forget('gk_general_games_index_v3');

        return true;
    }
}
