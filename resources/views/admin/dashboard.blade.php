<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IDSC Christmas and Year-End Party - Raffle Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,700;1,400&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #031b0f;
            background-image: radial-gradient(circle at 10% 10%, rgba(20, 83, 45, 0.4) 0%, transparent 60%),
                              radial-gradient(circle at 90% 90%, rgba(6, 95, 70, 0.3) 0%, transparent 60%);
            overflow-x: hidden;
        }
        .font-serif { font-family: 'Playfair Display', serif; }

        .petal {
            position: absolute;
            pointer-events: none;
            z-index: 5;
            opacity: 0.75;
            animation: fall linear infinite;
        }

        @keyframes fall {
            0% { transform: translateY(-50px) rotate(0deg); opacity: 0; }
            10% { opacity: 0.8; }
            90% { opacity: 0.7; }
            100% { transform: translateY(105vh) rotate(360deg); opacity: 0; }
        }
    </style>
</head>
<body class="text-emerald-100 min-h-screen pb-16 relative">

    <div id="petal-container" class="absolute inset-0 overflow-hidden pointer-events-none"></div>

    <!-- Navigation Header -->
    <header class="border-b border-emerald-800/50 bg-[#042113]/95 backdrop-blur sticky top-0 z-40 px-6 py-4 flex items-center justify-between flex-wrap gap-4">
        <div class="flex items-center gap-3">
            <span class="text-3xl">🎄</span>
            <div>
                <h1 class="font-serif text-lg font-bold tracking-wide text-amber-200 leading-tight">IDSC CHRISTMAS AND YEAR-END PARTY</h1>
                <p class="text-[10px] text-emerald-400 font-bold uppercase tracking-wider">Hawaiian Aloha • December 14, 2026 • Admin Control Center</p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" class="text-xs border border-emerald-700 text-emerald-200 px-3 py-2 rounded-xl">Log out</button>
            </form>
            <button onclick="toggleQRModal()" class="flex items-center gap-2 bg-amber-500 hover:bg-amber-400 text-emerald-950 text-xs font-bold px-4 py-2 rounded-xl transition duration-200 shadow-md">
                <span>📱 Show Registration QR Code</span>
            </button>
            <span class="text-xs bg-emerald-950 border border-emerald-800/60 text-emerald-300 px-3 py-2 rounded-xl">
                🔒 Admin Area
            </span>
        </div>
    </header>

    <!-- QR CODE FULL-SCREEN MODAL -->
    <div id="qrModal" class="fixed inset-0 bg-black/90 backdrop-blur-lg z-50 hidden p-4 md:p-8 overflow-y-auto transition-all duration-300">
        <audio id="qrMusic" src="{{ asset('audio/music.mp3') }}" loop preload="auto"></audio>
        <div id="modal-petal-container" class="absolute inset-0 overflow-hidden pointer-events-none z-10"></div>

        <div class="max-w-6xl w-full mx-auto relative z-20 flex flex-col justify-between min-h-screen py-4">
            <div class="flex items-center justify-between border-b border-emerald-800/40 pb-4">
                <div class="flex items-center gap-3">
                    <span class="text-3xl">🎄</span>
                    <div>
                        <h2 class="font-serif text-lg md:text-xl font-bold text-amber-200">IDSC CHRISTMAS AND YEAR-END PARTY</h2>
                        <p class="text-xs text-emerald-400 font-semibold">Hawaiian Aloha • December 14, 2026 • Live Registration</p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <button onclick="toggleQRMusic()" id="qrMusicBtn" class="bg-emerald-900/60 hover:bg-emerald-800 border border-emerald-700/50 text-emerald-300 text-xs px-3 py-2 rounded-xl flex items-center gap-1.5 transition">
                        <span id="qrMusicIcon">🔊</span> <span id="qrMusicText">Playing Music</span>
                    </button>
                    <button onclick="toggleQRModal()" class="text-emerald-400 hover:text-emerald-200 text-3xl font-bold p-1">&times;</button>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 my-6 items-center">
                <!-- Left Panel: Live Registrations -->
                <div class="lg:col-span-4 bg-[#052816]/90 border border-emerald-800/60 p-5 rounded-2xl shadow-xl flex flex-col justify-between h-full min-h-[420px]">
                    <div>
                        <h3 class="text-amber-200 font-serif font-bold text-base flex items-center gap-1.5 border-b border-emerald-800/40 pb-2">
                            ✨ RECENT REGISTRATIONS
                        </h3>
                        <p class="text-[10px] text-emerald-400 mt-1 mb-3">Attendees recently joined</p>
                        <p role="status" data-dashboard-refresh-status hidden></p>
                        @fragment('recent-registrations')
                        <div id="live-recent-registrations" class="space-y-2.5 max-h-80 overflow-y-auto pr-1">
                            @forelse($recentRegistered as $p)
                                <div class="bg-emerald-950/60 border border-emerald-800/40 px-3.5 py-2.5 rounded-xl flex items-center justify-between text-xs transition hover:bg-emerald-900/40">
                                    <div>
                                        <div class="font-bold text-emerald-100">{{ $p->name }}</div>
                                        <div class="text-[10px] text-emerald-400/80">{{ $p->designation }}</div>
                                    </div>
                                    <span class="text-emerald-400 font-semibold flex items-center gap-1 text-[10px] bg-emerald-900/50 px-2 py-1 rounded-md border border-emerald-800/40">
                                        ✓ Joined
                                    </span>
                                </div>
                            @empty
                                <div class="text-center py-12 text-emerald-500 text-sm italic">Waiting for participants to join...</div>
                            @endforelse
                        </div>
                        @endfragment
                    </div>
                    <div class="mt-4 pt-3 border-t border-emerald-800/40">
                        <div class="bg-emerald-950/80 p-3 rounded-xl border border-emerald-800/60 text-center">
                            <span class="text-xs text-emerald-400 font-semibold block uppercase tracking-wider">Total Raffle Entries</span>
                            @fragment('modal-entries')
                            <div id="live-modal-entries" class="text-3xl font-serif font-bold text-amber-200 mt-1">
                                {{ $registeredCount }} <span class="text-sm font-sans text-emerald-400">Attendees Joined</span>
                            </div>
                            @endfragment
                        </div>
                    </div>
                </div>

                <!-- Center Panel: QR Code Card -->
                <div class="lg:col-span-5 bg-[#052c18]/95 border-2 border-amber-500/50 p-6 md:p-8 rounded-3xl text-center shadow-2xl relative overflow-hidden flex flex-col items-center justify-center min-h-[460px]">
                    <div class="absolute top-0 left-0 text-3xl opacity-20">🌺</div>
                    <div class="absolute bottom-0 right-0 text-3xl opacity-20">🎄</div>

                    <div class="text-amber-400 text-xs font-bold uppercase tracking-widest mb-1">REGISTRATION QR CODE</div>
                    <h2 class="text-xl md:text-2xl font-serif font-bold text-emerald-100">IDSC Christmas and Year-End Party</h2>
                    <p class="text-sm text-amber-200">Hawaiian Aloha • December 14, 2026</p>
                    <p class="text-xs text-emerald-300/80 mb-5">Scan with your phone camera to join the draw pool</p>

                    <div class="bg-white p-5 rounded-3xl shadow-inner mb-5">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=240x240&data={{ urlencode(url('/')) }}" alt="Registration QR Code" class="mx-auto rounded-xl">
                    </div>

                    <div class="text-xs text-emerald-400 font-mono bg-emerald-950/80 py-2.5 px-4 rounded-xl border border-emerald-800/40 mb-5 w-full truncate text-center">
                        {{ url('/') }}
                    </div>

                    <div class="flex gap-3 w-full justify-center">
                        <button onclick="toggleFullScreenQR()" class="bg-emerald-800 hover:bg-emerald-700 text-white text-xs font-semibold px-5 py-2.5 rounded-xl transition flex items-center gap-1.5">
                            📺 Full Screen Mode
                        </button>
                        <a href="{{ url('/') }}" target="_blank" class="bg-amber-500 hover:bg-amber-400 text-emerald-950 text-xs font-bold px-5 py-2.5 rounded-xl transition flex items-center gap-1.5 shadow">
                            🔗 Open Link ↗
                        </a>
                    </div>
                </div>

                <!-- Right Panel: How to Join -->
                <div class="lg:col-span-3 bg-[#052816]/90 border border-emerald-800/60 p-5 rounded-2xl shadow-xl flex flex-col justify-between h-full min-h-[420px]">
                    <div>
                        <h3 class="text-amber-200 font-serif font-bold text-base flex items-center gap-1.5 border-b border-emerald-800/40 pb-2">
                            🌺 HOW TO JOIN
                        </h3>
                        <p class="text-[10px] text-emerald-400 mt-1 mb-4">Quick registration steps</p>
                        <ol class="space-y-4 text-xs text-emerald-200">
                            <li class="flex gap-3 items-start">
                                <span class="bg-amber-500 text-emerald-950 font-bold w-5 h-5 rounded-full flex items-center justify-center text-[10px] flex-shrink-0 mt-0.5">1</span>
                                <div>
                                    <span class="font-bold text-emerald-100 block">Scan QR Code</span>
                                    <span class="text-emerald-400 text-[11px]">Open camera and scan the code</span>
                                </div>
                            </li>
                            <li class="flex gap-3 items-start">
                                <span class="bg-amber-500 text-emerald-950 font-bold w-5 h-5 rounded-full flex items-center justify-center text-[10px] flex-shrink-0 mt-0.5">2</span>
                                <div>
                                    <span class="font-bold text-emerald-100 block">Search Name</span>
                                    <span class="text-emerald-400 text-[11px]">Search first/last name</span>
                                </div>
                            </li>
                            <li class="flex gap-3 items-start">
                                <span class="bg-amber-500 text-emerald-950 font-bold w-5 h-5 rounded-full flex items-center justify-center text-[10px] flex-shrink-0 mt-0.5">3</span>
                                <div>
                                    <span class="font-bold text-emerald-100 block">Join Raffle</span>
                                    <span class="text-emerald-400 text-[11px]">Tap Join to register</span>
                                </div>
                            </li>
                        </ol>
                    </div>
                    <div class="mt-6 pt-3 border-t border-emerald-800/40">
                        <div class="bg-emerald-950/60 border border-emerald-800/40 p-3 rounded-xl text-center text-xs">
                            <span class="text-emerald-400 font-medium block">Total Registered Pool</span>
                            @fragment('modal-pool')
                            <div id="live-modal-pool" class="text-base font-bold text-emerald-200 mt-1">
                                {{ $registeredCount }} / {{ $totalParticipants }} Checked-In
                            </div>
                            @endfragment
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Dashboard Content -->
    <main class="max-w-7xl mx-auto px-6 mt-8 space-y-6 relative z-10">

        <p role="status" data-dashboard-refresh-status hidden></p>
        @if(config('raffle.mode') === 'test')
            <div class="bg-red-800 text-white font-bold p-4 text-center" role="status">TEST MODE — results are not official</div>
        @endif
        <!-- Flash Messages -->
        @if(session('success'))
            <div class="bg-emerald-900/60 border border-emerald-600/40 text-emerald-200 px-4 py-3 rounded-xl text-sm">
                {{ session('success') }}
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="bg-red-950 border border-red-700 text-red-200 px-4 py-3 rounded-xl text-sm">
                {{ $errors->first() }}
            </div>
        @endif

        <!-- Stats Grid -->
        @fragment('dashboard-stats')
        <div id="live-dashboard-stats" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-[#062415] border border-emerald-800/40 p-5 rounded-2xl flex items-center justify-between shadow-lg">
                <div>
                    <p class="text-xs text-emerald-400/80 uppercase tracking-wider font-semibold">Total Pool (Uploaded)</p>
                    <h3 class="text-3xl font-bold font-serif mt-1">{{ $totalParticipants }}</h3>
                </div>
                <span class="text-2xl bg-emerald-900/30 p-2.5 rounded-xl text-emerald-400">👥</span>
            </div>
            <div class="bg-[#062415] border border-emerald-800/40 p-5 rounded-2xl flex items-center justify-between shadow-lg">
                <div>
                    <p class="text-xs text-emerald-400/80 uppercase tracking-wider font-semibold">Registered Attendees</p>
                    <h3 class="text-3xl font-bold font-serif mt-1 text-emerald-300">{{ $registeredCount }}</h3>
                </div>
                <span class="text-2xl bg-emerald-900/30 p-2.5 rounded-xl text-emerald-300">🎟️</span>
            </div>
            <div class="bg-[#062415] border border-emerald-800/40 p-5 rounded-2xl flex items-center justify-between shadow-lg">
                <div>
                    <p class="text-xs text-emerald-400/80 uppercase tracking-wider font-semibold">Eligible to Draw</p>
                    <h3 class="text-3xl font-bold font-serif mt-1">{{ $eligibleCount }}</h3>
                </div>
                <span class="text-2xl bg-emerald-900/30 p-2.5 rounded-xl text-emerald-400">🎯</span>
            </div>
            <div class="bg-[#062415] border border-emerald-800/40 p-5 rounded-2xl flex items-center justify-between shadow-lg">
                <div>
                    <p class="text-xs text-emerald-400/80 uppercase tracking-wider font-semibold">Winners Drawn</p>
                    <h3 class="text-3xl font-bold font-serif mt-1 text-amber-300">{{ $totalWinners }}</h3>
                </div>
                <span class="text-2xl bg-amber-950/30 p-2.5 rounded-xl text-amber-400">🏆</span>
            </div>
        </div>
        @endfragment

        <!-- Raffle Hub -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Left Configs -->
            <div class="space-y-6">
                <!-- Draw Settings -->
                <div class="bg-[#062415] border border-emerald-800/40 p-6 rounded-2xl space-y-4 shadow-lg">
                    <h2 class="text-lg font-semibold font-serif text-amber-200 border-b border-emerald-800/30 pb-3 flex items-center gap-2">
                        🌺 Prize Configuration
                    </h2>
                    <p class="text-sm text-emerald-300">Configure confirmed inventory and planned winner counts before starting the draw.</p>
                    <a href="{{ route('admin.raffle.settings') }}" class="block text-center bg-amber-500 text-emerald-950 font-bold py-3 rounded-xl">Configure prizes and counts</a>
                    <a href="{{ route('admin.special-draws.index') }}" class="block text-center bg-emerald-700 hover:bg-emerald-600 text-white font-bold py-3 rounded-xl">Special draw and ranking</a>
                </div>

                <!-- Employee Import -->
                <div class="bg-[#062415] border border-emerald-800/40 p-6 rounded-2xl shadow-lg space-y-5">
                    <div>
                        <h2 class="text-base font-semibold font-serif text-emerald-200 border-b border-emerald-800/30 pb-2 mb-3">
                            📥 Import Employee Master
                        </h2>
                        <form action="{{ route('admin.upload-csv') }}" method="POST" enctype="multipart/form-data" class="space-y-3">
                            @csrf
                            <div>
                                <label class="block text-[10px] text-emerald-400 font-semibold uppercase mb-1">CSV or Excel (.xlsx)</label>
                                <input type="file" name="csv_file" accept=".csv,.txt,.xlsx" required class="block w-full text-xs text-emerald-300 file:mr-4 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-800 file:text-emerald-100 hover:file:bg-emerald-700">
                            </div>
                            <p class="text-xs text-emerald-400">Use the Employee Master columns from the reference workbook. Existing check-ins and winners are preserved on re-import.</p>
                            <a href="{{ route('admin.employee-template') }}" class="block text-xs text-amber-300 underline">Download CSV template</a>
                            <button type="submit" class="w-full bg-emerald-800 hover:bg-emerald-700 text-xs py-2 rounded-lg transition font-semibold">
                                Import Employees
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div id="raffle-controller" class="bg-[#052012] border border-emerald-700/40 p-8 rounded-3xl space-y-4 shadow-2xl">
                <h2 class="text-2xl font-serif font-bold text-amber-200">Separate Raffle Screen</h2>
                <p class="text-sm text-emerald-300">Choose the prize here in the controller area. The participant-facing draw screen will not show the prize selector.</p>
                <form action="{{ route('admin.raffle.screen') }}" method="GET" target="_blank" rel="noopener" class="space-y-3">
                    <label for="controller-prize" class="block text-sm">Prize category and item
                        <select id="controller-prize" name="prize_id" required class="block w-full mt-1 p-3 rounded-lg bg-emerald-950 border border-emerald-700">
                            <option value="">Choose a confirmed prize</option>
                            @foreach($prizes as $prize)
                                <option value="{{ $prize->id }}">{{ $prize->tier }}: {{ $prize->code }} - {{ $prize->name }} ({{ $prize->draw_remaining }} remaining)</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" @disabled($prizes->isEmpty()) class="inline-block bg-emerald-700 hover:bg-emerald-600 text-white font-bold px-5 py-3 rounded-xl disabled:opacity-50">Open raffle screen in a new tab</button>
                </form>
                @if($prizes->isEmpty())
                    <p role="status" class="text-xs text-amber-300">No confirmed prizes with remaining draws are available.</p>
                @endif
                <p class="text-xs text-emerald-300">Use Full screen on the draw page. The moving names are a display; the server selects the eligible winners when Stop and draw is pressed.</p>
            </div>
        </div>

        <section id="employee-list" class="bg-[#062415] border border-emerald-800/40 p-6 rounded-2xl space-y-4 shadow-lg">
            <div class="flex flex-wrap justify-between items-start gap-3">
                <div>
                    <h2 class="text-xl font-serif font-bold text-amber-200">Employee and attendee list</h2>
                    <p class="text-sm text-emerald-300">Browse imported employees or filter to everyone who has joined.</p>
                </div>
                @fragment('employee-links')
                <div id="live-employee-links" class="flex flex-wrap gap-3 text-sm">
                    <a class="underline text-amber-300" href="{{ route('admin.dashboard') }}#employee-list">All employees ({{ $totalParticipants }})</a>
                    <a class="underline text-amber-300" href="{{ route('admin.dashboard', ['attendance' => 'registered']) }}#employee-list">Registered attendees ({{ $registeredCount }})</a>
                </div>
                @endfragment
            </div>
            @fragment('employee-lock')
            <div id="live-employee-lock">
            @if($raffleState->locked_at)
                <p class="text-sm text-amber-300">Roster edits are locked; late check-ins remain open and join the next shuffle.</p>
            @else
                <p class="text-sm text-emerald-300">Edit roster details before the first shuffle. Check-in and winner records are preserved.</p>
            @endif
            </div>
            @endfragment
            <form method="GET" action="{{ route('admin.dashboard') }}#employee-list" class="flex flex-wrap gap-3 items-end">
                <label class="text-sm">Search name, ID or designation
                    <input type="search" name="search" value="{{ $search }}" maxlength="100" class="block mt-1 rounded bg-emerald-950 border border-emerald-700 p-2 text-emerald-100">
                </label>
                <label class="text-sm">Attendance
                    <select name="attendance" class="block mt-1 rounded bg-emerald-950 border border-emerald-700 p-2 text-emerald-100">
                        <option value="all" @selected($attendance === 'all')>All employees</option>
                        <option value="registered" @selected($attendance === 'registered')>Registered only</option>
                    </select>
                </label>
                <button class="rounded bg-emerald-700 px-4 py-2 font-semibold">Filter</button>
            </form>
            @fragment('employee-results')
            <div id="live-employee-results">
            <p class="text-xs text-emerald-300">{{ $employees->total() }} matching employees. General winner status does not prevent an eligible Category 2 employee from entering the President draw.</p>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-emerald-300 border-b border-emerald-800">
                        <tr><th class="p-2">ID</th><th class="p-2">Employee / designation</th><th class="p-2">Category / service</th><th class="p-2">Attendance</th><th class="p-2">General draw</th><th class="p-2">Action</th></tr>
                    </thead>
                    <tbody>
                    @forelse($employees as $employee)
                        <tr class="border-b border-emerald-900">
                            <td class="p-2">{{ $employee->source_employee_id }}</td>
                            <td class="p-2"><div>{{ $employee->name }}</div><div class="text-xs text-emerald-300">{{ $employee->designation }}</div></td>
                            <td class="p-2">Category {{ $employee->employee_type }}<div class="text-xs text-emerald-300">3+ years core: {{ $employee->is_senior_core ? 'Yes' : 'No' }}{{ $employee->reported_service ? ' · '.$employee->reported_service : '' }}</div></td>
                            <td class="p-2">{{ $employee->is_registered ? 'Registered' : 'Not registered' }}</td>
                            <td class="p-2">{{ $employee->has_won ? 'Won' : 'Not yet won' }}</td>
                            <td class="p-2"><a class="underline text-amber-300" href="{{ route('admin.employees.edit', $employee->id) }}">{{ $raffleState->locked_at ? 'View' : 'Edit' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-4 text-emerald-300">No employees match this filter.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            {{ $employees->links() }}
            </div>
            @endfragment
        </section>
    </main>

    <script>
        const liveDashboardIds = [
            'live-recent-registrations', 'live-modal-entries', 'live-modal-pool',
            'live-dashboard-stats', 'live-employee-links', 'live-employee-lock', 'live-employee-results',
        ];

        async function refreshDashboard() {
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 10000);
            try {
                const response = await fetch(window.location.pathname + window.location.search, {
                    headers: {'X-Dashboard-Refresh': '1'},
                    cache: 'no-store',
                    signal: controller.signal,
                });
                if (!response.ok || response.redirected) throw new Error('Dashboard refresh failed.');
                const updated = new DOMParser().parseFromString(await response.text(), 'text/html');
                const fragments = liveDashboardIds.map(id => [document.getElementById(id), updated.getElementById(id)]);
                if (fragments.some(([current, next]) => !current || !next)) throw new Error('Dashboard refresh returned an invalid response.');

                fragments.forEach(([current, next]) => {
                    if (current.contains(document.activeElement) || current.innerHTML === next.innerHTML) return;
                    const scrollTop = current.scrollTop;
                    current.innerHTML = next.innerHTML;
                    current.scrollTop = scrollTop;
                });
                document.querySelectorAll('[data-dashboard-refresh-status]').forEach(status => {
                    status.hidden = true;
                    status.textContent = '';
                });
            } catch (error) {
                console.error('Unable to refresh dashboard:', error);
                document.querySelectorAll('[data-dashboard-refresh-status]').forEach(status => {
                    status.textContent = 'Live updates unavailable. Retrying; reload the page if this continues.';
                    status.hidden = false;
                });
            } finally {
                clearTimeout(timeout);
                setTimeout(refreshDashboard, 5000);
            }
        }

        setTimeout(refreshDashboard, 5000);

        function toggleQRModal() {
            const modal = document.getElementById('qrModal');
            modal.classList.toggle('hidden');
            if (!modal.classList.contains('hidden')) {
                startQRMusic();
            }
        }

        const qrAudio = document.getElementById('qrMusic');
        const qrMusicIcon = document.getElementById('qrMusicIcon');
        const qrMusicText = document.getElementById('qrMusicText');

        function startQRMusic() {
            qrAudio.play().then(() => {
                qrMusicIcon.innerText = "🔊";
                qrMusicText.innerText = "Playing Music";
            }).catch(() => {
                qrMusicIcon.innerText = "🔇";
                qrMusicText.innerText = "Click to Play Music";
            });
        }

        function toggleQRMusic() {
            if (qrAudio.paused) {
                qrAudio.play();
                qrMusicIcon.innerText = "🔊";
                qrMusicText.innerText = "Playing Music";
            } else {
                qrAudio.pause();
                qrMusicIcon.innerText = "🔇";
                qrMusicText.innerText = "Music Paused";
            }
        }

        function toggleFullScreenQR() {
            const modal = document.getElementById('qrModal');
            if (!document.fullscreenElement) {
                modal.requestFullscreen().catch(err => {
                    console.log(`Fullscreen error: ${err.message}`);
                });
            } else {
                document.exitFullscreen();
            }
        }

        // Falling Petals Effect
        const petalContainer = document.getElementById('petal-container');
        const modalPetalContainer = document.getElementById('modal-petal-container');
        const petalTypes = ['🌺', '🍃', '✨', '🌸', '🍁'];

        function createPetal(targetContainer) {
            if (!targetContainer) return;
            const petal = document.createElement('div');
            petal.className = 'petal';
            petal.innerHTML = petalTypes[Math.floor(Math.random() * petalTypes.length)];
            
            const size = Math.random() * 12 + 8;
            petal.style.fontSize = `${size}px`;
            petal.style.left = `${Math.random() * 100}vw`;
            const duration = Math.random() * 5 + 6;
            petal.style.animationDuration = `${duration}s`;
            targetContainer.appendChild(petal);

            setTimeout(() => petal.remove(), duration * 1000);
        }

        setInterval(() => {
            createPetal(petalContainer);
            createPetal(modalPetalContainer);
        }, 500);

    </script>
</body>
</html>