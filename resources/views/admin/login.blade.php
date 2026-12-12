<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IDSC Christmas and Year-End Party - Admin Login</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen flex items-center justify-center bg-[#031b0f] text-emerald-100 p-4">
    <main class="w-full max-w-md rounded-2xl border border-emerald-800 bg-[#062415] p-8 shadow-xl">
        <h1 class="text-2xl font-bold text-amber-200">Admin Login</h1>
        <p class="mt-2 text-sm text-emerald-300">IDSC Christmas and Year-End Party • Hawaiian Aloha • December 14, 2026</p>
        @if ($errors->any())
            <div role="alert" class="mt-4 rounded-lg border border-red-500 bg-red-950 p-3 text-sm text-red-200">
                {{ $errors->first() }}
            </div>
        @endif
        <form method="POST" action="{{ route('admin.login.store') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="email" class="block text-sm font-semibold">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" class="mt-1 w-full rounded-lg border border-emerald-700 bg-emerald-950 p-3 text-white">
            </div>
            <div>
                <label for="password" class="block text-sm font-semibold">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password" class="mt-1 w-full rounded-lg border border-emerald-700 bg-emerald-950 p-3 text-white">
            </div>
            <button type="submit" class="w-full rounded-lg bg-amber-500 p-3 font-bold text-emerald-950 hover:bg-amber-400">Sign in</button>
        </form>
    </main>
</body>
</html>
