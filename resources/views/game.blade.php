<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gaming Krillion — Reverse Trivia</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600;800&family=Silkscreen:wght@400;700&display=swap" rel="stylesheet">
    <style>
        .font-pixel { font-family: 'Silkscreen', monospace; }
        .font-mono-tech { font-family: 'JetBrains Mono', monospace; }
    </style>
</head>
<body class="bg-[#07111a] text-slate-100 min-h-screen flex flex-col items-center justify-center p-4 font-sans">

    <div id="main-card" class="w-full max-w-2xl bg-[#0b1824] border border-cyan-950 rounded-2xl shadow-2xl p-6 md:p-8">
        <!-- Header Gameplay -->
        <div id="game-header" class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-xl md:text-2xl font-pixel tracking-tight text-cyan-400">GAMING KRILLION</h1>
                <p class="text-xs text-slate-400 mt-1">Tebak game yang sah tapi paling jarang dipilih!</p>
            </div>
            <div class="text-right">
                <span class="text-[10px] text-slate-400 uppercase font-mono-tech block">Total Skor</span>
                <span id="total-score" class="text-2xl font-mono-tech font-extrabold text-amber-400">0</span>
            </div>
        </div>

        <!-- Screen: Start -->
        <div id="start-screen" class="text-center py-8">
            <p class="text-slate-300 mb-6 text-sm leading-relaxed">
                Ada <span class="font-bold text-white">7 soal harian</span> (diacak setiap main) dengan waktu <span class="font-bold text-white">25 detik</span> per soal.<br>
                Ketik judul game bebas. Jika salah, kamu bisa terus mencoba sampai waktu habis!
            </p>
            <button id="start-btn" class="bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-bold px-8 py-3 rounded-xl transition cursor-pointer disabled:opacity-50" disabled>
                Memuat Soal...
            </button>
        </div>

        <!-- Screen: Gameplay -->
        <div id="game-screen" class="hidden">
            <div class="flex items-center justify-between text-xs text-slate-400 mb-2 font-mono-tech">
                <span id="question-counter">Soal 1 / 7</span>
                <span id="timer-text" class="font-bold text-base text-emerald-400">25s</span>
            </div>
            <div class="w-full bg-slate-900 h-2 rounded-full overflow-hidden mb-6">
                <div id="timer-bar" class="bg-emerald-400 h-full" style="width: 100%;"></div>
            </div>

            <h2 id="question-text" class="text-xl font-semibold text-white mb-5 leading-snug"></h2>

            <form id="answer-form" class="flex gap-2 mb-2">
                <input
                    id="game-input"
                    type="text"
                    autocomplete="off"
                    placeholder="Ketik judul game lalu Enter..."
                    class="flex-1 bg-[#07111a] border border-slate-700 focus:border-cyan-400 focus:outline-none rounded-xl px-4 py-3 text-white placeholder-slate-500"
                />
                <button
                    id="submit-btn"
                    type="submit"
                    class="bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-bold px-5 py-3 rounded-xl transition cursor-pointer disabled:opacity-50"
                >
                    Kirim
                </button>
            </form>

            <!-- Pesan Konfirmasi Auto-Correct -->
            <div id="suggestion-box" class="hidden mb-3">
                <button type="button" id="suggestion-btn" class="text-xs text-amber-300 hover:text-amber-200 underline underline-offset-4 cursor-pointer"></button>
                <span class="text-xs text-slate-400 ml-1">(tekan Enter untuk konfirmasi)</span>
            </div>

            <!-- Pesan Salah -->
            <p id="inline-error" class="hidden text-xs text-rose-400 mb-3"></p>

            <!-- Feedback Hasil Benar / Timeout -->
            <div id="feedback-box" class="hidden rounded-xl p-4 mb-4 border">
                <div class="flex items-center justify-between gap-2 mb-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span id="feedback-tier" class="hidden font-mono-tech text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded border"></span>
                        <span id="feedback-title" class="font-bold text-sm"></span>
                    </div>
                    <span id="feedback-score" class="font-mono-tech font-bold text-lg shrink-0"></span>
                </div>
                <p id="feedback-tier-msg" class="hidden text-xs font-mono-tech font-semibold mb-1"></p>
                <p id="feedback-detail" class="text-xs text-slate-300"></p>
                <div class="w-full bg-slate-950/60 h-2 rounded-full overflow-hidden mt-3">
                    <div id="rarity-bar" class="h-full transition-all duration-500" style="width: 0%;"></div>
                </div>
            </div>

            <div class="flex justify-end">
                <button id="next-btn" class="hidden bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-bold px-6 py-2.5 rounded-xl transition cursor-pointer">
                    Soal Berikutnya →
                </button>
            </div>
        </div>

        <!-- Screen: Summary (Krillion Style) -->
        <div id="summary-screen" class="hidden font-mono-tech">
            <div class="flex items-center justify-between mb-6">
                <span class="font-pixel text-lg text-cyan-400">KRILLION</span>
                <span class="text-xs tracking-widest text-slate-400 uppercase">Daily Dive Complete</span>
            </div>

            <!-- Big Pixel Score + Depth -->
            <div class="flex items-baseline gap-4 mb-6">
                <span id="final-score" class="font-pixel text-5xl md:text-6xl text-white leading-none">0</span>
                <span id="final-depth" class="text-sm text-cyan-400">-0m</span>
            </div>

            <!-- Bell Curve Distribution SVG -->
            <div class="relative w-full mb-2">
                <svg id="bell-curve-svg" viewBox="0 0 700 185" class="w-full h-auto overflow-visible">
                    <defs>
                        <linearGradient id="curveGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#22d3ee" stop-opacity="0.45"/>
                            <stop offset="100%" stop-color="#0ea5e9" stop-opacity="0.05"/>
                        </linearGradient>
                    </defs>
                    <path id="bell-area" fill="url(#curveGrad)" />
                    <path id="bell-stroke" fill="none" stroke="#38bdf8" stroke-width="2.5" />
                    <line x1="0" y1="145" x2="700" y2="145" stroke="#1e293b" stroke-width="1.5" />
                    <g id="bell-ticks" class="fill-slate-500 text-[12px]"></g>
                    <g id="you-marker" transform="translate(0, 0)">
                        <line x1="0" y1="128" x2="0" y2="145" stroke="#fb7185" stroke-width="2" />
                        <circle cx="0" cy="145" r="5" fill="#fb7185" />
                        <text x="0" y="175" text-anchor="middle" fill="#fb7185" font-size="13" font-weight="800">YOU</text>
                    </g>
                </svg>
            </div>

            <p id="percentile-text" class="text-xs tracking-widest uppercase text-cyan-300 mb-8">
                BETTER THAN 0.00% OF TODAY'S PLAYERS
            </p>

            <!-- Dive Log Depth Visualization -->
            <div class="mb-8">
                <div class="flex items-center gap-4 text-[11px] tracking-widest text-slate-400 uppercase mb-4">
                    <span class="text-slate-300">DIVE LOG</span>
                    <span>DEEPER = RARER</span>
                </div>

                <div class="relative w-full h-52 border-t border-dashed border-slate-700/80 pt-2">
                    <div class="absolute inset-x-0 top-0 flex items-center text-[10px] text-slate-600"><span class="-ml-1">0m</span></div>
                    <div class="absolute inset-x-0 top-1/4 border-t border-dashed border-slate-800/80 text-[10px] text-slate-600">-25</div>
                    <div class="absolute inset-x-0 top-1/2 border-t border-dashed border-slate-800/80 text-[10px] text-slate-600">-50</div>
                    <div class="absolute inset-x-0 top-3/4 border-t border-dashed border-slate-800/80 text-[10px] text-slate-600">-75</div>

                    <div id="dive-log-bars" class="relative z-10 grid grid-cols-7 h-full px-6"></div>
                </div>
            </div>

            <!-- THE BEARING (Tier List) -->
            <div class="mb-8">
                <div class="flex items-center gap-3 text-[11px] tracking-widest text-slate-400 uppercase mb-3">
                    <span>THE BEARING</span>
                    <div class="flex-1 border-t border-dashed border-slate-700"></div>
                </div>
                <div id="bearing-list" class="divide-y divide-slate-800/80 text-xs"></div>
            </div>

            <div class="flex flex-col sm:flex-row gap-3">
                <button id="share-btn" class="flex-1 bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-sans font-bold py-3 rounded-xl transition cursor-pointer">
                    Salin Hasil (Share)
                </button>
                <button id="reset-session-btn" class="flex-1 bg-purple-600 hover:bg-purple-500 text-white font-sans font-bold py-3 rounded-xl transition cursor-pointer">
                    Reset Session & Main Lagi
                </button>
            </div>
        </div>
    </div>

    <script>
        const TIME_LIMIT_MS = 25000;

        const TIERS = [
            {
                key: 'plankton',
                label: 'PLANKTON',
                range: '0-150',
                minTotal: 0,
                maxTotal: 150,
                minSingle: 0,
                textColor: 'text-slate-300',
                badgeClass: 'bg-slate-800 text-slate-200 border-slate-600',
                boxClass: 'bg-slate-900/80 border-slate-600/60',
                barClass: 'bg-slate-400',
                orbClass: 'bg-slate-300 shadow-[0_0_10px_rgba(203,213,225,0.7)]',
                lineClass: 'bg-slate-500/60',
                desc: 'Plankton. Plenty of ocean left down there.',
                singleDesc: 'Plankton — jawaban umum, masih banyak pilihan langka di bawah sana.',
            },
            {
                key: 'schooler',
                label: 'SCHOOLER',
                range: '151-250',
                minTotal: 151,
                maxTotal: 250,
                minSingle: 40,
                textColor: 'text-cyan-400',
                badgeClass: 'bg-cyan-950 text-cyan-300 border-cyan-500/50',
                boxClass: 'bg-cyan-950/40 border-cyan-500/40',
                barClass: 'bg-cyan-400',
                orbClass: 'bg-cyan-300 shadow-[0_0_12px_rgba(34,211,238,0.85)]',
                lineClass: 'bg-cyan-500/60',
                desc: 'Schooler. Swimming with the school.',
                singleDesc: 'Schooler — lumayan populer, ikut berenang bareng rombongan.',
            },
            {
                key: 'rare',
                label: 'RARE',
                range: '251-350',
                minTotal: 251,
                maxTotal: 350,
                minSingle: 60,
                textColor: 'text-rose-400',
                badgeClass: 'bg-rose-950 text-rose-300 border-rose-500/50',
                boxClass: 'bg-rose-950/40 border-rose-500/40',
                barClass: 'bg-rose-400',
                orbClass: 'bg-rose-400 shadow-[0_0_12px_rgba(251,113,133,0.9)]',
                lineClass: 'bg-rose-500/70',
                desc: 'Rare. Below the thermocline. Nice.',
                singleDesc: 'Rare — cukup jarang dipilih. Mantap!',
            },
            {
                key: 'deep_cut',
                label: 'DEEP CUT',
                range: '351-449',
                minTotal: 351,
                maxTotal: 449,
                minSingle: 75,
                textColor: 'text-purple-400',
                badgeClass: 'bg-purple-950 text-purple-300 border-purple-500/60',
                boxClass: 'bg-purple-950/50 border-purple-500/50',
                barClass: 'bg-purple-400',
                orbClass: 'bg-purple-400 shadow-[0_0_14px_rgba(192,132,252,0.95)]',
                lineClass: 'bg-purple-500/80',
                desc: 'Deep cut. Seriously deep dive.',
                singleDesc: 'Deep cut — menyelam sangat dalam!',
            },
            {
                key: 'krillion',
                label: 'KRILLION',
                range: '450+',
                minTotal: 450,
                maxTotal: Infinity,
                minSingle: 88,
                textColor: 'text-amber-400',
                badgeClass: 'bg-amber-950 text-amber-300 border-amber-400/60',
                boxClass: 'bg-amber-950/45 border-amber-400/50',
                barClass: 'bg-amber-400',
                orbClass: 'bg-amber-300 shadow-[0_0_14px_rgba(251,191,36,0.95)]',
                lineClass: 'bg-amber-400/80',
                desc: 'One in a krillion. Trench dweller. Absurd.',
                singleDesc: 'One in a krillion! Jawaban super langka.',
            },
        ];

        function getTierBySingleScore(score) {
            for (let i = TIERS.length - 1; i >= 0; i--) {
                if (score >= TIERS[i].minSingle) return TIERS[i];
            }
            return TIERS[0];
        }

        function getTierByTotalScore(total) {
            for (let i = TIERS.length - 1; i >= 0; i--) {
                if (total >= TIERS[i].minTotal) return TIERS[i];
            }
            return TIERS[0];
        }

        function generateSessionId() {
            return 'sess_' + Math.random().toString(36).substring(2) + Date.now().toString(36);
        }

        let sessionId = localStorage.getItem('gk_session_id');
        if (!sessionId) {
            sessionId = generateSessionId();
            localStorage.setItem('gk_session_id', sessionId);
        }

        let prompts = [];
        let currentIndex = 0;
        let totalScore = 0;
        let results = [];
        let rafId = null;
        let endTime = 0;
        let isSolved = false;
        let isSubmitting = false;
        let pendingSuggestion = null;

        const gameHeader = document.getElementById('game-header');
        const startScreen = document.getElementById('start-screen');
        const gameScreen = document.getElementById('game-screen');
        const summaryScreen = document.getElementById('summary-screen');
        const startBtn = document.getElementById('start-btn');
        const questionCounter = document.getElementById('question-counter');
        const questionText = document.getElementById('question-text');
        const timerText = document.getElementById('timer-text');
        const timerBar = document.getElementById('timer-bar');
        const answerForm = document.getElementById('answer-form');
        const gameInput = document.getElementById('game-input');
        const submitBtn = document.getElementById('submit-btn');
        const suggestionBox = document.getElementById('suggestion-box');
        const suggestionBtn = document.getElementById('suggestion-btn');
        const inlineError = document.getElementById('inline-error');
        const feedbackBox = document.getElementById('feedback-box');
        const feedbackTier = document.getElementById('feedback-tier');
        const feedbackTierMsg = document.getElementById('feedback-tier-msg');
        const feedbackTitle = document.getElementById('feedback-title');
        const feedbackScore = document.getElementById('feedback-score');
        const feedbackDetail = document.getElementById('feedback-detail');
        const rarityBar = document.getElementById('rarity-bar');
        const nextBtn = document.getElementById('next-btn');
        const totalScoreEl = document.getElementById('total-score');

        function shuffleArray(arr) {
            for (let i = arr.length - 1; i > 0; i--) {
                const j = Math.floor(Math.random() * (i + 1));
                [arr[i], arr[j]] = [arr[j], arr[i]];
            }
            return arr;
        }

              function getRecentPromptHistory() {
            try {
                const raw = localStorage.getItem('gk_recent_prompt_history');
                const parsed = raw ? JSON.parse(raw) : [];
                return Array.isArray(parsed) ? parsed.slice(-2) : [];
            } catch {
                return [];
            }
        }

        function savePromptSession(sessionPromptIds) {
            const history = getRecentPromptHistory();
            history.push(sessionPromptIds);
            // Simpan maksimal 2 sesi terakhir saja
            const trimmed = history.slice(-2);
            localStorage.setItem('gk_recent_prompt_history', JSON.stringify(trimmed));
        }

        async function loadPrompts() {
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
                } else {
                    startBtn.textContent = 'Belum Ada Soal Hari Ini';
                }
            } catch (err) {
                startBtn.textContent = 'Gagal Memuat Soal';
                console.error(err);
            }
        }


        startBtn.addEventListener('click', () => {
            startScreen.classList.add('hidden');
            gameScreen.classList.remove('hidden');
            showQuestion();
        });

        function showQuestion() {
            const prompt = prompts[currentIndex];
            isSolved = false;
            isSubmitting = false;
            pendingSuggestion = null;

            questionCounter.textContent = `Soal ${currentIndex + 1} / ${prompts.length}`;
            questionText.textContent = prompt.question_text;

            gameInput.value = '';
            gameInput.disabled = false;
            submitBtn.disabled = false;
            gameInput.focus();

            suggestionBox.classList.add('hidden');
            inlineError.classList.add('hidden');
            feedbackBox.classList.add('hidden');
            nextBtn.classList.add('hidden');

            cancelAnimationFrame(rafId);
            endTime = Date.now() + TIME_LIMIT_MS;
            tickTimer();
        }

        function tickTimer() {
            if (isSolved) return;

            const remainingMs = Math.max(0, endTime - Date.now());
            const pct = (remainingMs / TIME_LIMIT_MS) * 100;
            const sec = Math.ceil(remainingMs / 1000);

            timerBar.style.width = `${pct}%`;
            timerText.textContent = `${sec}s`;

            if (sec <= 7) {
                timerBar.className = 'bg-rose-500 h-full';
                timerText.className = 'font-bold text-base text-rose-400';
            } else {
                timerBar.className = 'bg-emerald-400 h-full';
                timerText.className = 'font-bold text-base text-emerald-400';
            }

            if (remainingMs <= 0) {
                handleTimeout();
                return;
            }

            rafId = requestAnimationFrame(tickTimer);
        }

        async function handleTimeout() {
            if (isSolved) return;
            cancelAnimationFrame(rafId);
            timerBar.style.width = '0%';
            timerText.textContent = '0s';

            const currentText = (pendingSuggestion || gameInput.value).trim();

            if (currentText.length >= 2) {
                await sendAnswer(currentText, true, true);
                if (isSolved) return;
            }

            isSolved = true;
            gameInput.disabled = true;
            submitBtn.disabled = true;
            suggestionBox.classList.add('hidden');
            inlineError.classList.add('hidden');

            results.push({
                question: prompts[currentIndex].question_text,
                title: currentText ? currentText : 'Waktu Habis',
                score: 0,
                valid: false
            });

            showFeedback(
                false,
                'Waktu habis!',
                '+0',
                currentText ? `Jawaban "${currentText}" tidak valid atau tidak ditemukan.` : 'Tidak ada jawaban yang dikirim.',
                0
            );
        }

        gameInput.addEventListener('input', () => {
            if (pendingSuggestion) {
                pendingSuggestion = null;
                suggestionBox.classList.add('hidden');
            }
        });

        suggestionBtn.addEventListener('click', () => {
            if (pendingSuggestion && !isSolved) {
                sendAnswer(pendingSuggestion, true, false);
            }
        });

        answerForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (isSolved || isSubmitting) return;

            if (pendingSuggestion) {
                await sendAnswer(pendingSuggestion, true, false);
                return;
            }

            const answerText = gameInput.value.trim();
            if (answerText.length < 2) return;

            await sendAnswer(answerText, false, false);
        });

        async function sendAnswer(answerText, confirmed, isTimeout) {
            if (isSolved || isSubmitting) return;
            isSubmitting = true;
            submitBtn.disabled = true;
            inlineError.classList.add('hidden');
            suggestionBox.classList.add('hidden');

            const prompt = prompts[currentIndex];

            try {
                const res = await fetch('/api/submit-answer', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        prompt_id: prompt.id,
                        answer_text: answerText,
                        session_id: sessionId,
                        confirmed: confirmed,
                        is_timeout: isTimeout,
                    })
                });

                const data = await res.json();

                if (res.status === 422 && data.locked) {
                    isSolved = true;
                    cancelAnimationFrame(rafId);
                    gameInput.disabled = true;
                    results.push({ question: prompt.question_text, title: 'Sudah dijawab', score: 0, valid: false });
                    showFeedback(false, 'Sudah Dijawab', '+0', data.message, 0);
                    return;
                }

                if (data.needs_confirmation && data.suggestion) {
                    pendingSuggestion = data.suggestion;
                    suggestionBtn.textContent = `Maksudmu "${data.suggestion}"?`;
                    suggestionBox.classList.remove('hidden');
                    gameInput.focus();
                    return;
                }

                if (data.valid) {
                    isSolved = true;
                    cancelAnimationFrame(rafId);
                    pendingSuggestion = null;
                    gameInput.disabled = true;

                    const scoreNum = Number(data.score);
                    totalScore += scoreNum;
                    totalScoreEl.textContent = Math.round(totalScore);
                    results.push({
                        question: prompt.question_text,
                        title: data.game.title,
                        score: scoreNum,
                        valid: true
                    });

                    showFeedback(
                        true,
                        `${data.game.title} (${data.game.release_year})`,
                        `+${scoreNum.toFixed(2)}`,
                        `Total review Steam: ${Number(data.total_reviews).toLocaleString('id-ID')} • Dipilih ${data.pick_percentage}% pemain lain`,
                        scoreNum
                    );
                } else {
                    pendingSuggestion = null;
                    if (!isTimeout) {
                        inlineError.textContent = data.message || 'Jawaban salah, coba lagi!';
                        inlineError.classList.remove('hidden');
                        gameInput.value = '';
                        gameInput.focus();
                    }
                }
            } catch (err) {
                console.error(err);
                if (!isTimeout) {
                    inlineError.textContent = 'Gagal terhubung ke server. Coba lagi!';
                    inlineError.classList.remove('hidden');
                }
            } finally {
                isSubmitting = false;
                if (!isSolved) {
                    submitBtn.disabled = false;
                }
            }
        }

        function showFeedback(isValid, title, scoreText, detail, barScore) {
            feedbackBox.className = 'rounded-xl p-4 mb-4 border';

            if (isValid) {
                const tier = getTierBySingleScore(barScore);
                feedbackBox.classList.add(...tier.boxClass.split(' '));

                feedbackTier.textContent = tier.label;
                feedbackTier.className = `font-mono-tech text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded border ${tier.badgeClass}`;

                feedbackTierMsg.textContent = tier.singleDesc;
                feedbackTierMsg.className = `text-xs font-mono-tech font-semibold mb-1 ${tier.textColor}`;

                feedbackTitle.className = `font-bold text-sm text-white`;
                feedbackScore.className = `font-mono-tech font-bold text-lg shrink-0 ${tier.textColor}`;
                rarityBar.className = `h-full transition-all duration-500 ${tier.barClass}`;
            } else {
                feedbackBox.classList.add('bg-rose-950/50', 'border-rose-500/40');
                feedbackTier.className = 'hidden';
                feedbackTierMsg.className = 'hidden';
                feedbackTitle.className = 'font-bold text-sm text-rose-400';
                feedbackScore.className = 'font-mono-tech font-bold text-lg shrink-0 text-rose-400';
                rarityBar.className = 'h-full transition-all duration-500 bg-rose-500';
            }

            feedbackTitle.textContent = title;
            feedbackScore.textContent = scoreText;
            feedbackDetail.textContent = detail;
            rarityBar.style.width = `${Math.min(100, Math.max(0, barScore))}%`;

            nextBtn.textContent = currentIndex < prompts.length - 1 ? 'Soal Berikutnya →' : 'Lihat Hasil Akhir';
            nextBtn.classList.remove('hidden');
        }

        nextBtn.addEventListener('click', () => {
            currentIndex++;
            if (currentIndex < prompts.length) {
                showQuestion();
            } else {
                showSummary();
            }
        });

        function showSummary() {
            gameHeader.classList.add('hidden');
            gameScreen.classList.add('hidden');
            summaryScreen.classList.remove('hidden');

            const roundedTotal = Math.round(totalScore);
            const depthMeters = roundedTotal * 10;

            document.getElementById('final-score').textContent = roundedTotal;
            document.getElementById('final-depth').textContent = `-${depthMeters.toLocaleString('en-US')}m`;

            renderBellCurve(roundedTotal);
            renderDiveLog();
            renderBearing(roundedTotal);
        }

        function renderBellCurve(score) {
            const mean = 300;
            const std = 100;
            const maxX = 700;
            const baseY = 145;
            const maxHeight = 120;

            let points = [];
            for (let x = 0; x <= maxX; x += 5) {
                const z = (x - mean) / std;
                const y = Math.exp(-0.5 * z * z);
                const svgY = baseY - (y * maxHeight);
                points.push(`${x},${svgY.toFixed(2)}`);
            }

            document.getElementById('bell-stroke').setAttribute('d', 'M ' + points.join(' L '));
            document.getElementById('bell-area').setAttribute('d', `M 0,${baseY} L ` + points.join(' L ') + ` L ${maxX},${baseY} Z`);

            const ticksEl = document.getElementById('bell-ticks');
            ticksEl.innerHTML = [0, 100, 200, 300, 400, 500, 600, 700].map(v => {
                const anchor = v === 0 ? 'start' : (v === 700 ? 'end' : 'middle');
                return `
                    <line x1="${v}" y1="${baseY}" x2="${v}" y2="${baseY + 5}" stroke="#334155" stroke-width="1" />
                    <text x="${v}" y="${baseY + 18}" text-anchor="${anchor}">${v}</text>
                `;
            }).join('');

            const clampedScore = Math.max(0, Math.min(maxX, score));
            document.getElementById('you-marker').setAttribute('transform', `translate(${clampedScore}, 0)`);

            const zScore = (clampedScore - mean) / std;
            const percentile = normalCDF(zScore) * 100;
            document.getElementById('percentile-text').textContent =
                `BETTER THAN ${percentile.toFixed(2)}% OF TODAY'S PLAYERS`;
        }

        function normalCDF(z) {
            const t = 1 / (1 + 0.2316419 * Math.abs(z));
            const d = 0.3989423 * Math.exp(-z * z / 2);
            let p = d * t * (0.3193815 + t * (-0.3565638 + t * (1.781478 + t * (-1.821256 + t * 1.330274))));
            return z > 0 ? 1 - p : p;
        }

        function renderDiveLog() {
            const container = document.getElementById('dive-log-bars');
            container.innerHTML = results.map((r, i) => {
                const depthPct = r.valid ? Math.min(95, Math.max(10, r.score)) : 8;
                const tier = r.valid ? getTierBySingleScore(r.score) : null;
                const lineColor = tier ? tier.lineClass : 'bg-rose-500/80';
                const orbColor = tier ? tier.orbClass : 'bg-rose-500 shadow-[0_0_12px_rgba(244,63,94,0.9)]';

                return `
                    <div class="relative flex flex-col items-center h-full group" title="#${i + 1}: ${r.title} (${r.score.toFixed(2)})">
                        <div class="w-[1.5px] ${lineColor}" style="height: ${depthPct}%;"></div>
                        <div class="w-3 h-3 rounded-full ${orbColor} -mt-1"></div>
                        <div class="opacity-0 group-hover:opacity-100 transition absolute bottom-0 bg-slate-900 border border-slate-700 text-[10px] px-2 py-1 rounded whitespace-nowrap pointer-events-none z-20">
                            ${r.title} (${Math.round(r.score)})
                        </div>
                    </div>
                `;
            }).join('');
        }

        function renderBearing(total) {
            const currentTier = getTierByTotalScore(total);
            const list = document.getElementById('bearing-list');

            list.innerHTML = TIERS.map(t => {
                const isCurrent = t.key === currentTier.key;
                return `
                    <div class="flex items-center gap-4 py-2.5 px-2 rounded transition ${isCurrent ? 'bg-slate-800/50' : 'opacity-50'}">
                        <span class="w-2.5 h-2.5 rounded-full shrink-0 ${t.barClass}"></span>
                        <span class="w-16 font-bold shrink-0 ${t.textColor}">${t.range}</span>
                        <span class="${isCurrent ? 'text-white font-bold' : 'text-slate-400'}">${t.desc}</span>
                    </div>
                `;
            }).join('');
        }

        document.getElementById('share-btn').addEventListener('click', () => {
            const bars = results.map(r => {
                if (!r.valid) return '⬛';
                const t = getTierBySingleScore(r.score);
                if (t.key === 'krillion') return '🟨';
                if (t.key === 'deep_cut') return '🟪';
                if (t.key === 'rare') return '🟥';
                if (t.key === 'schooler') return '🟦';
                return '⬜';
            }).join('');

            const shareText = `Gaming Krillion\nSkor: ${Math.round(totalScore)} / ${prompts.length * 100}\n${bars}`;
            navigator.clipboard.writeText(shareText);

            const shareBtn = document.getElementById('share-btn');
            shareBtn.textContent = 'Tersalin!';
            setTimeout(() => shareBtn.textContent = 'Salin Hasil (Share)', 2000);
        });

        // Reset session agar bisa langsung mengulang game dari awal
              document.getElementById('reset-session-btn').addEventListener('click', () => {
            if (prompts.length > 0) {
                savePromptSession(prompts.map(p => p.id));
            }
            localStorage.setItem('gk_session_id', generateSessionId());
            location.reload();
        });


        loadPrompts();
    </script>
</body>
</html>
