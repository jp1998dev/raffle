<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Special Draw - IDSC Hawaiian Aloha</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#031b0f] text-emerald-100 p-4 md:p-8">
<main class="max-w-6xl mx-auto space-y-6">
    @if(config('raffle.mode') === 'test')
        <div class="bg-red-800 text-white font-bold p-4 text-center" role="status">TEST MODE — results are not official</div>
    @endif
    <header class="flex flex-wrap justify-between items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-amber-200">Special Draw and Ranking</h1>
            <p class="text-emerald-300">A separate draw for manually entered names.</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="underline text-amber-300">Admin dashboard</a>
    </header>

    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-500 bg-red-950 p-4">{{ $errors->first() }}</div>
    @endif

    <div class="grid lg:grid-cols-2 gap-6">
        <section class="rounded-2xl border border-emerald-800 bg-[#062415] p-5 space-y-4">
            <h2 class="text-lg font-bold text-amber-200">Create a special draw</h2>
            <p class="text-sm text-emerald-300">Each entry is ranked randomly. This does not affect official raffle eligibility, prizes or quotas.</p>
            <form method="POST" action="{{ route('admin.special-draws.store') }}" class="space-y-4">
                @csrf
                <label for="title" class="block text-sm">Draw title
                    <input id="title" name="title" type="text" value="{{ old('title') }}" maxlength="100" required class="block w-full mt-1 p-3 rounded-lg bg-emerald-950 border border-emerald-700">
                </label>
                <label for="names" class="block text-sm">Names, one per line
                    <textarea id="names" name="names" rows="10" maxlength="26000" required class="block w-full mt-1 p-3 rounded-lg bg-emerald-950 border border-emerald-700">{{ old('names') }}</textarea>
                </label>
                <p class="text-xs text-emerald-300">Enter 1–100 names. Identical names are treated as separate entries; add a distinction if needed.</p>
                <button type="submit" class="rounded-lg bg-emerald-700 hover:bg-emerald-600 px-5 py-3 font-bold">Draw and rank names</button>
            </form>
        </section>

        <section class="rounded-2xl border border-amber-700 bg-[#062415] p-5 space-y-4" aria-labelledby="results-heading">
            <h2 id="results-heading" class="text-lg font-bold text-amber-200">{{ $draw ? $draw->title : 'Ranked results' }}</h2>
            @if($draw)
                <p class="text-sm text-emerald-300">Saved special draw #{{ $draw->id }}</p>
                <ol class="space-y-2">
                    @foreach($rankedNames as $name)
                        <li class="rounded-lg bg-amber-50 text-emerald-950 p-3 break-words"><span class="font-bold">Rank {{ $loop->iteration }}:</span> {{ $name }}</li>
                    @endforeach
                </ol>
            @else
                <p class="text-sm text-emerald-300">Enter names to draw, or select a saved result below.</p>
            @endif
        </section>
    </div>

    <section class="rounded-2xl border border-emerald-800 bg-[#062415] p-5 space-y-4">
        <h2 class="text-lg font-bold text-amber-200">Saved special draws</h2>
        @forelse($history as $pastDraw)
            <p><a class="underline text-amber-300" href="{{ route('admin.special-draws.show', $pastDraw->id) }}">{{ $pastDraw->title }} (#{{ $pastDraw->id }})</a> <span class="text-sm text-emerald-300">{{ $pastDraw->created_at }}</span></p>
        @empty
            <p class="text-sm text-emerald-300">No special draws yet.</p>
        @endforelse
        {{ $history->links() }}
    </section>
</main>
</body>
</html>
