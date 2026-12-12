<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Employee - IDSC Raffle</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#031b0f] text-emerald-100 p-4 md:p-8">
<main class="max-w-3xl mx-auto space-y-6">
    @if(config('raffle.mode') === 'test')
        <div class="bg-red-800 text-white font-bold p-4 text-center" role="status">TEST MODE — results are not official</div>
    @endif
    <header class="flex flex-wrap justify-between items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-amber-200">Edit Employee</h1>
            <p class="text-sm text-emerald-300">Employee ID: {{ $employee->source_employee_id }}</p>
        </div>
        <a href="{{ route('admin.dashboard') }}#employee-list" class="underline text-amber-300">Back to employee list</a>
    </header>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-500 bg-red-950 p-4">
            <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if($raffleState->locked_at)
        <p role="alert" class="rounded-xl border border-amber-700 bg-amber-950 p-4">The raffle is locked. Employee details cannot be changed.</p>
    @endif
    <form method="POST" action="{{ route('admin.employees.update', $employee->id) }}" class="rounded-2xl border border-emerald-800 bg-[#062415] p-5 space-y-4">
        @csrf @method('PUT')
        <p class="text-sm text-emerald-300">The employee ID, check-in and winner records are preserved. Re-importing the same ID may overwrite these details.</p>
        <fieldset @disabled($raffleState->locked_at) class="grid md:grid-cols-2 gap-4">
            <label class="text-sm">Employee name
                <input name="name" value="{{ old('name', $employee->name) }}" required maxlength="255" class="block w-full mt-1 rounded bg-emerald-950 border border-emerald-700 p-2">
            </label>
            <label class="text-sm">Designation
                <input name="designation" value="{{ old('designation', $employee->designation) }}" maxlength="255" class="block w-full mt-1 rounded bg-emerald-950 border border-emerald-700 p-2">
            </label>
            <label class="text-sm">Reported service
                <input name="reported_service" value="{{ old('reported_service', $employee->reported_service) }}" maxlength="255" class="block w-full mt-1 rounded bg-emerald-950 border border-emerald-700 p-2">
            </label>
            <label class="text-sm">Category
                <select name="employee_type" required class="block w-full mt-1 rounded bg-emerald-950 border border-emerald-700 p-2">
                    <option value="1" @selected((string) old('employee_type', $employee->employee_type) === '1')>Category 1</option>
                    <option value="2" @selected((string) old('employee_type', $employee->employee_type) === '2')>Category 2</option>
                </select>
            </label>
            <label class="text-sm">3+ years core service
                <select name="is_senior_core" required class="block w-full mt-1 rounded bg-emerald-950 border border-emerald-700 p-2">
                    <option value="0" @selected((string) old('is_senior_core', (int) $employee->is_senior_core) === '0')>No</option>
                    <option value="1" @selected((string) old('is_senior_core', (int) $employee->is_senior_core) === '1')>Yes</option>
                </select>
                <span class="text-xs text-emerald-300">Category 1 must be No.</span>
            </label>
            <label class="text-sm">President status from employee master
                <select name="president_status" required class="block w-full mt-1 rounded bg-emerald-950 border border-emerald-700 p-2">
                    @foreach(['Pending', 'Eligible', 'Ineligible'] as $status)
                        <option value="{{ $status }}" @selected(old('president_status', $employee->president_status) === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </label>
        </fieldset>
        @if(!$raffleState->locked_at)
            <button type="submit" class="rounded-xl bg-amber-500 text-emerald-950 font-bold px-5 py-2">Save changes</button>
        @endif
    </form>
</main>
</body>
</html>
