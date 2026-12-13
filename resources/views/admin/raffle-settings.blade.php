<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prize Configuration - IDSC Hawaiian Aloha</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#031b0f] text-emerald-100 p-4 md:p-8">
<main class="max-w-6xl mx-auto space-y-6">
    @if(config('raffle.mode') === 'test')
        <div class="bg-red-800 text-white font-bold p-4 text-center" role="status">TEST MODE — results are not official</div>
    @endif
    <header class="flex flex-wrap items-center justify-between gap-4">
        <div><h1 class="text-2xl font-bold text-amber-200">Prize Configuration</h1>
            <p class="text-sm text-emerald-300">IDSC Christmas and Year-End Party • Hawaiian Aloha • December 14, 2026</p></div>
        <div class="flex gap-4 text-sm">
            <a class="underline text-amber-300" href="{{ route('admin.dashboard') }}">Dashboard</a>
            <a class="underline text-amber-300" href="{{ route('admin.raffle.screen') }}">Open draw screen</a>
            <a class="underline text-amber-300" href="{{ route('admin.raffle.audit') }}">Download audit</a>
        </div>
    </header>
    @if(session('success')) <div class="rounded-xl bg-emerald-900 p-4" role="status">{{ session('success') }}</div> @endif
    @if($errors->any()) <div class="rounded-xl border border-red-500 bg-red-950 p-4" role="alert">{{ $errors->first() }}</div> @endif

    <section class="rounded-2xl border border-amber-700 bg-[#062415] p-5 space-y-4">
        <h2 class="text-lg font-bold text-amber-200">Raffle setup guide</h2>
        <ol class="list-decimal pl-5 space-y-2 text-sm text-emerald-100">
            <li>Import the employee master from the <a class="underline text-amber-300" href="{{ route('admin.dashboard') }}#employee-list">dashboard</a>. Review names, categories and service flags before drawing.</li>
            <li>Employees check in using the registration link or QR code. Review the registered-attendee list on the dashboard.</li>
            <li>Add each purchased prize below with a unique ID, category, quantity and unit value. Tick <strong>Confirmed</strong> only for confirmed inventory.</li>
            <li>Set and save planned winner counts in Full roster planning before or during check-in. Before drawing, counts must not exceed the eligible roster or confirmed stock.</li>
            <li>Open the draw screen and press Shuffle. The first shuffle validates the plan and locks roster details. Late check-ins can join the next shuffle. Plans and confirmed quantities can still be adjusted afterwards.</li>
        </ol>
        <div class="border-t border-emerald-800 pt-3 space-y-2 text-sm">
            <h3 class="font-bold text-amber-200">How eligibility and quotas work</h3>
            <p>Only checked-in employees participate. Category 1 receives Appreciation; Category 2 employees under 3 years receive Appreciation or Commitment; Category 2 employees with 3+ years core service receive Commitment or Loyalty.</p>
            <p>Each planned group count must fit its eligible roster, and each tier's count must fit its confirmed prizes. Only checked-in employees can win; others can join a later shuffle.</p>
            <p>Example: 1 Category 1, 2 newer Category 2 and 2 senior Category 2 attendees need 2 Appreciation, 2 Commitment and 1 Loyalty prizes. The resulting quotas are 1 + 1 newer, 1 newer + 1 senior, and 1 senior respectively.</p>
            <p>General prizes can be drawn in any order. One general win is allowed per person. The separate President draw comes last and includes checked-in Category 2 employees; the draw screen controls whether general winners return. It allows one President win each. Excluding general winners can leave no eligible President candidates. The imported President status is displayed for review but does not restrict this draw.</p>
            <p>If a draw response is interrupted, use <strong>Retry saved draw</strong> in the same browser. Do not start a new draw until the result is confirmed. The developer must not operate the official draw.</p>
        </div>
    </section>

    <section class="rounded-2xl border border-emerald-800 bg-[#062415] p-5 space-y-4">
        <h2 class="text-lg font-bold text-amber-200">Inventory</h2>
        <p class="text-sm text-emerald-300">Only confirmed items count. General prizes can be drawn in any order. President prizes are separate and drawn last.</p>
        @foreach($prizes as $prize)
            <div class="border border-emerald-800 rounded-xl p-3 space-y-2">
                <form method="POST" action="{{ $state->locked_at ? route('admin.raffle.prizes.quantity', $prize->id) : route('admin.raffle.prizes.update', $prize->id) }}" class="grid grid-cols-1 md:grid-cols-6 gap-2 items-end">
                    @csrf @method('PUT')
                    <label class="text-xs">Prize ID<input name="code" value="{{ $prize->code }}" required maxlength="40" @disabled($state->locked_at) class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm"></label>
                    <label class="text-xs">Item<input name="name" value="{{ $prize->name }}" required maxlength="255" @disabled($state->locked_at) class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm"></label>
                    <label class="text-xs">Prize category<select name="tier" @disabled($state->locked_at) class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm">
                        @foreach(['Appreciation', 'Commitment', 'Loyalty', 'President'] as $tier)
                            <option value="{{ $tier }}" @selected($prize->tier === $tier)>{{ $tier }}</option>
                        @endforeach
                    </select></label>
                    <label class="text-xs">Quantity<input type="number" name="quantity" value="{{ $prize->quantity }}" min="{{ $state->locked_at ? $prize->awarded : 1 }}" max="10000" required @disabled($state->locked_at && !$prize->confirmed) class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm"></label>
                    <label class="text-xs">Unit value (PHP)<input type="number" name="unit_price" value="{{ $prize->unit_price }}" min="0" step="0.01" required @disabled($state->locked_at) class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm"></label>
                    <div class="flex gap-2 items-center text-xs">
                        <label><input type="checkbox" name="confirmed" value="1" @checked($prize->confirmed) @disabled($state->locked_at)> Confirmed</label>
                        @if(!$state->locked_at)<button class="bg-emerald-700 rounded px-3 py-2" type="submit">Save</button>@endif
                        @if($state->locked_at && $prize->confirmed)<button class="bg-emerald-700 rounded px-3 py-2" type="submit">Update quantity</button>@endif
                    </div>
                </form>
                <div class="flex items-center justify-between text-xs text-emerald-300">
                    <span>Remaining: {{ $prize->quantity - $prize->awarded }} / {{ $prize->quantity }}</span>
                    @if(!$state->locked_at)
                        <form method="POST" action="{{ route('admin.raffle.prizes.delete', $prize->id) }}">@csrf @method('DELETE')<button class="text-red-300 underline">Remove</button></form>
                    @endif
                </div>
            </div>
        @endforeach
        @if(!$state->locked_at)
            <form method="POST" action="{{ route('admin.raffle.prizes.store') }}" class="grid grid-cols-1 md:grid-cols-6 gap-2 items-end border-t border-emerald-800 pt-4">
                @csrf
                <label class="text-xs">Prize ID<input name="code" required maxlength="40" class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm"></label>
                <label class="text-xs">Item<input name="name" required maxlength="255" class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm"></label>
                <label class="text-xs">Prize category<select name="tier" class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm">
                    @foreach(['Appreciation', 'Commitment', 'Loyalty', 'President'] as $tier)<option>{{ $tier }}</option>@endforeach
                </select></label>
                <label class="text-xs">Quantity<input type="number" name="quantity" min="1" max="10000" required class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm"></label>
                <label class="text-xs">Unit value (PHP)<input type="number" name="unit_price" min="0" step="0.01" required class="w-full rounded bg-emerald-950 border border-emerald-700 p-2 text-sm"></label>
                <div class="flex gap-2 items-center text-xs"><label><input type="checkbox" name="confirmed" value="1"> Confirmed</label><button class="bg-amber-500 text-emerald-950 rounded px-3 py-2 font-bold">Add</button></div>
            </form>
        @endif
    </section>
    <section class="rounded-2xl border border-emerald-800 bg-[#062415] p-5 space-y-4">
        <h2 class="text-lg font-bold text-amber-200">Prize allocation and winners by category</h2>
        @php($groups = ['general' => 'Category 1', 'newer' => 'Category 2 under 3 years', 'senior' => 'Category 2 3+ years'])
        @php($generalTiers = ['Appreciation', 'Commitment', 'Loyalty'])
        <h3 class="font-bold text-amber-200">Full roster planning</h3>
        <p class="text-sm text-emerald-300">Enter and save expected winners for each eligible group. Plans can be saved before check-in and changed after a draw. The table below shows saved counts alongside actual winners.</p>
        @if($rosterPreview['invalid'])
            <p class="text-sm text-amber-300">{{ $rosterPreview['invalid'] }} employee(s) have an invalid category or core-service flag and need review.</p>
        @endif
        <form id="roster-planning" method="POST" action="{{ route('admin.raffle.quotas') }}" class="space-y-3">
        @csrf
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="text-emerald-300 border-b border-emerald-800">
                    <tr><th class="p-2">Employee group</th><th class="p-2">Planning headcount</th>@foreach($generalTiers as $tier)<th class="p-2">{{ $tier }}</th>@endforeach<th class="p-2">President eligible</th></tr>
                </thead>
                <tbody>
                    @foreach($groups as $group => $label)
                        <tr class="border-b border-emerald-900">
                            <th class="p-2">{{ $label }}</th><td class="p-2">{{ $rosterPreview['groups'][$group] }}</td>
                            @foreach($generalTiers as $tier)
                                @php($restricted = ($group === 'general' && $tier !== 'Appreciation') || ($group === 'senior' && $tier === 'Appreciation') || ($group !== 'senior' && $tier === 'Loyalty'))
                                <td class="p-2">
                                    <input type="number" name="quotas[{{ $tier }}][{{ $group }}]" data-quota-tier="{{ $tier }}" aria-label="{{ $tier }} {{ $label }} planned winners"
                                        value="{{ $restricted ? 0 : old('quotas.'.$tier.'.'.$group, max(0, $plannedQuotas[$tier][$group])) }}" min="0" max="10000" required
                                        @readonly($restricted)
                                        class="w-20 rounded bg-emerald-950 border border-emerald-700 p-1 text-emerald-100 read-only:opacity-60">
                                </td>
                            @endforeach
                            <td class="p-2">{{ $group === 'general' ? 'No' : 'Yes' }}</td>
                        </tr>
                    @endforeach
                    <tr class="border-b border-emerald-900 font-bold">
                        <th class="p-2">Total roster</th><td class="p-2">{{ $rosterPreview['total'] }}</td>
                        @foreach($generalTiers as $tier)<td class="p-2"><span data-quota-total="{{ $tier }}">{{ array_sum($plannedQuotas[$tier]) }}</span></td>@endforeach
                        <td class="p-2">Separate draw</td>
                    </tr>
                    <tr><th class="p-2">Confirmed general prize inventory</th><td class="p-2">{{ array_sum($inventory) }}</td>@foreach($generalTiers as $tier)<td class="p-2">{{ $inventory[$tier] }}</td>@endforeach<td class="p-2">Not included</td></tr>
                </tbody>
            </table>
        </div>
        <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 font-bold">Save planned counts</button>
        <p class="text-xs text-emerald-300">Restricted cells are fixed at zero. After the first shuffle, counts cannot go below recorded winners or above the eligible roster; sufficient confirmed prizes are required before drawing.</p>
        </form>
        <h3 class="font-bold text-amber-200">Planned allocation and actual winners</h3>
        <p class="text-sm text-emerald-300">Prize cells show <strong>winners drawn / saved planned quota</strong>. Save changes above to update this table.</p>
        @if($preview['invalid'])
            <p class="text-sm text-amber-300">{{ $preview['invalid'] }} checked-in employee(s) have an invalid category or core-service flag and need review.</p>
        @endif
        <div class="overflow-x-auto">
            <table id="actual-allocation" class="w-full text-sm text-left">
                <thead class="text-emerald-300 border-b border-emerald-800">
                    <tr><th class="p-2">Employee group</th><th class="p-2">Checked in</th>@foreach($generalTiers as $tier)<th class="p-2">{{ $tier }}</th>@endforeach<th class="p-2">President eligible</th><th class="p-2">President winners</th></tr>
                </thead>
                <tbody>
                    @foreach($groups as $group => $label)
                        <tr class="border-b border-emerald-900">
                            <th class="p-2">{{ $label }}</th>
                            <td class="p-2">{{ $preview['groups'][$group] }}</td>
                            @foreach($generalTiers as $tier)
                                <td class="p-2">
                                    {{ $winners->where('tier', $tier)->where('employee_group', $group)->count() }} / {{ $hasSavedQuotas ? $plannedQuotas[$tier][$group] : '—' }}
                                </td>
                            @endforeach
                            <td class="p-2">{{ $group === 'general' ? 'No' : 'Yes' }}</td>
                            <td class="p-2">{{ $winners->where('tier', 'President')->where('employee_group', $group)->count() }}</td>
                        </tr>
                    @endforeach
                    <tr class="font-bold">
                        <th class="p-2">Total</th>
                        <td class="p-2">{{ $preview['total'] }}</td>
                        @foreach($generalTiers as $tier)
                            <td class="p-2">{{ $winners->where('tier', $tier)->count() }} / {{ $hasSavedQuotas ? array_sum($plannedQuotas[$tier]) : '—' }}</td>
                        @endforeach
                        <td class="p-2">Separate draw</td>
                        <td class="p-2">{{ $winners->where('tier', 'President')->count() }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        @if($state->locked_at && !$planMatchesInventory)
            <p class="text-sm text-amber-300">Check that at least one employee is checked in and planned counts do not exceed the eligible roster or confirmed prizes.</p>
        @endif
        <p class="text-xs text-emerald-300">President eligibility applies to checked-in Category 2 employees; including general winners is controlled on the draw screen. President prizes are not part of the general quota total.</p>
        <h3 class="font-bold text-amber-200">Recorded winners</h3>
        <div class="grid md:grid-cols-2 gap-3">
            @foreach([...$generalTiers, 'President'] as $tier)
                <section class="rounded-xl border border-emerald-800 p-3">
                    <h4 class="font-bold">{{ $tier }} ({{ $winners->where('tier', $tier)->count() }})</h4>
                    @forelse($winners->where('tier', $tier) as $winner)
                        <p class="text-sm mt-2">{{ $winner->name }} · {{ $winner->designation }} — {{ $winner->prize_name }} <span class="text-emerald-300">({{ $groups[$winner->employee_group] }})</span></p>
                    @empty
                        <p class="text-sm text-emerald-300 mt-2">No winners recorded.</p>
                    @endforelse
                </section>
            @endforeach
        </div>
    </section>
    <section class="rounded-2xl border border-emerald-800 bg-[#062415] p-5 space-y-3">
        <h2 class="text-lg font-bold text-amber-200">Draw readiness</h2>
        <p class="text-sm">Present: Category 1 {{ $preview['groups']['general'] }}, Category 2 under 3 years {{ $preview['groups']['newer'] }}, Category 2 3+ years {{ $preview['groups']['senior'] }}.</p>
        @if($state->locked_at)
            <p>Locked at {{ $state->locked_at }}. Roster edits are closed, but late check-ins remain open and join the next shuffle. Plan and confirmed quantity adjustments are audited.</p>
            @php($quotas = json_decode($state->quotas, true))
            <h3 class="font-bold">Remaining quotas</h3>
            @foreach($quotas as $tier => $groups)
                <p class="text-sm">{{ $tier }}: Category 1 {{ $groups['general'] }}, Category 2 under 3 years {{ $groups['newer'] }}, Category 2 3+ years {{ $groups['senior'] }}</p>
            @endforeach
        @else
            <p class="text-sm">Review the roster, service flags, attendance and purchased inventory. The first shuffle validates the plan and locks roster details; check-ins remain open.</p>
            @if($hasSavedQuotas || $preview['feasible'])
                <h3 class="font-bold">Planned prizes by employee group</h3>
                @if(!$hasSavedQuotas)
                    <p class="text-sm text-emerald-300">No manual plan saved; the first shuffle will calculate the allocation from attendance and inventory.</p>
                @endif
                @foreach(($hasSavedQuotas ? $plannedQuotas : $preview['quotas']) as $tier => $groups)
                    <p class="text-sm">{{ $tier }}: Category 1 {{ $groups['general'] }}, Category 2 under 3 years {{ $groups['newer'] }}, Category 2 3+ years {{ $groups['senior'] }}</p>
                @endforeach
            @endif
            @if(!$planMatchesInventory)
                <p class="text-sm text-amber-300">Save planned counts if inventory does not cover every attendee. Counts must not exceed the eligible roster or confirmed inventory.</p>
            @endif
        @endif
    </section>
    <section class="rounded-2xl border border-red-800 bg-[#062415] p-5 space-y-4">
        <h2 class="text-lg font-bold text-amber-200">Reset event data</h2>
        <p class="text-sm">These actions unlock the raffle. The audit retains previous records. Download it before resetting for an additional copy.</p>
        <form method="POST" action="{{ route('admin.raffle.reset-winners') }}" class="flex flex-wrap gap-3 items-end">
            @csrf
            <label class="text-sm">Type RESET WINNERS to clear official winners
                <input name="confirmation" required pattern="RESET WINNERS" autocomplete="off" class="block rounded bg-emerald-950 border border-emerald-700 p-2">
            </label>
            <button type="submit" class="rounded bg-red-800 px-4 py-2 font-bold">Reset winners</button>
        </form>
        <form method="POST" action="{{ route('admin.raffle.reset-checkins') }}" class="flex flex-wrap gap-3 items-end">
            @csrf
            <label class="text-sm">Type RESET CHECKINS to clear imported employees' check-ins
                <input name="confirmation" required pattern="RESET CHECKINS" autocomplete="off" class="block rounded bg-emerald-950 border border-emerald-700 p-2">
            </label>
            <button type="submit" class="rounded bg-red-800 px-4 py-2 font-bold">Reset check-ins</button>
        </form>
        <p class="text-sm">Reset official winners before resetting check-ins. Prize settings and saved planned counts are retained.</p>
    </section>
</main>
<script>
    const quotaInputs = Array.from(document.querySelectorAll('[data-quota-tier]'));
    quotaInputs.forEach(input => {
        const updateTotal = () => {
            const tier = input.dataset.quotaTier;
            const total = quotaInputs
                .filter(field => field.dataset.quotaTier === tier)
                .reduce((sum, field) => sum + (Number(field.value) || 0), 0);
            document.querySelector(`[data-quota-total="${tier}"]`).textContent = total;
        };
        input.addEventListener('input', updateTotal);
        updateTotal();
    });
</script>
</body>
</html>
