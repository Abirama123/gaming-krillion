<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\GameTriviaController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AiPlaytestTrivia extends Command
{
    protected $signature = 'trivia:ai-playtest
                            {--rounds=5 : Jumlah soal acak yang akan diuji}
                            {--prompt-id= : Uji 1 soal spesifik berdasarkan ID}
                            {--category= : Filter kategori (pokemon, valorant, general)}
                            {--keep-logs : Jangan hapus dummy answer_logs setelah selesai}
                            {--auto-report : Kirim otomatis jawaban ragu/mismatch ke tabel answer_reports}';

    protected $description = 'Simulasi playtest otomatis menggunakan Gemini AI dengan berbagai persona pemain';

    public function handle(): int
    {
        $apiKey = (string) config('services.gemini.api_key');
        $model  = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');

        if ($apiKey === '') {
            $this->error('GEMINI_API_KEY belum diisi di .env / config/services.php');
            return self::FAILURE;
        }

        $rounds     = max(1, (int) $this->option('rounds'));
        $promptId   = $this->option('prompt-id');
        $category   = strtolower(trim((string) ($this->option('category') ?? '')));
        $keepLogs   = (bool) $this->option('keep-logs');
        $autoReport = (bool) $this->option('auto-report');

        $query = DB::table('prompts')->where('is_active', true);

        if ($promptId !== null && is_numeric($promptId)) {
            $prompts = $query->where('id', (int) $promptId)->get();
        } else {
            if ($category === 'pokemon') {
                $query->where('filter_type', 'like', 'pokemon_%');
            } elseif ($category === 'valorant') {
                $query->where('filter_type', 'like', 'valorant_%');
            } elseif ($category === 'general' || $category === 'games') {
                $query->where('filter_type', 'not like', 'pokemon_%')
                    ->where('filter_type', 'not like', 'valorant_%');
            }

            $prompts = $query->inRandomOrder()->limit($rounds)->get();
        }

        if ($prompts->isEmpty()) {
            $this->warn('Tidak ada soal aktif yang ditemukan.');
            return self::FAILURE;
        }

        $controller = app(GameTriviaController::class);
        $runPrefix  = 'ai-playtest-' . Str::random(8);

        $stats = [
            'total'     => 0,
            'accepted'  => 0,
            'confirm'   => 0,
            'rejected'  => 0,
            'mismatch'  => 0,
            'reported'  => 0,
            'dup_skip'  => 0,
        ];

        $catLabel = $category !== '' ? " [kategori: {$category}]" : '';
        $this->info("Memulai AI Playtest ({$prompts->count()} soal){$catLabel} — run ID: {$runPrefix}");
        $this->newLine();

        foreach ($prompts as $index => $prompt) {
            $no = $index + 1;
            $this->line("<fg=cyan>[Soal {$no}/{$prompts->count()}] #{$prompt->id} ({$prompt->filter_type}: {$prompt->filter_value})</>");
            $this->line("  {$prompt->question_text}");

            // Ambil daftar jawaban yang sudah pernah dilaporkan di DB untuk soal ini agar AI tidak mengulang
            $excludedAnswers = DB::table('answer_reports')
                ->where('prompt_id', $prompt->id)
                ->pluck('submitted_answer')
                ->filter()
                ->unique()
                ->values()
                ->all();

            $attempts = $this->generatePlayerAnswers($apiKey, $model, $prompt, $excludedAnswers);
            if (empty($attempts)) {
                $this->warn('  ! Gagal mendapat variasi jawaban dari Gemini.');
                $this->newLine();
                sleep(1);
                continue;
            }

            foreach ($attempts as $i => $attempt) {
                $persona  = (string) ($attempt['persona'] ?? 'player');
                $answer   = trim((string) ($attempt['answer'] ?? ''));
                $expected = (bool) ($attempt['expected_valid'] ?? false);
                $note     = trim((string) ($attempt['note'] ?? ''));

                if ($answer === '') {
                    continue;
                }

                $stats['total']++;
                $sessionId = "{$runPrefix}-p{$prompt->id}-a{$i}";

                $req = Request::create('/api/submit-answer', 'POST', [
                    'prompt_id'   => $prompt->id,
                    'answer_text' => $answer,
                    'session_id'  => $sessionId,
                ]);

                try {
                    $response = $controller->submitAnswer($req);
                    $data     = json_decode($response->getContent(), true) ?: [];
                } catch (\Throwable $e) {
                    $this->error("  [ERROR] ({$persona}) \"{$answer}\" -> {$e->getMessage()}");
                    continue;
                }

                $isValid    = (bool) ($data['valid'] ?? false);
                $needsConf  = (bool) ($data['needs_confirmation'] ?? false);
                $score      = $data['score'] ?? 0;
                $message    = (string) ($data['message'] ?? '');
                $suggestion = (string) ($data['suggestion'] ?? '');
                $matched    = (string) ($data['game']['title'] ?? '');

                if ($isValid) {
                    $stats['accepted']++;
                    $tag = $expected ? '<fg=green>✓ OK</>' : '<fg=yellow>⚠ LOLOS (cek lagi!)</>';
                    $this->line("  {$tag} [{$persona}] \"{$answer}\" -> {$matched} (score: {$score})");

                    if (!$expected) {
                        $stats['mismatch']++;
                        if ($note !== '') {
                            $this->line("      Catatan AI: {$note}");
                        }
                        if ($autoReport) {
                            $this->recordReport($prompt, $answer, $stats);
                        }
                    }
                } elseif ($needsConf) {
                    $stats['confirm']++;
                    $this->line("  <fg=blue>? KONFIRMASI</> [{$persona}] \"{$answer}\" -> Maksud kamu: {$suggestion}?");
                } else {
                    $stats['rejected']++;
                    if ($expected) {
                        $stats['mismatch']++;
                        $this->line("  <fg=red>✗ DITOLAK (seharusnya benar?)</> [{$persona}] \"{$answer}\" — {$message}");
                        if ($note !== '') {
                            $this->line("      Catatan AI: {$note}");
                        }
                        if ($autoReport) {
                            $this->recordReport($prompt, $answer, $stats);
                        }
                    } else {
                        $this->line("  <fg=gray>✗ DITOLAK (sesuai)</> [{$persona}] \"{$answer}\" — {$message}");
                    }
                }
            }

            $this->newLine();
            sleep(1);
        }

        if (!$keepLogs) {
            $deleted = DB::table('answer_logs')
                ->where('session_id', 'like', "{$runPrefix}%")
                ->delete();
            $this->line("<fg=gray>Dummy logs dibersihkan ({$deleted} baris).</>");
        } else {
            $this->line("<fg=yellow>Dummy logs disimpan dengan prefix session_id: {$runPrefix}</>");
        }

        $this->newLine();
        $this->info('=== RINGKASAN PLAYTEST ===');
        $this->line("Total percobaan : {$stats['total']}");
        $this->line("Diterima        : {$stats['accepted']}");
        $this->line("Perlu konfirmasi: {$stats['confirm']}");
        $this->line("Ditolak         : {$stats['rejected']}");
        $this->line("Mismatch (cek!) : {$stats['mismatch']}");
        if ($autoReport) {
            $this->line("Masuk reports   : {$stats['reported']}");
            $this->line("Duplikat diskip : {$stats['dup_skip']}");
        }

        return self::SUCCESS;
    }

    private function recordReport(object $prompt, string $answer, array &$stats): void
    {
        $normalizedAnswer = preg_replace('/[^a-z0-9]+/', '', Str::ascii(strtolower($answer))) ?? '';

        $alreadyReported = DB::table('answer_reports')
            ->where('prompt_id', $prompt->id)
            ->where('normalized_answer', $normalizedAnswer)
            ->exists();

        if ($alreadyReported) {
            $stats['dup_skip']++;
            $this->line("      <fg=gray>(Lewati report: sudah ada di answer_reports)</>");
            return;
        }

        DB::table('answer_reports')->insert([
            'prompt_id'         => $prompt->id,
            'question_text'     => $prompt->question_text,
            'filter_type'       => $prompt->filter_type,
            'submitted_answer'  => $answer,
            'normalized_answer' => $normalizedAnswer,
            'status'            => 'pending',
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        $stats['reported']++;
        $this->line("      <fg=magenta>→ Auto-reported ke answer_reports (pending)</>");
    }

    private function generatePlayerAnswers(string $apiKey, string $model, object $prompt, array $excludedAnswers = []): array
    {
        $excludeBlock = '';
        if (!empty($excludedAnswers)) {
            $limited = array_slice($excludedAnswers, -25);
            $excludeList = implode(', ', $limited);
            $excludeBlock = "\nDAFTAR TERLARANG (sudah pernah diuji/dilaporkan, WAJIB hindari & pilih judul lain):\n- {$excludeList}\n";
        }

        $filterType = (string) $prompt->filter_type;

        if (str_starts_with($filterType, 'pokemon_')) {
            $focusHints = [
                'Prioritaskan Pokémon Gen 1–3 yang ikonik maupun evolusi tengahnya.',
                'Prioritaskan Pokémon Gen 4–6 yang jarang disebut pemain kasual.',
                'Prioritaskan Pokémon dengan ability atau egg group unik.',
                'Prioritaskan Pokémon dual-type atau warna yang sering membuat orang ragu.',
            ];
        } elseif (str_starts_with($filterType, 'valorant_')) {
            $focusHints = [
                'Prioritaskan tim atau agent dari musim VCT 2021–2023.',
                'Prioritaskan tim atau agent dari musim VCT 2024–2026.',
                'Prioritaskan tim regional EMEA, Americas, Pacific, atau CN yang jarang disebut.',
            ];
        } else {
            $focusHints = [
                'Prioritaskan game indie atau RPG/action era 2000–2015.',
                'Prioritaskan game rilisan 2016–2024 dari genre strategy, racing, atau platformer.',
                'Prioritaskan game klasik legendaris (1990–2008) atau handheld/console.',
                'Prioritaskan game modern (2018–2026) yang sering disingkat pemain.',
                'Prioritaskan game dari developer Jepang atau Eropa yang tidak terlalu mainstream.',
            ];
        }
        $randomFocus = $focusHints[array_rand($focusHints)];

        $instruction = <<<TEXT
Kamu adalah simulasi 4 pemain game trivia "Gaming Krillion".
Buatkan tepat 4 percobaan jawaban untuk soal di bawah ini, dan balas HANYA dalam format JSON valid (tanpa markdown).

Detail soal:
- Soal: {$prompt->question_text}
- filter_type: {$prompt->filter_type}
- filter_value: {$prompt->filter_value}
- Fokus variasi putaran ini: {$randomFocus}
{$excludeBlock}
Aturan dataset:
- Jika filter_type diawali "pokemon_": hanya berlaku Pokémon Generasi 1 sampai 6.
- Jika filter_type diawali "valorant_": hanya berlaku data turnamen VCT 2021–2026.

Buat 4 persona ini:
1. "kasual": jawaban populer/mainstream atau singkatan yang sering dipakai gamer (expected_valid: true).
2. "typo": jawaban benar tapi ada salah ketik ringan 1–2 huruf (expected_valid: true).
3. "niche": jawaban benar tapi jarang kepikiran/obscure (expected_valid: true).
4. "edge_case": jawaban jebakan yang melanggar aturan soal (misal salah tipe/role, atau Pokémon Gen 7+) (expected_valid: false).

Format JSON wajib:
{
  "attempts": [
    {
      "persona": "kasual",
      "answer": "contoh jawaban",
      "expected_valid": true,
      "note": "Alasan singkat maksimal 1 kalimat"
    }
  ]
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
                                ['text' => $instruction],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature'      => 0.9,
                    ],
                ]);
        } catch (\Throwable $e) {
            $this->error('  [Connection Error] ' . $e->getMessage());
            return [];
        }

        if (!$response->successful()) {
            $this->error("  [HTTP {$response->status()}] " . $response->body());
            return [];
        }

        $text    = (string) $response->json('candidates.0.content.parts.0.text', '');
        $decoded = json_decode($text, true);

        if (!is_array($decoded) || empty($decoded['attempts']) || !is_array($decoded['attempts'])) {
            return [];
        }

        return $decoded['attempts'];
    }
}
