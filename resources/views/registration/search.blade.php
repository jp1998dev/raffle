<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IDSC Christmas and Year-End Party - Raffle Registration</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,700;1,400&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #031f11;
            background-image: radial-gradient(circle at 50% 30%, #06351d 0%, #02160b 100%);
            overflow-x: hidden;
        }
        .font-serif { font-family: 'Playfair Display', serif; }

        .petal {
            position: absolute;
            pointer-events: none;
            z-index: 10;
            opacity: 0.85;
            animation: fall linear infinite;
        }

        @keyframes fall {
            0% { transform: translateY(-50px) rotate(0deg) translateX(0); opacity: 0; }
            10% { opacity: 0.9; }
            90% { opacity: 0.8; }
            100% { transform: translateY(105vh) rotate(360deg) translateX(50px); opacity: 0; }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col justify-between p-4 md:p-6 relative">

    <div id="petal-container" class="absolute inset-0 overflow-hidden pointer-events-none"></div>

    <!-- Hidden Background Audio (Automatic Playback Setup) -->
    <audio id="bgMusic" src="{{ asset('audio/music.mp3') }}" loop preload="auto" autoplay></audio>

    <div class="w-full max-w-6xl mx-auto flex items-center justify-between py-2 px-4 bg-emerald-950/40 border border-emerald-800/40 rounded-2xl backdrop-blur-md mb-6 z-20">
        <div class="flex items-center gap-3">
            <span class="text-2xl">🎄</span>
            <div class="leading-tight">
                <span class="text-xs uppercase tracking-wider text-amber-400 font-bold">IDSC Christmas and Year-End Party</span>
                <p class="text-[10px] text-emerald-400">Hawaiian Aloha • December 14, 2026</p>
            </div>
        </div>
        <!-- Live Visual Auto-Playing Equalizer Widget -->
        <div id="audioStatus" class="flex items-center gap-2 text-[10px] text-emerald-400 bg-emerald-950/80 px-3 py-1.5 rounded-full border border-emerald-800/60 font-semibold">
            <span class="animate-bounce">🎵</span> 
            <span>Now Playing: Christmas BGM</span>
            <div class="flex items-end gap-0.5 h-2.5">
                <div class="w-0.5 bg-amber-400 h-1.5 animate-pulse"></div>
                <div class="w-0.5 bg-amber-400 h-2.5 animate-pulse"></div>
                <div class="w-0.5 bg-amber-400 h-1 animate-pulse"></div>
            </div>
        </div>
    </div>

    <!-- Main Registration Card -->
    <div class="max-w-xl w-full mx-auto bg-[#052816]/95 border border-emerald-700/50 rounded-3xl p-6 md:p-10 shadow-2xl backdrop-blur-md relative z-20 my-auto">
        <div class="flex justify-center mb-5">
            <div class="relative p-4 bg-emerald-900/40 border border-emerald-600/40 rounded-full text-amber-300">
                <span class="text-3xl">🌺</span>
                <span class="absolute -top-1 -right-1 text-base">🎄</span>
            </div>
        </div>

        <div class="text-center space-y-1">
            <h2 class="text-xs font-bold uppercase tracking-widest text-amber-400">IDSC</h2>
            <h1 class="text-2xl md:text-3xl font-serif font-bold text-emerald-100">Christmas and Year-End Party</h1>
            <p class="text-emerald-400 text-sm font-medium italic mt-1">Hawaiian Aloha • December 14, 2026</p>
            <p class="text-emerald-500 text-xs mt-3 bg-emerald-950/60 inline-block px-4 py-1.5 rounded-full border border-emerald-800/50">Search your name below to register for the Raffle Draw</p>
        </div>

        <!-- Success Toast Card (Initial Hidden) -->
        <div id="successCard" class="hidden mt-6 bg-emerald-950/90 border-2 border-amber-500/60 p-5 rounded-2xl text-center space-y-2 animate-pulse shadow-xl">
            <div class="inline-flex items-center justify-center bg-amber-500 text-emerald-950 font-bold rounded-full w-10 h-10 text-xl">✓</div>
            <h3 class="text-amber-300 font-serif font-bold text-lg">Thank you for joining!</h3>
            <p class="text-emerald-200 text-sm font-semibold italic">Good Luck in the Raffle Draw! 🎄✨</p>
            <p id="successAttendeeName" class="text-xs text-emerald-400"></p>
            <p id="successMessage" class="text-xs text-emerald-400"></p>
        </div>

        <div class="mt-8 space-y-4">
            <div>
                <label class="block text-emerald-300/90 text-xs font-semibold mb-2 uppercase tracking-wide">Enter Your Name</label>
                <input type="text" id="searchInput" placeholder="Type your first or last name..." 
                       class="w-full bg-[#03190e] border border-emerald-700/70 text-emerald-100 placeholder-emerald-600 rounded-xl px-5 py-3.5 focus:outline-none focus:ring-2 focus:ring-emerald-500 transition duration-150">
            </div>

            <!-- Dynamic Search Results -->
            <div id="resultsContainer" class="hidden space-y-2 bg-[#02140b] border border-emerald-800/70 p-3 rounded-2xl max-h-64 overflow-y-auto"></div>
        </div>

        <div class="mt-8 pt-4 border-t border-emerald-900/40 text-center text-[10px] text-emerald-600/80 uppercase tracking-widest">
            🌺 IDSC Christmas and Year-End Party • Hawaiian Aloha
        </div>
    </div>

    <footer class="w-full text-center text-xs text-emerald-600/60 py-4 mt-6">
        IDSC Christmas and Year-End Party • December 14, 2026
    </footer>

    <script>
        // Automatic Audio Playback
        const audio = document.getElementById('bgMusic');

        function startMusic() {
            audio.play().catch(() => {
                // Background fallback attempt
                document.addEventListener('mouseover', () => audio.play(), { once: true });
                document.addEventListener('touchstart', () => audio.play(), { once: true });
            });
        }

        window.addEventListener('load', startMusic);
        document.addEventListener('click', () => {
            if (audio.paused) startMusic();
        }, { once: true });

        // Falling Petals Effect
        const petalContainer = document.getElementById('petal-container');
        const petalTypes = ['🌺', '🍃', '🍁', '✨', '🌸', '🌿'];

        function createPetal() {
            const petal = document.createElement('div');
            petal.classList.add('petal');
            petal.innerHTML = petalTypes[Math.floor(Math.random() * petalTypes.length)];
            
            const size = Math.random() * 14 + 10;
            petal.style.fontSize = `${size}px`;
            petal.style.left = `${Math.random() * 100}vw`;
            const duration = Math.random() * 6 + 5;
            petal.style.animationDuration = `${duration}s`;
            petal.style.transform = `rotate(${Math.random() * 360}deg)`;
            
            petalContainer.appendChild(petal);
            setTimeout(() => petal.remove(), duration * 1000);
        }
        setInterval(createPetal, 400);

        // Search & Register
        const searchInput = document.getElementById('searchInput');
        const resultsContainer = document.getElementById('resultsContainer');
        const successCard = document.getElementById('successCard');
        const successAttendeeName = document.getElementById('successAttendeeName');

        searchInput.addEventListener('input', async (e) => {
            const query = e.target.value.trim();
            if (query.length < 2) {
                resultsContainer.classList.add('hidden');
                return;
            }

            try {
                const res = await fetch(`/search-participant?q=${encodeURIComponent(query)}`);
                const participants = await res.json();

                resultsContainer.innerHTML = '';
                resultsContainer.classList.remove('hidden');

                if (participants.length === 0) {
                    resultsContainer.innerHTML = `<div class="p-4 text-center text-emerald-600 text-sm">No matching name found. Please check with the committee.</div>`;
                    return;
                }

                participants.forEach(p => {
                    const div = document.createElement('div');
                    div.className = "flex items-center justify-between p-3.5 bg-[#052415] border border-emerald-800/40 rounded-xl hover:bg-emerald-900/30 transition";

                    const badgeStyle = p.is_registered 
                        ? 'bg-emerald-950 text-emerald-300 border-emerald-700/60' 
                        : 'bg-amber-500 hover:bg-amber-400 text-emerald-950 font-bold';

                    const details = document.createElement('div');
                    const name = document.createElement('div');
                    name.className = 'text-emerald-100 font-semibold text-sm';
                    name.textContent = p.name;
                    const designation = document.createElement('div');
                    designation.className = 'text-[11px] text-emerald-400/80';
                    designation.textContent = p.designation || '';
                    details.append(name, designation);
                    const action = document.createElement(p.is_registered ? 'span' : 'button');
                    action.className = p.is_registered
                        ? `px-3 py-1.5 rounded-lg border text-xs font-semibold ${badgeStyle}`
                        : `px-4 py-2 rounded-lg text-xs transition shadow-md ${badgeStyle}`;
                    action.textContent = p.is_registered ? '✓ Joined' : 'Join Raffle';
                    if (!p.is_registered) action.addEventListener('click', () => register(p.id));
                    div.append(details, action);
                    resultsContainer.appendChild(div);
                });
            } catch (err) {
                console.error(err);
            }
        });

        async function register(id) {
            try {
                const res = await fetch('/register-participant', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ id })
                });
                const data = await res.json();

                if (data.success) {
                    successAttendeeName.innerText = data.name + " - Successfully Registered";
                    document.getElementById('successMessage').textContent = data.message;
                    successCard.classList.remove('hidden');
                    searchInput.value = '';
                    resultsContainer.classList.add('hidden');
                    setTimeout(() => {
                        successCard.classList.add('hidden');
                    }, 7000);
                } else {
                    alert(data.message || 'Registration failed. Please try again.');
                }
            } catch (error) {
                console.error(error);
                alert('Unable to register. Please check your connection and try again.');
            }
        }
    </script>
</body>
</html>