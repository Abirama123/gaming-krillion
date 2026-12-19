<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

        $targetName = trim((string) $request->input('target_name', ''));
        $rarityScore = $request->filled('rarity_score')
            ? max(1.0, min(100.0, (float) $request->input('rarity_score')))
            : $report->ai_rarity_score;

        $aliasMessage = '';

        if ($targetName !== '') {
            $added = $this->attachAliasToTriviaItem(
                $targetName,
                (string) $report->submitted_answer,
                (string) $report->filter_type
            );

            $aliasMessage = $added
                ? " & ditambahkan sebagai alias untuk \"{$targetName}\"."
                : " (tapi \"{$targetName}\" belum ada di trivia_items — hanya status yang diubah).";
        }

        DB::table('answer_reports')
            ->where('id', $id)
            ->update([
                'status'          => 'approved',
                'ai_matched_name' => $targetName !== '' ? $targetName : $report->ai_matched_name,
                'ai_rarity_score' => $rarityScore,
                'updated_at'      => now(),
            ]);

        return back()->with('success', "Laporan #{$id} (\"{$report->submitted_answer}\") disetujui{$aliasMessage}");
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

        Cache::forget('gk_pokemon_index_v2');
        Cache::forget('gk_valorant_index_v1');
        Cache::forget('gk_general_games_index_v1');

        return true;
    }
}
