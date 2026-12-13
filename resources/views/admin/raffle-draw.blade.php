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
                <label class="text-sm">Prize category and item
                    <select id="prize" class="block w-full mt-1 p-3 rounded-lg bg-emerald-950 border border-emerald-700">
                        @foreach($prizes as $prize)
                            <option value="{{ $prize->id }}" data-tier="{{ $prize->tier }}" data-remaining="{{ $prize->draw_remaining }}">{{ $prize->tier }}: {{ $prize->code }} - {{ $prize->name }} ({{ $prize->draw_remaining }} remaining)</option>
                        @endforeach
                    </select>
                </label>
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
            <div id="president-options" class="hidden rounded-lg border border-amber-700 p-3 text-sm space-y-1">
                <label><input id="include-general-winners" type="checkbox" checked> Return general-prize winners for the President / Grand Prize draw</label>
                <p class="text-emerald-300">Only checked-in Category 2 employees can enter. Previous President winners remain excluded. Turning this off may leave no candidates because general prizes cover all attendees.</p>
            </div>
            <div id="error" role="alert" class="hidden rounded-lg border border-red-600 bg-red-950 p-3"></div>
            <a href="{{ route('admin.raffle.settings') }}" id="settings-help" class="hidden underline text-amber-300">Review prize settings and planned winner counts</a>
            <div id="status" role="status" class="text-center text-xl text-amber-200">Choose a prize to begin.</div>
            <div class="draw-display grid lg:grid-cols-2 gap-6 items-center py-4">
                <div id="drum" class="raffle-drum w-full" aria-label="Raffle name drum">
                    <div class="drum-window">
                        <div id="drum-previous" class="drum-row drum-edge" aria-hidden="true"></div>
                        <div class="drum-row drum-current"><span id="shuffling-name" class="drum-name">Ready to shuffle</span><span id="shuffling-designation" class="drum-designation"></span></div>
                        <div id="drum-next" class="drum-row drum-edge" aria-hidden="true"></div>
                    </div>
                </div>
                <div class="rounded-2xl border-2 border-amber-300 bg-amber-50 p-5 text-emerald-950 min-h-40">
                    <h2 class="font-bold text-lg">Winners</h2>
                    <div id="winners" class="grid gap-2 mt-3" aria-live="polite"></div>
                </div>
            </div>
            <p class="text-center text-xs text-emerald-300">The drum shows all checked-in employees who have not won this round, including those ineligible for this prize. The server selects winners only from the eligible category.</p>
            <button id="refresh" type="button" class="fullscreen-hide hidden underline text-amber-300">Refresh inventory</button>
        </section>
    <section class="fullscreen-hide rounded-2xl border border-emerald-800 bg-[#062415] p-5">
        <h2 class="font-bold text-amber-200">Recent winners</h2>
        @forelse($recent as $winner)
            <p class="text-sm mt-2">{{ $winner->name }} • {{ $winner->designation }}</p>
        @empty
            <p class="text-sm text-emerald-300 mt-2">No official winners yet.</p>
        @endforelse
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
        const presidentOptions = document.getElementById('president-options');
        const includeGeneralWinners = document.getElementById('include-general-winners');
        const winners = document.getElementById('winners');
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
            prize.disabled = disabled; count.disabled = disabled; includeGeneralWinners.disabled = disabled;
            stopMode.disabled = disabled; autoStopSeconds.disabled = disabled;
        };
        const updateCount = () => {
            const remaining = Number(prize.selectedOptions[0]?.dataset.remaining || 0);
            presidentOptions.classList.toggle('hidden', prize.selectedOptions[0]?.dataset.tier !== 'President');
            count.max = remaining;
            if (remaining && Number(count.value) > remaining) count.value = remaining;
            start.disabled = !remaining;
        };
        prize.addEventListener('change', updateCount);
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
                winners.replaceChildren();
                data.winners.forEach(person => {
                    const card = document.createElement('div');
                    card.className = 'border-b border-amber-300 py-2 font-semibold';
                    card.textContent = [person.name, person.designation].filter(Boolean).join(' • ');
                    winners.appendChild(card);
                });
                shufflingName.textContent = data.winners[0]?.name || '';
                shufflingDesignation.textContent = data.winners[0]?.designation || '';
                previousName.textContent = ''; nextName.textContent = '';
                status.textContent = 'Congratulations to the winners!';
                requestId = data.next_request_id;
                prize.replaceChildren();
                data.prizes.forEach(item => {
                    const option = document.createElement('option');
                    const remaining = item.draw_remaining;
                    option.value = item.id;
                    option.dataset.tier = item.tier;
                    option.dataset.remaining = remaining;
                    option.textContent = `${item.tier}: ${item.code} - ${item.name} (${remaining} remaining)`;
                    prize.appendChild(option);
                });
                setControlsDisabled(false);
                stop.textContent = 'Stop and draw';
                updateCount();
                if (!prize.value) status.textContent = 'Congratulations to the winners! All prizes have been drawn.';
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
            if (!prize.value || !Number.isInteger(n) || n < 1 || n > Number(prize.selectedOptions[0].dataset.remaining)) {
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
                    body: JSON.stringify({prize_id: Number(prize.value), count: n, include_general_winners: includeGeneralWinners.checked, generation})
                }));
                if (data.candidates.length < n) throw new Error('Not enough eligible participants. Check the winner count and President winner-return option.');
                if (!Array.isArray(data.display_candidates) || data.display_candidates.length === 0) throw new Error('Unable to load the names for the shuffle.');
                if (!Number.isInteger(data.shuffle_id) || data.shuffle_id < 1) throw new Error('Unable to secure the shuffle. Please try again.');
                generation = data.generation;
                shuffleId = data.shuffle_id;
                winners.replaceChildren();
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
                localStorage.setItem(pendingKey, JSON.stringify({request_id: requestId, prize_id: Number(prize.value), count: Number(count.value), include_general_winners: includeGeneralWinners.checked, generation, shuffle_id: shuffleId}));
            }
            submitPending();
        });
        document.getElementById('refresh').addEventListener('click', () => window.location.reload());
    }
</script>
</body>
</html>
