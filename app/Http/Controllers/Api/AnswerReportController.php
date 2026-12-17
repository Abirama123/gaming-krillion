<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AnswerReportController extends Controller
{
    /**
     * Simpan laporan dari tombol "Jawabanku Harusnya Benar".
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'prompt_id'        => 'required|integer',
            'submitted_answer' => 'required|string|max:150',
            'session_id'       => 'nullable|string|max:100',
            'reason'           => 'nullable|string|max:255',
        ]);

        $prompt = DB::table('prompts')->where('id', $validated['prompt_id'])->first();
        if (!$prompt) {
            return response()->json([
                'ok'      => false,
                'message' => 'Soal tidak ditemukan.',
            ], 404);
        }

        $answer = trim($validated['submitted_answer']);
        $norm   = preg_replace('/[^a-z0-9]+/', '', Str::ascii(strtolower($answer))) ?? '';

        // Cegah duplikasi laporan pending yang sama persis untuk soal yang sama
        $exists = DB::table('answer_reports')
            ->where('prompt_id', $prompt->id)
            ->where('normalized_answer', $norm)
            ->where('status', 'pending')
            ->exists();

        if (!$exists) {
            DB::table('answer_reports')->insert([
                'prompt_id'         => $prompt->id,
                'question_text'     => $prompt->question_text,
                'filter_type'       => $prompt->filter_type,
                'submitted_answer'  => $answer,
                'normalized_answer' => $norm,
                'session_id'        => $validated['session_id'] ?? null,
                'reason'            => $validated['reason'] ?? null,
                'status'            => 'pending',
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);
        }

        return response()->json([
            'ok'      => true,
            'message' => 'Laporan terkirim! Terima kasih, akan kami cek dan tambahkan jika valid.',
        ]);
    }

    /**
     * Daftar laporan pending (untuk kamu review manual).
     */
    public function index()
    {
        $reports = DB::table('answer_reports')
            ->where('status', 'pending')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $reports]);
    }

    /**
     * Approve laporan: masukkan sebagai alias ke trivia_items yang sudah ada,
     * atau ubah status menjadi approved/rejected.
     */
    public function approve(Request $request, int $id)
    {
        $report = DB::table('answer_reports')->where('id', $id)->first();
        if (!$report) {
            return response()->json(['ok' => false, 'message' => 'Laporan tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'trivia_item_id' => 'nullable|integer',
        ]);

        if (!empty($validated['trivia_item_id'])) {
            $item = DB::table('trivia_items')->where('id', $validated['trivia_item_id'])->first();
            if ($item) {
                $aliases = json_decode((string) ($item->aliases ?? '[]'), true) ?: [];
                if (!in_array($report->submitted_answer, $aliases, true)) {
                    $aliases[] = $report->submitted_answer;
                }

                DB::table('trivia_items')
                    ->where('id', $item->id)
                    ->update([
                        'aliases'    => json_encode(array_values(array_unique($aliases))),
                        'updated_at' => now(),
                    ]);

                Cache::forget('gk_pokemon_index_v2');
                Cache::forget('gk_valorant_index_v1');
                Cache::forget('gk_general_games_index_v1');
            }
        }

        DB::table('answer_reports')
            ->where('id', $id)
            ->update(['status' => 'approved', 'updated_at' => now()]);

        return response()->json([
            'ok'      => true,
            'message' => 'Laporan disetujui dan cache diperbarui.',
        ]);
    }
}
