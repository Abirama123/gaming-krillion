<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Review Laporan — Gaming Krillion</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen">
    <div class="max-w-7xl mx-auto px-4 py-8">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Admin Review Laporan</h1>
                <p class="text-sm text-slate-400 mt-1">
                    Pantau laporan jawaban pemain dan hasil verifikasi otomatis Gemini AI.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ url('/') }}"
                   class="px-3.5 py-2 rounded-lg text-sm font-medium bg-slate-800 hover:bg-slate-700 border border-slate-700 transition">
                    ← Kembali ke Game
                </a>
                <form method="POST" action="{{ route('admin.reports.run-ai') }}">
                    @csrf
                    <button type="submit"
                            class="px-4 py-2 rounded-lg text-sm font-semibold bg-indigo-600 hover:bg-indigo-500 transition shadow">
                        ✦ Cek AI (Limit 5)
                    </button>
                </form>
            </div>
        </div>

        {{-- Alerts --}}
        @if (session('success'))
            <div class="mb-4 px-4 py-3 rounded-lg bg-emerald-500/15 border border-emerald-500/40 text-emerald-200 text-sm">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-4 px-4 py-3 rounded-lg bg-rose-500/15 border border-rose-500/40 text-rose-200 text-sm">
                {{ session('error') }}
            </div>
        @endif

        @if (session('ai_output'))
            <div class="mb-4 p-4 rounded-lg bg-slate-900 border border-indigo-500/40 text-xs font-mono text-indigo-200 whitespace-pre-wrap">{{ session('ai_output') }}</div>
        @endif

        {{-- Stat Tabs --}}
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
            @php
                $tabs = [
                    'pending'  => ['label' => 'Pending',  'color' => 'amber'],
                    'approved' => ['label' => 'Approved', 'color' => 'emerald'],
                    'rejected' => ['label' => 'Rejected', 'color' => 'rose'],
                    'all'      => ['label' => 'Semua',    'color' => 'slate'],
                ];
            @endphp

            @foreach ($tabs as $key => $meta)
                @php $active = $status === $key; @endphp
                <a href="{{ route('admin.reports.index', ['status' => $key]) }}"
                   class="p-4 rounded-xl border transition {{ $active ? 'bg-slate-800 border-indigo-500 ring-1 ring-indigo-500/40' : 'bg-slate-900 border-slate-800 hover:border-slate-700' }}">
                    <div class="text-xs uppercase tracking-wider text-slate-400">{{ $meta['label'] }}</div>
                    <div class="text-2xl font-bold mt-1">{{ $counts[$key] }}</div>
                </a>
            @endforeach
        </div>

        {{-- Table --}}
        <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-800/70 text-slate-300 text-xs uppercase tracking-wider">
                        <tr>
                            <th class="px-4 py-3">#</th>
                            <th class="px-4 py-3">Jawaban & Soal</th>
                            <th class="px-4 py-3">Analisis AI</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 w-72">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        @forelse ($reports as $report)
                            <tr class="hover:bg-slate-800/30 align-top">
                                <td class="px-4 py-4 font-mono text-slate-400">#{{ $report->id }}</td>

                                <td class="px-4 py-4">
                                    <div class="font-semibold text-white text-base">
                                        "{{ $report->submitted_answer }}"
                                    </div>
                                    <div class="text-slate-300 mt-1">{{ $report->question_text }}</div>
                                    <div class="flex flex-wrap gap-2 mt-2 text-xs text-slate-400">
                                        <span class="px-2 py-0.5 rounded bg-slate-800 border border-slate-700 font-mono">
                                            {{ $report->filter_type }}
                                        </span>
                                        @if ($report->filter_value)
                                            <span class="px-2 py-0.5 rounded bg-slate-800 border border-slate-700 font-mono">
                                                {{ $report->filter_value }}
                                            </span>
                                        @endif
                                        <span>{{ \Carbon\Carbon::parse($report->created_at)->diffForHumans() }}</span>
                                    </div>
                                </td>

                                <td class="px-4 py-4 max-w-sm">
                                    @if ($report->ai_checked_at)
                                        @php
                                            $verdictClass = match ($report->ai_verdict) {
                                                'approve' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/40',
                                                'reject'  => 'bg-rose-500/15 text-rose-300 border-rose-500/40',
                                                default   => 'bg-amber-500/15 text-amber-300 border-amber-500/40',
                                            };
                                        @endphp
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold border {{ $verdictClass }}">
                                                {{ strtoupper($report->ai_verdict ?? 'REVIEW') }}
                                            </span>
                                            <span class="text-xs text-slate-400 font-mono">
                                                conf: {{ number_format((float) $report->ai_confidence, 2) }}
                                            </span>
                                            @if (!is_null($report->ai_rarity_score))
                                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-cyan-500/15 text-cyan-300 border border-cyan-500/40 font-mono">
                                                    rarity: {{ number_format((float) $report->ai_rarity_score, 0) }}
                                                </span>
                                            @endif
                                        </div>
                                        @if ($report->ai_matched_name)
                                            <div class="text-xs text-indigo-300 mt-1.5">
                                                Match: <span class="font-semibold">{{ $report->ai_matched_name }}</span>
                                            </div>
                                        @endif
                                        @if ($report->ai_reason)
                                            <p class="text-xs text-slate-400 mt-1 leading-relaxed">
                                                {{ $report->ai_reason }}
                                            </p>
                                        @endif
                                    @else
                                        <span class="text-xs text-slate-500 italic">Belum dicek AI</span>
                                    @endif
                                </td>

                                <td class="px-4 py-4">
                                    @php
                                        $statusClass = match ($report->status) {
                                            'approved' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/40',
                                            'rejected' => 'bg-rose-500/15 text-rose-300 border-rose-500/40',
                                            default    => 'bg-amber-500/15 text-amber-300 border-amber-500/40',
                                        };
                                    @endphp
                                    <span class="inline-block px-2.5 py-1 rounded-full text-xs font-semibold border {{ $statusClass }}">
                                        {{ ucfirst($report->status) }}
                                    </span>
                                </td>

                                <td class="px-4 py-4">
                                    @if ($report->status === 'pending')
                                        <form method="POST" action="{{ route('admin.reports.approve', $report->id) }}" class="space-y-2">
                                            @csrf
                                            <input type="text"
                                                   name="target_name"
                                                   value="{{ $report->ai_matched_name }}"
                                                   placeholder="Nama resmi utk alias (opsional)"
                                                   class="w-full px-2.5 py-1.5 rounded-lg bg-slate-950 border border-slate-700 text-xs text-slate-100 placeholder-slate-500 focus:outline-none focus:border-indigo-500">
                                            <input type="number"
                                                   step="0.01"
                                                   min="1"
                                                   max="100"
                                                   name="rarity_score"
                                                   value="{{ $report->ai_rarity_score }}"
                                                   placeholder="Rarity AI (1–100)"
                                                   class="w-full px-2.5 py-1.5 rounded-lg bg-slate-950 border border-slate-700 text-xs text-slate-100 placeholder-slate-500 focus:outline-none focus:border-indigo-500">
                                            <div class="flex gap-2">
                                                <button type="submit"
                                                        class="flex-1 px-3 py-1.5 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 transition">
                                                    ✓ Approve
                                                </button>
                                                <button type="submit"
                                                        formaction="{{ route('admin.reports.reject', $report->id) }}"
                                                        class="flex-1 px-3 py-1.5 rounded-lg text-xs font-semibold bg-rose-600/80 hover:bg-rose-500 transition">
                                                    ✗ Reject
                                                </button>
                                            </div>
                                        </form>
                                    @else
                                        <span class="text-xs text-slate-500">Sudah diproses</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-12 text-center text-slate-500">
                                    Tidak ada laporan dengan status "{{ $status }}".
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($reports->hasPages())
                <div class="px-4 py-3 border-t border-slate-800">
                    {{ $reports->links() }}
                </div>
            @endif
        </div>
    </div>
</body>
</html>
