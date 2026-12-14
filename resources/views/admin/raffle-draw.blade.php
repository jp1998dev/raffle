<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Raffle Draw - IDSC Hawaiian Aloha</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .raffle-drum { position: relative; max-width: 440px; margin: auto; padding: 18px 22px; border: 7px ridge #d2ae58; border-radius: 30% / 18%; background: linear-gradient(90deg, #163d30, #33705a 45%, #163d30); box-shadow: inset 0 0 28px #061d15, 0 15px 25px #00140d; }
        .drum-window { overflow: hidden; border-radius: 35% / 15%; background: linear-gradient(#163d30, #36755e 25%, #214e3d 50%, #36755e 75%, #163d30); text-align: center; }
        .drum-row { min-height: 60px; display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 8px; overflow-wrap: anywhere; }
        .drum-edge { opacity: .42; font-size: .9rem; }
        .drum-current { min-height: 90px; border-block: 2px solid #d5bd71; background: linear-gradient(90deg, #184d38, #327c5b, #184d38); color: #ffe599; }
        .drum-name { font-size: clamp(1.25rem, 3vw, 2rem); font-weight: 700; line-height: 1.15; }
        .drum-designation { font-size: .875rem; }
        .raffle-drum.is-spinning .drum-edge { animation: drum-motion .2s linear infinite alternate; }
        .winner-jar { position: relative; display: flex; flex-direction: column; min-height: 18rem; height: min(62vh, 34rem); padding: 1.5rem 1rem 1rem; border: 4px solid #d5bd71; border-radius: 2rem 2rem 2.8rem 2.8rem; background: linear-gradient(90deg, rgba(255,255,255,.52), rgba(208,255,234,.18) 15%, rgba(19,80,56,.18) 50%, rgba(255,255,255,.3) 87%, rgba(255,255,255,.5)); box-shadow: inset 12px 0 20px rgba(255,255,255,.18), inset -12px 0 20px rgba(7,48,34,.2), 0 12px 20px rgba(0,0,0,.25); color: #063b28; }
        .winner-jar::after { position: absolute; z-index: 0; top: 1.25rem; bottom: 1rem; left: 8%; width: .55rem; border-radius: 9999px; background: rgba(255,255,255,.32); content: ""; pointer-events: none; }
        .winner-jar-rim { position: absolute; z-index: 2; top: -.85rem; right: 12%; left: 12%; height: 1.45rem; border: 3px solid #d5bd71; border-radius: 9999px; background: linear-gradient(#f4e3a0, #c59d42); box-shadow: 0 3px 6px rgba(0,0,0,.25); }
        .winner-jar-scroll { position: relative; z-index: 1; flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: .25rem .4rem .5rem; scrollbar-color: #b89036 transparent; scrollbar-width: thin; }
        .winner-slip { border: 1px solid #d7ba67; border-radius: .75rem; background: rgba(255,251,235,.96); padding: .75rem; box-shadow: 0 3px 7px rgba(6,45,32,.14); overflow-wrap: anywhere; }
        @keyframes drum-motion { from { transform: translateY(-6px); } to { transform: translateY(6px); } }
        @media (prefers-reduced-motion: reduce) { .raffle-drum.is-spinning .drum-edge { animation: none; } }
        :fullscreen body { overflow-y: auto; padding: 1rem; }
        :fullscreen main { max-width: 100%; }
        :fullscreen .fullscreen-hide { display: none; }
        :fullscreen .draw-stage { min-height: calc(100vh - 5rem); }
        :fullscreen .draw-display { flex: 1; }
    </style>
</head>
<body class="min-h-screen bg-[#031b0f] text-emerald-100 p-4 md:p-8">
<main class="max-w-6xl mx-auto space-y-6">
    @if(config('raffle.mode') === 'test')
        <div class="bg-red-800 text-white font-bold p-4 text-center" role="status">TEST MODE — results are not official</div>
    @endif
    <header class="flex flex-wrap justify-between items-center gap-4">
        <div class="fullscreen-hide"><h1 class="text-2xl font-bold text-amber-200">IDSC Christmas and Year-End Party</h1>
            <p class="text-emerald-300">Hawaiian Aloha • December 14, 2026</p></div>
        <div class="flex flex-wrap gap-3 text-sm">
            <a href="{{ route('admin.dashboard') }}#raffle-controller" class="fullscreen-hide underline text-amber-300">Controller dashboard</a>
            <a href="{{ route('admin.raffle.settings') }}" class="fullscreen-hide underline text-amber-300">Prize settings</a>
            <button type="button" id="fullscreen" class="underline text-amber-300">Full screen</button>
            <button type="button" id="music" class="fullscreen-hide underline text-amber-300">Play music</button>
        </div>
    </header>
    <audio id="backgroundMusic" src="{{ asset('audio/drumroll.mp3') }}" loop preload="metadata"></audio>
    <audio id="winnerMusic" preload="metadata"></audio>
    <section class="fullscreen-hide rounded-xl border border-emerald-800 bg-[#062415] p-4 space-y-3">
        <h2 class="font-bold text-amber-200">Shuffle music</h2>
        <div class="flex flex-wrap gap-4 items-end">
            <label class="text-sm">Optional replacement for drumroll
                <input id="music-file" type="file" accept="audio/*,.mp3,.wav,.ogg,.m4a" class="block mt-1 text-sm text-emerald-200">
            </label>
            <label class="text-sm">Volume
                <input id="music-volume" type="range" min="0" max="1" step="0.05" value="0.7" class="block mt-1">
            </label>
            <label class="text-sm"><input id="auto-music" type="checkbox" checked> Play automatically while shuffling</label>
        </div>
        <p class="text-xs text-emerald-300">Drumroll plays while shuffling. Winner music starts at 0:31 when results appear. An optional replacement drumroll stays on this device until reload.</p>
    </section>
    <p id="music-message" role="status" class="text-sm text-amber-300"></p>
        <section class="draw-stage flex flex-col rounded-2xl border border-emerald-800 bg-[#062415] p-5 space-y-4">
            @if($prizes->isEmpty())
                <p role="status" class="rounded-lg border border-amber-700 p-3">No prizes are available to draw. <a class="underline text-amber-300" href="{{ route('admin.raffle.settings') }}">Review prize settings and planned counts.</a></p>
            @endif
            <div class="grid md:grid-cols-3 gap-3">
                <input type="hidden" id="prize" value="{{ $selectedPrize->id ?? '' }}" data-remaining="{{ $selectedPrize->draw_remaining ?? 0 }}">
                <label class="text-sm">Expected winners for this draw
                    <input id="count" type="number" min="1" value="1" class="block w-full mt-1 p-3 rounded-lg bg-emerald-950 border border-emerald-700">
                </label>
                <label class="text-sm">Stop mode
                    <select id="stop-mode" class="block w-full mt-1 p-3 rounded-lg bg-emerald-950 border border-emerald-700">
                        <option value="manual">Manual</option>
                        <option value="automatic">Automatic</option>
                    </select>
                </label>
                <label id="auto-stop-options" class="hidden text-sm">Automatic stop after (seconds)
                    <input id="auto-stop-seconds" type="number" min="1" max="2147483" step="1" value="15" class="block w-full mt-1 p-3 rounded-lg bg-emerald-950 border border-emerald-700">
                </label>
                <div class="flex gap-2 items-end">
                    <button id="start" type="button" class="rounded-lg bg-emerald-700 px-4 py-3 font-bold">Shuffle</button>
                    <button id="stop" type="button" disabled class="rounded-lg bg-rose-700 px-4 py-3 font-bold disabled:opacity-40">Stop and draw</button>
                </div>
            </div>
            <p class="fullscreen-hide text-sm text-emerald-300">The first shuffle validates the saved plan and locks roster details. Late check-ins can join the next shuffle. Choose any available general prize; the President draw comes last.</p>
            <p class="text-sm text-emerald-300">Automatic stop waits for the selected time and for every name to appear. You can stop manually at any time.</p>
            <div id="error" role="alert" class="hidden rounded-lg border border-red-600 bg-red-950 p-3"></div>
            <a href="{{ route('admin.raffle.settings') }}" id="settings-help" class="hidden underline text-amber-300">Review prize settings and planned winner counts</a>
            <div id="status" role="status" class="text-center text-xl text-amber-200">{{ $selectedPrize ? 'Ready to shuffle.' : 'Choose a prize in the controller dashboard to begin.' }}</div>
            <div class="draw-display grid lg:grid-cols-2 gap-6 items-center py-4">
                <div id="drum" class="raffle-drum w-full" aria-label="Raffle name drum">
                    <div class="drum-window">
                        <div id="drum-previous" class="drum-row drum-edge" aria-hidden="true"></div>
                        <div class="drum-row drum-current"><span id="shuffling-name" class="drum-name">Ready to shuffle</span><span id="shuffling-designation" class="drum-designation"></span></div>
                        <div id="drum-next" class="drum-row drum-edge" aria-hidden="true"></div>
                    </div>
                </div>
                <div class="winner-jar" role="region" aria-labelledby="winner-heading">
                    <div class="winner-jar-rim" aria-hidden="true"></div>
                    <h2 id="winner-heading" class="relative z-10 font-bold text-lg">Winners</h2>
                    <div id="winners" class="winner-jar-scroll grid gap-2 mt-3" aria-live="polite" aria-relevant="additions">
                        @forelse($winners as $winner)
                            <div class="winner-slip font-semibold" data-winner-id="{{ $winner->winner_id }}">{{ $winner->name }}@if($winner->designation) • {{ $winner->designation }}@endif</div>
                        @empty
                            <p data-empty-winners class="winner-slip text-emerald-800">Winners will appear here.</p>
                        @endforelse
                    </div>
                </div>
            </div>
            <p class="text-center text-xs text-emerald-300">The drum shows all checked-in employees who have not won this round, including those ineligible for this prize. The server selects winners only from the eligible category.</p>
            <button id="refresh" type="button" class="fullscreen-hide hidden underline text-amber-300">Refresh current prize inventory</button>
        </section>
</main>
<script>
    const audio = document.getElementById('backgroundMusic');
    const winnerAudio = document.getElementById('winnerMusic');
    const musicButton = document.getElementById('music');
    const musicFile = document.getElementById('music-file');
    const autoMusic = document.getElementById('auto-music');
    const musicMessage = document.getElementById('music-message');
    let musicUrl = null;
    let activeAudio = audio;
    let audioGeneration = 0;
    const winnerAudioReady = fetch(@json(asset('audio/babyboy.mp3')))
        .then(response => {
            if (!response.ok) throw new Error('Unable to load winner music.');
            return response.blob();
        })
        .then(blob => new Promise((resolve, reject) => {
            winnerAudio.addEventListener('loadedmetadata', () => {
                if (winnerAudio.duration <= 31) reject(new Error('Winner music is shorter than 0:31.'));
                else resolve(true);
            }, {once: true});
            winnerAudio.addEventListener('error', () => reject(new Error('Unable to load winner music.')), {once: true});
            winnerAudio.src = URL.createObjectURL(blob);
        }))
        .catch(error => { musicMessage.textContent = error.message; return false; });
    const setVolume = value => { audio.volume = value; winnerAudio.volume = value; };
    setVolume(Number(document.getElementById('music-volume').value));
    document.getElementById('music-volume').addEventListener('input', event => { setVolume(Number(event.target.value)); });
    [audio, winnerAudio].forEach(track => {
        track.addEventListener('play', () => { activeAudio = track; musicButton.textContent = 'Pause music'; });
        track.addEventListener('pause', () => { if (activeAudio === track) musicButton.textContent = 'Play music'; });
        track.addEventListener('error', () => { musicMessage.textContent = 'Unable to play the audio file.'; });
    });
    musicFile.addEventListener('change', () => {
        audio.pause();
        if (musicUrl) URL.revokeObjectURL(musicUrl);
        const file = musicFile.files[0];
        musicUrl = file ? URL.createObjectURL(file) : null;
        audio.src = musicUrl || @json(asset('audio/drumroll.mp3'));
        activeAudio = audio;
        musicMessage.textContent = file ? 'Replacement drumroll selected. Use Play music to preview it.' : 'Default drumroll selected.';
    });
    musicButton.addEventListener('click', async () => {
        try {
            if (activeAudio.paused) { await activeAudio.play(); musicMessage.textContent = ''; }
            else activeAudio.pause();
        } catch { musicMessage.textContent = 'Music could not play. Check the audio file and browser settings.'; }
    });
    document.getElementById('fullscreen').addEventListener('click', async () => {
        try {
            if (document.fullscreenElement) await document.exitFullscreen();
            else await document.documentElement.requestFullscreen();
        } catch { alert('Full screen is unavailable in this browser.'); }
    });
    document.addEventListener('fullscreenchange', () => {
        document.getElementById('fullscreen').textContent = document.fullscreenElement ? 'Exit full screen' : 'Full screen';
    });
    const start = document.getElementById('start');
    if (start) {
        const stop = document.getElementById('stop');
        const prize = document.getElementById('prize');
        const count = document.getElementById('count');
        const stopMode = document.getElementById('stop-mode');
        const autoStopOptions = document.getElementById('auto-stop-options');
        const autoStopSeconds = document.getElementById('auto-stop-seconds');
        const status = document.getElementById('status');
        const error = document.getElementById('error');
        const drum = document.getElementById('drum');
        const previousName = document.getElementById('drum-previous');
        const nextName = document.getElementById('drum-next');
        const shufflingName = document.getElementById('shuffling-name');
        const shufflingDesignation = document.getElementById('shuffling-designation');
        const winners = document.getElementById('winners');
        winners.scrollTop = winners.scrollHeight;
        const renderedWinnerIds = new Set(Array.from(
            winners.querySelectorAll('[data-winner-id]'),
            winner => winner.dataset.winnerId
        ));
        const pendingKey = @json('idsc-raffle-pending-'.config('raffle.mode'));
        let requestId = @json((string) \Illuminate\Support\Str::uuid());
        let generation = @json($state->generation);
        let shuffleId = null;
        let timer = null;
        let autoStopTimer = null;
        let autoMusicStarted = false;
        stopMode.addEventListener('change', () => {
            autoStopOptions.classList.toggle('hidden', stopMode.value !== 'automatic');
        });
        const setControlsDisabled = disabled => {
            prize.disabled = disabled; count.disabled = disabled;
            stopMode.disabled = disabled; autoStopSeconds.disabled = disabled;
        };
        const updateCount = () => {
            const remaining = Number(prize.dataset.remaining || 0);
            count.max = remaining;
            if (remaining && Number(count.value) > remaining) count.value = remaining;
            start.disabled = !prize.value || !remaining;
        };
        updateCount();
        const settingsHelp = document.getElementById('settings-help');
        const showError = message => { error.textContent = message; error.classList.remove('hidden'); settingsHelp.classList.remove('hidden'); };
        const parse = async response => {
            const data = await response.json();
            if (!response.ok) {
                const failure = new Error(data.message || Object.values(data.errors || {}).flat().join(' ') || 'Request failed.');
                failure.status = response.status;
                failure.drawNotRecorded = data.draw_not_recorded === true;
                throw failure;
            }
            return data;
        };
        async function submitPending() {
            const saved = localStorage.getItem(pendingKey);
            if (!saved) { showError('No saved draw request to retry.'); return; }
            stop.disabled = true;
            try {
                const data = await parse(await fetch(@json(route('admin.raffle.draw')), {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                    body: saved
                }));
                localStorage.removeItem(pendingKey);
                error.classList.add('hidden');
                settingsHelp.classList.add('hidden');
                winners.querySelector('[data-empty-winners]')?.remove();
                data.winners.forEach(person => {
                    const winnerId = String(person.winner_id);
                    if (renderedWinnerIds.has(winnerId)) return;
                    const card = document.createElement('div');
                    card.className = 'winner-slip font-semibold';
                    card.dataset.winnerId = winnerId;
                    card.textContent = [person.name, person.designation].filter(Boolean).join(' • ');
                    winners.appendChild(card);
                    renderedWinnerIds.add(winnerId);
                });
                winners.scrollTop = winners.scrollHeight;
                shufflingName.textContent = data.winners[0]?.name || '';
                shufflingDesignation.textContent = data.winners[0]?.designation || '';
                previousName.textContent = ''; nextName.textContent = '';
                status.textContent = 'Congratulations to the winners!';
                requestId = data.next_request_id;
                const selectedPrize = data.prizes.find(item => Number(item.id) === Number(prize.value));
                prize.dataset.remaining = selectedPrize?.draw_remaining || 0;
                setControlsDisabled(false);
                stop.textContent = 'Stop and draw';
                updateCount();
                if (!Number(prize.dataset.remaining)) status.textContent = 'This prize is fully drawn. Return to the controller dashboard to select another.';
                if (autoMusic.checked) {
                    audio.pause();
                    activeAudio = winnerAudio;
                    const generation = ++audioGeneration;
                    winnerAudioReady.then(ready => {
                        if (!ready || !autoMusic.checked || generation !== audioGeneration) return;
                        winnerAudio.currentTime = 31;
                        winnerAudio.play().catch(() => { musicMessage.textContent = 'Winner music could not play automatically. Exit full screen and press Play music.'; });
                    });
                }
                document.getElementById('refresh').classList.remove('hidden');
            } catch (e) {
                if (e.drawNotRecorded) {
                    localStorage.removeItem(pendingKey);
                    showError(e.message);
                    status.textContent = 'Draw was not completed.';
                    shufflingName.textContent = 'Ready to shuffle'; shufflingDesignation.textContent = '';
                    previousName.textContent = ''; nextName.textContent = '';
                    setControlsDisabled(false); start.disabled = false;
                    stop.textContent = 'Stop and draw';
                    stop.disabled = true;
                } else {
                    showError(`${e.message} Retry the saved draw to avoid a duplicate.`);
                    stop.textContent = 'Retry saved draw';
                    stop.disabled = false;
                }
            }
        }
        if (localStorage.getItem(pendingKey)) {
            start.disabled = true; setControlsDisabled(true);
            stop.disabled = false; stop.textContent = 'Retry saved draw';
            showError('A previous draw needs confirmation. Retry it before starting another.');
        }
        start.addEventListener('click', async () => {
            error.classList.add('hidden');
            settingsHelp.classList.add('hidden');
            const n = Number(count.value);
            if (!prize.value || !Number.isInteger(n) || n < 1 || n > Number(prize.dataset.remaining)) {
                showError('Select a prize and a valid number within its remaining stock.'); return;
            }
            const seconds = Number(autoStopSeconds.value);
            if (stopMode.value === 'automatic' && (!Number.isInteger(seconds) || seconds < 1 || seconds > 2147483)) {
                showError('Enter a whole number of seconds between 1 and 2147483 for automatic stop.'); return;
            }
            autoMusicStarted = false;
            audioGeneration++;
            winnerAudio.pause();
            if (autoMusic.checked) {
                autoMusicStarted = true;
                activeAudio = audio;
                audio.currentTime = 0;
                musicMessage.textContent = '';
                audio.play().catch(e => {
                    if (e.name !== 'AbortError') musicMessage.textContent = 'Drumroll could not play. Exit full screen and press Play music.';
                });
            }
            try {
                start.disabled = true;
                musicFile.disabled = true;
                setControlsDisabled(true);
                const data = await parse(await fetch(@json(route('admin.raffle.start')), {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                    body: JSON.stringify({prize_id: Number(prize.value), count: n, include_general_winners: true, generation})
                }));
                if (data.candidates.length < n) throw new Error('Not enough eligible participants. Check the winner count and checked-in participants.');
                if (!Array.isArray(data.display_candidates) || data.display_candidates.length === 0) throw new Error('Unable to load the names for the shuffle.');
                if (!Number.isInteger(data.shuffle_id) || data.shuffle_id < 1) throw new Error('Unable to secure the shuffle. Please try again.');
                generation = data.generation;
                shuffleId = data.shuffle_id;
                let index = 0;
                let autoStopReady = false;
                const renderDrum = () => {
                    const people = data.display_candidates;
                    if (autoStopReady && index >= people.length) {
                        stop.click();
                        return;
                    }
                    const current = people[index % people.length];
                    previousName.textContent = [people[(index + people.length - 1) % people.length].name, people[(index + people.length - 1) % people.length].designation].filter(Boolean).join(' • ');
                    shufflingName.textContent = current.name;
                    shufflingDesignation.textContent = current.designation || '';
                    nextName.textContent = [people[(index + 1) % people.length].name, people[(index + 1) % people.length].designation].filter(Boolean).join(' • ');
                    index++;
                };
                renderDrum();
                drum.classList.add('is-spinning');
                timer = setInterval(renderDrum, 75);
                stop.disabled = false;
                if (stopMode.value === 'automatic') {
                    status.textContent = `Shuffling… automatic stop after ${seconds} seconds and all names appear, or press Stop and draw now.`;
                    autoStopTimer = setTimeout(() => {
                        autoStopTimer = null;
                        autoStopReady = true;
                        if (index < data.display_candidates.length) status.textContent = 'Showing remaining names before automatically stopping…';
                    }, seconds * 1000);
                } else {
                    status.textContent = 'Shuffling… press Stop and draw when ready.';
                }
            } catch (e) {
                if (autoMusicStarted) audio.pause();
                autoMusicStarted = false;
                musicFile.disabled = false;
                setControlsDisabled(false);
                showError(e.message); start.disabled = false;
            }
        });
        stop.addEventListener('click', () => {
            if (stop.disabled) return;
            stop.disabled = true;
            if (autoStopTimer !== null) { clearTimeout(autoStopTimer); autoStopTimer = null; }
            if (timer) { clearInterval(timer); timer = null; }
            drum.classList.remove('is-spinning');
            if (autoMusicStarted) audio.pause();
            autoMusicStarted = false;
            musicFile.disabled = false;
            shufflingName.textContent = 'Selecting winner…'; shufflingDesignation.textContent = '';
            previousName.textContent = ''; nextName.textContent = '';
            if (!localStorage.getItem(pendingKey)) {
                localStorage.setItem(pendingKey, JSON.stringify({request_id: requestId, prize_id: Number(prize.value), count: Number(count.value), include_general_winners: true, generation, shuffle_id: shuffleId}));
            }
            submitPending();
        });
        document.getElementById('refresh').addEventListener('click', () => window.location.reload());
    }
</script>
</body>
</html>
