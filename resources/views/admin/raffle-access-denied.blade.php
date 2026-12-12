<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Operator Access Required - IDSC Raffle</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#031b0f] text-emerald-100 p-4 md:p-8">
<main class="max-w-3xl mx-auto rounded-2xl border border-emerald-800 bg-[#062415] p-6 space-y-4">
    @if(config('raffle.mode') === 'test')
        <div class="bg-red-800 text-white font-bold p-4 text-center" role="status">TEST MODE — results are not official</div>
    @endif
    <h1 class="text-2xl font-bold text-amber-200">Operator access required</h1>
    <p>Your current admin account is not designated as a raffle operator. The committee approver and operator must be different people.</p>
    <ol class="list-decimal pl-5 space-y-2 text-sm text-emerald-200">
        <li>Create a separate admin account for the independent operator, as described in the project README.</li>
        <li>In the application folder, run <code>php artisan raffle:set-role operator@example.com operator</code>, replacing the example email with that admin's email.</li>
        <li>Sign in as the operator in another browser profile, or log out here and sign in with the operator account.</li>
    </ol>
    <div class="flex flex-wrap gap-4 items-center">
        <a href="{{ route('admin.dashboard') }}" class="underline text-amber-300">Back to dashboard</a>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold">Log out to switch accounts</button>
        </form>
    </div>
</main>
</body>
</html>
