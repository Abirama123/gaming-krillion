<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gaming Krillion</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Press+Start+2P&display=swap" rel="stylesheet">
    <style>
        body {
            background-color: #06131c;
            background-image: radial-gradient(circle at 50% 0%, #0d2b3e 0%, #06131c 65%);
            font-family: 'Inter', sans-serif;
        }
        .font-pixel {
            font-family: 'Press Start 2P', monospace;
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-6px); }
            75% { transform: translateX(6px); }
        }
        .animate-shake {
            animation: shake 0.25s ease-in-out;
        }
    </style>
</head>
<body class="min-h-screen text-slate-100 flex flex-col items-center justify-center p-4">

    <main class="w-full max-w-2xl bg-[#0b1f2c]/95 border border-cyan-900/60 rounded-2xl shadow-2xl shadow-black/60 p-6 sm:p-8">

        <!-- Header -->
        <header class="flex items-start justify-between gap-4 pb-6 border-b border-cyan-900/40">
            <div>
                <h1 class="font-pixel text-lg sm:text-2xl text-cyan-400 tracking-wide leading-relaxed">
                    GAMING KRILLION
                </h1>
                <p class="text-xs sm:text-sm text-slate-400 mt-2">
                    Tebak game yang sah tapi paling jarang dipilih!
                </p>
            </div>
            <div class="text-right shrink-0">
                <span class="block text-[10px] sm:text-xs uppercase tracking-widest text-slate-400">
                    Total Skor
                </span>
                <span id="total-score" class="font-pixel text-lg sm:text-2xl text-amber-400 inline-block mt-1">
                    0
                </span>
            </div>
        </header>

        <!-- Start Screen -->
        <section id="start-screen" class="py-10 text-center space-y-6">
            <p class="text-sm sm:text-base text-slate-300 leading-relaxed max-w-md mx-auto">
                Kamu punya <strong class="text-white">7 soal</strong> dengan waktu
                <strong class="text-white">25 detik</strong> per soal. Semakin jarang jawaban
                yang kamu tebak, semakin tinggi skor rarity-nya!
            </p>
            <div>
                <button
                    id="start-btn"
                    type="button"
                    disabled
                    class="px-7 py-3.5 rounded-xl bg-slate-600 disabled:opacity-60 enabled:bg-cyan-500 enabled:hover:bg-cyan-400 text-slate-950 font-pixel text-xs sm:text-sm transition cursor-pointer disabled:cursor-not-allowed"
                >
                    Memuat Soal...
                </button>
            </div>
        </section>

        <!-- Game Screen -->
        <section id="game-screen" class="hidden pt-6 space-y-5">
            <!-- Progress & Timer -->
            <div class="space-y-2">
                <div class="flex items-center justify-between text-xs font-mono">
                    <span id="question-counter" class="text-slate-300">Soal 1 / 7</span>
                    <span id="timer-text" class="text-cyan-400 font-bold">25s</span>
                </div>
                <div class="w-full h-2.5 bg-slate-900 rounded-full overflow-hidden border border-slate-800">
                    <div id="timer-bar" class="h-full bg-emerald-400 transition-all duration-300" style="width: 100%;"></div>
                </div>
            </div>

            <!-- Question -->
            <h2 id="question-text" class="text-lg sm:text-xl font-bold text-white leading-snug pt-1"></h2>

            <!-- Input Form -->
            <form id="answer-form" class="flex gap-2.5">
                <input
                    id="answer-input"
                    type="text"
                    autocomplete="off"
                    placeholder="Ketik jawabanmu..."
                    class="flex-1 px-4 py-3 rounded-xl bg-[#071620] border border-cyan-800/80 focus:border-cyan-400 focus:outline-none text-white placeholder-slate-500 text-sm sm:text-base transition"
                >
                <button
                    id="submit-btn"
                    type="submit"
                    class="px-5 sm:px-6 py-3 rounded-xl bg-cyan-500 hover:bg-cyan-400 disabled:opacity-50 text-slate-950 font-semibold text-sm sm:text-base transition shrink-0 cursor-pointer"
                >
                    Kirim
                </button>
            </form>

            <!-- Confirmation Box (Typo / Partial Match) -->
            <div id="confirm-box" class="hidden p-3 rounded-xl bg-amber-500/10 border border-amber-500/40 flex flex-wrap items-center justify-between gap-2">
                <span id="confirm-text" class="text-xs sm:text-sm text-amber-300"></span>
                <div class="flex gap-2">
                    <button
                        id="confirm-yes-btn"
                        type="button"
                        class="px-3 py-1 rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 text-xs font-semibold cursor-pointer"
                    >
                        Ya, benar
                    </button>
                    <button
                        id="confirm-no-btn"
                        type="button"
                        class="px-3 py-1 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-200 text-xs font-semibold cursor-pointer"
                    >
                        Bukan
                    </button>
                </div>
            </div>

            <!-- Feedback & Report Button -->
            <div class="space-y-1">
                <p id="feedback-text" class="text-xs sm:text-sm min-h-[20px] text-rose-400"></p>
                <button
                    id="report-answer-btn"
                    type="button"
                    class="hidden text-xs text-amber-400 hover:text-amber-300 underline cursor-pointer"
                >
                    Jawabanku harusnya benar? Laporkan
                </button>
            </div>
        </section>

        <!-- Result Screen (Per Question) -->
        <section id="result-screen" class="hidden pt-6 space-y-5">
            <div class="p-5 rounded-xl bg-[#071620] border border-cyan-900/60 space-y-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <span class="text-[11px] uppercase tracking-wider text-slate-400">Jawabanmu</span>
                        <h3 id="result-title" class="text-xl font-bold text-white mt-0.5">-</h3>
                        <p id="result-meta" class="text-xs text-slate-400 mt-1"></p>
                    </div>
                    <div class="text-right shrink-0">
                        <span class="text-[11px] uppercase tracking-wider text-slate-400">Skor</span>
                        <div id="result-score" class="font-pixel text-xl text-amber-400 mt-1">0</div>
                    </div>
                </div>

                <div class="w-full h-3 bg-slate-900 rounded-full overflow-hidden border border-slate-800">
                    <div id="result-bar" class="h-full bg-cyan-400 transition-all duration-700" style="width: 0%;"></div>
                </div>

                <p id="tier-desc" class="text-xs sm:text-sm text-cyan-300 font-medium"></p>

                <!-- Tombol Report saat Waktu Habis -->
                <div id="timeout-report-wrap" class="hidden pt-2 border-t border-cyan-900/40 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs text-slate-400">
                        Jawaban terakhirmu: <strong id="timeout-last-answer" class="text-slate-200"></strong>
                    </span>
                    <button
                        id="timeout-report-btn"
                        type="button"
                        class="text-xs text-amber-400 hover:text-amber-300 underline cursor-pointer"
                    >
                        Jawabanku harusnya benar? Laporkan
                    </button>
                </div>
            </div>

            <div class="flex justify-end">
                <button
                    id="next-btn"
                    type="button"
                    class="px-6 py-3 rounded-xl bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-semibold text-sm transition cursor-pointer"
                >
                    Soal Berikutnya
                </button>
            </div>
        </section>

        <!-- Summary Screen -->
        <section id="summary-screen" class="hidden pt-6 space-y-6">
            <div class="text-center space-y-2 py-4 border-b border-cyan-900/40">
                <span class="text-xs uppercase tracking-widest text-slate-400">Skor Akhir</span>
                <div id="final-score" class="font-pixel text-3xl sm:text-4xl text-amber-400">0</div>
                <p id="final-tier-desc" class="text-sm text-cyan-300 pt-1"></p>
            </div>

            <ul id="summary-list" class="space-y-2.5 max-h-72 overflow-y-auto pr-1"></ul>

            <div class="text-center pt-2">
                <button
                    id="play-again-btn"
                    type="button"
                    class="px-7 py-3 rounded-xl bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-pixel text-xs sm:text-sm transition cursor-pointer"
                >
                    Main Lagi
                </button>
            </div>
        </section>
    </main>

    <footer class="mt-5 text-[11px] text-slate-500 text-center">
        Data game didukung oleh <span class="text-cyan-500/80">RAWG Video Games Database</span>
    </footer>

    <script>
        // Konfigurasi Permainan
        const QUESTION_TIME_SECONDS = 25;
        const SLOW_RESPONSE_THRESHOLD_MS = 3000;
        const SLOW_COMPENSATION_SECONDS = 5;
        const PROMPT_HISTORY_KEY = 'gk_recent_prompt_ids';
        const MAX_HISTORY_ROUNDS = 3;

        // State Permainan
        let prompts = [];
        let currentIndex = 0;
        let currentPrompt = null;
        let totalScore = 0;
        let timeLeft = QUESTION_TIME_SECONDS;
        let endTime = 0;
        let timerInterval = null;
        let isSubmitting = false;
        let questionResolved = false;
        let activeQuestionToken = 0;
        let activeSubmitController = null;
        let compensationUsedForQuestion = false;
        let roundResults = [];
        let pendingSuggestion = '';
        let lastRejectedAnswer = '';
        let lastAttemptAnswer = '';
        const sessionId = (crypto && crypto.randomUUID)
            ? crypto.randomUUID()
            : `sess-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

        // Referensi DOM
        const startScreen = document.getElementById('start-screen');
        const gameScreen = document.getElementById('game-screen');
        const resultScreen = document.getElementById('result-screen');
        const summaryScreen = document.getElementById('summary-screen');

        const startBtn = document.getElementById('start-btn');
        const totalScoreEl = document.getElementById('total-score');
        const questionCounter = document.getElementById('question-counter');
        const timerText = document.getElementById('timer-text');
        const timerBar = document.getElementById('timer-bar');
        const questionText = document.getElementById('question-text');

        const answerForm = document.getElementById('answer-form');
        const answerInput = document.getElementById('answer-input');
        const submitBtn = document.getElementById('submit-btn');
        const feedbackEl = document.getElementById('feedback-text');

        const confirmBox = document.getElementById('confirm-box');
        const confirmText = document.getElementById('confirm-text');
        const confirmYesBtn = document.getElementById('confirm-yes-btn');
        const confirmNoBtn = document.getElementById('confirm-no-btn');
        const reportBtn = document.getElementById('report-answer-btn');

        const resultTitle = document.getElementById('result-title');
        const resultScore = document.getElementById('result-score');
        const tierDesc = document.getElementById('tier-desc');
        const resultMeta = document.getElementById('result-meta');
        const resultBar = document.getElementById('result-bar');
        const timeoutReportWrap = document.getElementById('timeout-report-wrap');
        const timeoutLastAnswer = document.getElementById('timeout-last-answer');
        const timeoutReportBtn = document.getElementById('timeout-report-btn');
        const nextBtn = document.getElementById('next-btn');

        const finalScoreEl = document.getElementById('final-score');
        const finalTierDescEl = document.getElementById('final-tier-desc');
        const summaryList = document.getElementById('summary-list');
        const playAgainBtn = document.getElementById('play-again-btn');

        // Helper
        function shuffleArray(arr) {
            const copy = [...arr];
            for (let i = copy.length - 1; i > 0; i--) {
                const j = Math.floor(Math.random() * (i + 1));
                [copy[i], copy[j]] = [copy[j], copy[i]];
            }
            return copy;
        }

        function getRecentPromptHistory() {
            try {
                const raw = localStorage.getItem(PROMPT_HISTORY_KEY);
                const parsed = raw ? JSON.parse(raw) : [];
                return Array.isArray(parsed) ? parsed : [];
            } catch {
                return [];
            }
        }

        function savePromptHistory(ids) {
            try {
                const history = getRecentPromptHistory();
                history.push(ids);
                while (history.length > MAX_HISTORY_ROUNDS) {
                    history.shift();
                }
                localStorage.setItem(PROMPT_HISTORY_KEY, JSON.stringify(history));
            } catch {
                // Abaikan jika localStorage diblokir
            }
        }

        function getRarityLabel(score) {
            if (score >= 85) return 'LEGENDARIS — Jawaban super langka!';
            if (score >= 65) return 'SANGAT LANGKA — Jarang ada yang kepikiran!';
            if (score >= 45) return 'CUKUP LANGKA — Pilihan cerdas.';
            if (score >= 25) return 'POPULER — Cukup sering muncul.';
            return 'MAINSTREAM — Banyak yang menebak ini.';
        }

        function showReportOption(rejectedText) {
            lastRejectedAnswer = (rejectedText || '').trim();
            if (lastRejectedAnswer && reportBtn) {
                reportBtn.textContent = 'Jawabanku harusnya benar? Laporkan';
                reportBtn.disabled = false;
                reportBtn.classList.remove('hidden');
            }
        }

        function hideReportOption() {
            if (reportBtn) {
                reportBtn.classList.add('hidden');
            }
        }

        function hideConfirmation() {
            confirmBox.classList.add('hidden');
            pendingSuggestion = '';
        }

        async function sendReportRequest(answerText, buttonEl) {
            if (!answerText || !currentPrompt || !buttonEl) return;
            buttonEl.disabled = true;
            buttonEl.textContent = 'Mengirim laporan...';

            try {
                const res = await fetch('/api/report-answer', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        prompt_id: currentPrompt.id,
                        submitted_answer: answerText,
                        session_id: sessionId,
                    }),
                });
                const json = await res.json();
                buttonEl.textContent = json.message || 'Laporan terkirim!';
            } catch (err) {
                buttonEl.textContent = 'Gagal mengirim laporan.';
                buttonEl.disabled = false;
            }
        }

        // Load Soal dari API
        async function loadPrompts() {
            startBtn.disabled = true;
            startBtn.textContent = 'Memuat Soal...';
            startBtn.className = 'px-7 py-3.5 rounded-xl bg-slate-600 disabled:opacity-60 text-slate-950 font-pixel text-xs sm:text-sm transition cursor-not-allowed';

            try {
                const history = getRecentPromptHistory();
                const excludeIds = [...new Set(history.flat())];
                const url = excludeIds.length
                    ? `/api/daily-prompts?exclude=${encodeURIComponent(excludeIds.join(','))}`
                    : '/api/daily-prompts';

                const res = await fetch(url);
                const json = await res.json();
                prompts = shuffleArray(json.data || []);

                if (prompts.length > 0) {
                    startBtn.textContent = 'Mulai Main';
                    startBtn.disabled = false;
                    startBtn.className = 'px-7 py-3.5 rounded-xl bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-pixel text-xs sm:text-sm transition cursor-pointer';
                } else {
                    startBtn.textContent = 'Belum Ada Soal Tersedia';
                }
            } catch (err) {
                startBtn.textContent = 'Gagal Memuat Soal';
                console.error(err);
            }
        }

        // Timer berbasis timestamp (tidak berhenti saat submit)
        function updateTimerUI() {
            const clamped = Math.max(0, timeLeft);
            const pct = Math.min(100, (clamped / QUESTION_TIME_SECONDS) * 100);
            timerText.textContent = `${clamped}s`;
            timerBar.style.width = `${pct}%`;

            if (clamped <= 6) {
                timerText.className = 'text-rose-400 font-bold';
                timerBar.className = 'h-full bg-rose-500 transition-all duration-300';
            } else if (clamped <= 12) {
                timerText.className = 'text-amber-400 font-bold';
                timerBar.className = 'h-full bg-amber-400 transition-all duration-300';
            } else {
                timerText.className = 'text-cyan-400 font-bold';
                timerBar.className = 'h-full bg-emerald-400 transition-all duration-300';
            }
        }

        function stopTimer() {
            if (timerInterval) {
                clearInterval(timerInterval);
                timerInterval = null;
            }
        }

        function startTimer() {
            stopTimer();
            endTime = Date.now() + QUESTION_TIME_SECONDS * 1000;
            timeLeft = QUESTION_TIME_SECONDS;
            updateTimerUI();

            timerInterval = setInterval(() => {
                if (questionResolved) {
                    stopTimer();
                    return;
                }

                timeLeft = Math.max(0, Math.ceil((endTime - Date.now()) / 1000));
                updateTimerUI();

                if (timeLeft <= 0) {
                    stopTimer();
                    handleTimeout();
                }
            }, 250);
        }

        // Alur Permainan
        function startGame() {
            currentIndex = 0;
            totalScore = 0;
            roundResults = [];
            totalScoreEl.textContent = '0';

            savePromptHistory(prompts.map(p => p.id));

            startScreen.classList.add('hidden');
            summaryScreen.classList.add('hidden');
            resultScreen.classList.add('hidden');
            gameScreen.classList.remove('hidden');

            showCurrentQuestion();
        }

        function showCurrentQuestion() {
            activeQuestionToken += 1;
            questionResolved = false;
            currentPrompt = prompts[currentIndex];
            compensationUsedForQuestion = false;
            isSubmitting = false;
            lastRejectedAnswer = '';
            lastAttemptAnswer = '';

            if (activeSubmitController) {
                activeSubmitController.abort();
                activeSubmitController = null;
            }

            questionCounter.textContent = `Soal ${currentIndex + 1} / ${prompts.length}`;
            questionText.textContent = currentPrompt.question_text;

            answerInput.value = '';
            answerInput.disabled = false;
            submitBtn.disabled = false;
            feedbackEl.textContent = '';
            feedbackEl.className = 'text-xs sm:text-sm min-h-[20px] text-rose-400';

            hideConfirmation();
            hideReportOption();
            timeoutReportWrap.classList.add('hidden');

            resultScreen.classList.add('hidden');
            gameScreen.classList.remove('hidden');

            setTimeout(() => answerInput.focus(), 50);
            startTimer();
        }

        async function handleTimeout() {
            if (questionResolved) return;
            questionResolved = true;

            if (activeSubmitController) {
                activeSubmitController.abort();
                activeSubmitController = null;
            }

            const currentInputVal = answerInput.value.trim();
            if (currentInputVal) {
                lastAttemptAnswer = currentInputVal;
            }

            hideConfirmation();
            hideReportOption();
            answerInput.disabled = true;
            submitBtn.disabled = true;

            try {
                await fetch('/api/submit-answer', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        prompt_id: currentPrompt.id,
                        answer_text: '',
                        session_id: sessionId,
                        confirmed: false,
                        is_timeout: true,
                    }),
                });
            } catch {
                // Tetap lanjut ke layar hasil jika timeout gagal tercatat
            }

            showResult({
                title: 'Waktu Habis!',
                score: 0,
                meta: 'Tidak ada jawaban tepat waktu.',
                desc: 'Skor 0 — coba lebih cepat di soal berikutnya.',
                isTimeout: true,
            });
        }

        async function submitAnswer(rawText, confirmed = false) {
            const cleaned = (rawText || '').trim();
            if (!cleaned || isSubmitting || questionResolved) return;

            const requestToken = activeQuestionToken;
            lastAttemptAnswer = cleaned;
            isSubmitting = true;
            submitBtn.disabled = true;
            hideConfirmation();
            hideReportOption();

            feedbackEl.textContent = 'Memeriksa jawaban...';
            feedbackEl.className = 'text-xs sm:text-sm min-h-[20px] text-slate-400';

            const applySlowCompensation = () => {
                if (compensationUsedForQuestion || !isSubmitting || questionResolved || requestToken !== activeQuestionToken) return;
                compensationUsedForQuestion = true;
                endTime += SLOW_COMPENSATION_SECONDS * 1000;
                timeLeft = Math.max(0, Math.ceil((endTime - Date.now()) / 1000));
                updateTimerUI();
                feedbackEl.textContent = `Database agak lambat (>3 detik). Kamu dapat bonus waktu +${SLOW_COMPENSATION_SECONDS} detik!`;
                feedbackEl.className = 'text-xs sm:text-sm min-h-[20px] text-emerald-400';
            };

            const slowTimerId = setTimeout(applySlowCompensation, SLOW_RESPONSE_THRESHOLD_MS);
            const controller = new AbortController();
            activeSubmitController = controller;

            try {
                const res = await fetch('/api/submit-answer', {
                    method: 'POST',
                    signal: controller.signal,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        prompt_id: currentPrompt.id,
                        answer_text: cleaned,
                        session_id: sessionId,
                        confirmed: confirmed,
                        is_timeout: false,
                    }),
                });

                const data = await res.json();

                // Abaikan respons jika soal sudah timeout atau sudah pindah soal
                if (questionResolved || requestToken !== activeQuestionToken) return;

                if (data.needs_confirmation && data.suggestion) {
                    pendingSuggestion = data.suggestion;
                    confirmText.textContent = data.message || `Maksud kamu: ${data.suggestion}?`;
                    confirmBox.classList.remove('hidden');
                    feedbackEl.textContent = '';
                    return;
                }

                if (data.valid) {
                    questionResolved = true;
                    stopTimer();
                    const gained = Math.round((Number(data.score) || 0) * 100) / 100;
                    totalScore = Math.round((totalScore + gained) * 100) / 100;
                    totalScoreEl.textContent = totalScore.toFixed(0);

                    const metaParts = [];
                    if (data.game && data.game.release_year) metaParts.push(data.game.release_year);
                    if (data.total_reviews) metaParts.push(`Metric: ${Number(data.total_reviews).toLocaleString('id-ID')}`);

                    showResult({
                        title: data.game ? data.game.title : cleaned,
                        score: gained,
                        meta: metaParts.join(' • '),
                        desc: getRarityLabel(gained),
                        isTimeout: false,
                    });
                } else {
                    const errMsg = data.message || 'Jawaban tidak valid. Coba lagi!';
                    feedbackEl.textContent = errMsg;
                    feedbackEl.className = 'text-xs sm:text-sm min-h-[20px] text-rose-400 animate-shake';
                    setTimeout(() => feedbackEl.classList.remove('animate-shake'), 300);

                    showReportOption(cleaned);
                    answerInput.select();
                }
            } catch (err) {
                if (err.name === 'AbortError' || questionResolved || requestToken !== activeQuestionToken) {
                    return;
                }
                feedbackEl.textContent = 'Terjadi kesalahan saat memeriksa jawaban.';
                feedbackEl.className = 'text-xs sm:text-sm min-h-[20px] text-rose-400';
                console.error(err);
            } finally {
                clearTimeout(slowTimerId);
                if (activeSubmitController === controller) {
                    activeSubmitController = null;
                }
                if (requestToken === activeQuestionToken) {
                    isSubmitting = false;
                    if (!questionResolved) {
                        submitBtn.disabled = false;
                    }
                }
            }
        }

        function showResult({ title, score, meta, desc, isTimeout }) {
            roundResults.push({
                question: currentPrompt.question_text,
                answer: title,
                score: score,
                isTimeout: isTimeout,
            });

            resultTitle.textContent = title;
            resultScore.textContent = Number(score).toFixed(1);
            resultMeta.textContent = meta || '';
            tierDesc.textContent = desc || '';
            resultBar.style.width = `${Math.min(100, Math.max(0, score))}%`;
            resultBar.className = score >= 65
                ? 'h-full bg-amber-400 transition-all duration-700'
                : score > 0
                    ? 'h-full bg-cyan-400 transition-all duration-700'
                    : 'h-full bg-rose-500 transition-all duration-700';

            // Tampilkan tombol report jika waktu habis & pemain sempat mengetik/submit
            if (isTimeout && lastAttemptAnswer) {
                timeoutLastAnswer.textContent = `"${lastAttemptAnswer}"`;
                timeoutReportBtn.textContent = 'Jawabanku harusnya benar? Laporkan';
                timeoutReportBtn.disabled = false;
                timeoutReportWrap.classList.remove('hidden');
            } else {
                timeoutReportWrap.classList.add('hidden');
            }

            nextBtn.textContent = (currentIndex + 1 >= prompts.length)
                ? 'Lihat Ringkasan'
                : 'Soal Berikutnya';

            gameScreen.classList.add('hidden');
            resultScreen.classList.remove('hidden');
        }

        function showSummary() {
            const maxPossible = prompts.length * 100;
            finalScoreEl.textContent = totalScore.toFixed(1);

            const ratio = maxPossible > 0 ? totalScore / maxPossible : 0;
            if (ratio >= 0.7) {
                finalTierDescEl.textContent = 'Ensiklopedia Gaming! Jawabanmu hampir selalu tak terduga.';
            } else if (ratio >= 0.45) {
                finalTierDescEl.textContent = 'Keren! Wawasan gaming kamu di atas rata-rata.';
            } else if (ratio > 0) {
                finalTierDescEl.textContent = 'Lumayan! Coba cari jawaban yang lebih niche di ronde berikutnya.';
            } else {
                finalTierDescEl.textContent = 'Belum dapat poin — ayo coba lagi!';
            }

            summaryList.innerHTML = '';
            roundResults.forEach((item, idx) => {
                const li = document.createElement('li');
                li.className = 'p-3 rounded-xl bg-[#071620] border border-cyan-900/50 flex items-center justify-between gap-3';

                const textWrap = document.createElement('div');
                textWrap.className = 'min-w-0';

                const questionEl = document.createElement('p');
                questionEl.className = 'text-[11px] text-slate-400 truncate';
                questionEl.textContent = `Soal ${idx + 1}: ${item.question}`;

                const answerEl = document.createElement('p');
                answerEl.className = `text-sm font-semibold ${item.score > 0 ? 'text-white' : 'text-rose-400'} truncate`;
                answerEl.textContent = item.answer;

                textWrap.appendChild(questionEl);
                textWrap.appendChild(answerEl);

                const scoreEl = document.createElement('span');
                scoreEl.className = `font-pixel text-xs ${item.score > 0 ? 'text-amber-400' : 'text-slate-500'} shrink-0`;
                scoreEl.textContent = `+${Number(item.score).toFixed(1)}`;

                li.appendChild(textWrap);
                li.appendChild(scoreEl);
                summaryList.appendChild(li);
            });

            resultScreen.classList.add('hidden');
            summaryScreen.classList.remove('hidden');
        }

        // Event Listeners
        startBtn.addEventListener('click', startGame);

        answerInput.addEventListener('input', () => {
            const val = answerInput.value.trim();
            if (val) {
                lastAttemptAnswer = val;
            }
        });

        answerForm.addEventListener('submit', (e) => {
            e.preventDefault();
            submitAnswer(answerInput.value, false);
        });

        confirmYesBtn.addEventListener('click', () => {
            if (!pendingSuggestion) return;
            answerInput.value = pendingSuggestion;
            submitAnswer(pendingSuggestion, true);
        });

        confirmNoBtn.addEventListener('click', () => {
            hideConfirmation();
            answerInput.focus();
        });

        if (reportBtn) {
            reportBtn.addEventListener('click', () => {
                sendReportRequest(lastRejectedAnswer, reportBtn);
            });
        }

        if (timeoutReportBtn) {
            timeoutReportBtn.addEventListener('click', () => {
                sendReportRequest(lastAttemptAnswer, timeoutReportBtn);
            });
        }

        nextBtn.addEventListener('click', () => {
            currentIndex += 1;
            if (currentIndex >= prompts.length) {
                showSummary();
            } else {
                showCurrentQuestion();
            }
        });

        playAgainBtn.addEventListener('click', async () => {
            summaryScreen.classList.add('hidden');
            startScreen.classList.remove('hidden');
            await loadPrompts();
        });

        // Mulai muat soal saat halaman dibuka
        loadPrompts();
    </script>
</body>
</html>
