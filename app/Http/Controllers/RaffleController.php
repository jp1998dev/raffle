<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\OfficialRaffle;
use App\ParticipantSpreadsheetImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RaffleController extends Controller
{
    // Admin Dashboard View
    public function dashboard(Request $request, OfficialRaffle $raffle): View|Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'attendance' => ['nullable', Rule::in(['all', 'registered'])],
        ]);
        $search = $filters['search'] ?? '';
        $attendance = $filters['attendance'] ?? 'all';
        $employees = Participant::whereNotNull('source_employee_id')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('source_employee_id', 'like', "%{$search}%")
                    ->orWhere('designation', 'like', "%{$search}%");
            }))
            ->when($attendance === 'registered', fn ($query) => $query->where('is_registered', true))
            ->orderBy('name')->orderBy('id')->paginate(50)->withQueryString()->fragment('employee-list');
        $totalParticipants = Participant::whereNotNull('source_employee_id')->count();
        $registeredCount = Participant::whereNotNull('source_employee_id')->where('is_registered', true)->count();
        $totalWinners = DB::table('official_raffle_winners')->count();

        $recentRegistered = Participant::whereNotNull('source_employee_id')->where('is_registered', true)
            ->orderByDesc('registered_at')->orderByDesc('id')
            ->take(15)
            ->get(['id', 'name', 'designation']);

        $eligibleCount = Participant::whereNotNull('source_employee_id')->where('is_registered', true)->where('has_won', false)->count();
        $prizes = $raffle->remainingPrizes();

        $view = view('admin.dashboard', compact(
            'totalParticipants', 'registeredCount', 'totalWinners',
            'eligibleCount', 'recentRegistered', 'employees', 'search', 'attendance', 'prizes'
        ) + [
            'raffleState' => $raffle->state(),
        ]);

        if ($request->header('X-Dashboard-Refresh') === '1') {
            return response($view->fragments())->header('Cache-Control', 'no-store, private');
        }

        return $view;
    }

    public function editEmployee(int $id, OfficialRaffle $raffle): View
    {
        $employee = Participant::whereNotNull('source_employee_id')->findOrFail($id);

        return view('admin.employee-edit', [
            'employee' => $employee,
            'raffleState' => $raffle->state(),
        ]);
    }

    public function updateEmployee(Request $request, int $id, OfficialRaffle $raffle): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            'reported_service' => ['nullable', 'string', 'max:255'],
            'employee_type' => ['required', Rule::in(['1', '2'])],
            'is_senior_core' => ['required', Rule::in(in_array($request->input('employee_type'), ['1', 1], true) ? ['0'] : ['0', '1'])],
            'president_status' => ['required', Rule::in(['Pending', 'Eligible', 'Ineligible'])],
        ]);

        DB::transaction(function () use ($id, $raffle, $request, $data): void {
            $raffle->assertUnlocked();
            $employee = Participant::whereNotNull('source_employee_id')->findOrFail($id);
            $before = $employee->only(array_keys($data));
            $employee->update($data);
            $raffle->recordEvent('employee_updated', $request->user()->id, [
                'participant_id' => $employee->id,
                'source_employee_id' => $employee->source_employee_id,
                'before' => $before,
                'after' => $employee->only(array_keys($data)),
            ]);
        });

        return redirect()->to(route('admin.dashboard').'#employee-list')->with('success', 'Employee details updated.');
    }

    public function uploadCSV(Request $request, ParticipantSpreadsheetImporter $importer)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt,xlsx|extensions:csv,txt,xlsx|max:4096',
        ]);

        $count = $importer->import($request->file('csv_file'));

        return back()->with('success', "Imported {$count} employees successfully.");
    }

    public function downloadTemplate()
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ParticipantSpreadsheetImporter::HEADERS, escape: '');
            fclose($output);
        }, 'employee-master-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // Public Registration View
    public function registrationView()
    {
        return view('registration.search');
    }

    // Ajax Search
    public function searchParticipant(Request $request)
    {
        $query = $request->get('q', '');
        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $results = Participant::whereNotNull('source_employee_id')->where('name', 'LIKE', "%{$query}%")
            ->take(10)
            ->get(['id', 'name', 'designation', 'is_registered']);

        return response()->json($results);
    }

    // Participant Check-In Registration
    public function registerParticipant(Request $request)
    {
        $request->validate(['id' => ['required', Rule::exists('participants', 'id')->whereNotNull('source_employee_id')]]);

        return DB::transaction(function () use ($request) {
            $raffle = app(OfficialRaffle::class);
            $state = $raffle->state(true);
            $participant = Participant::whereNotNull('source_employee_id')->findOrFail($request->id);

            if ($participant->is_registered) {
                return response()->json(['success' => false, 'message' => 'You are already registered!']);
            }

            if ($state->locked_at !== null && (! in_array($participant->employee_type, ['1', '2'], true)
                || $participant->is_senior_core === null || ($participant->employee_type === '1' && $participant->is_senior_core)
                || $participant->has_won)) {
                throw ValidationException::withMessages(['raffle' => 'This employee needs an eligibility review before checking in.']);
            }
            $participant->update(['is_registered' => true, 'registered_at' => now()]);
            $raffle->recordEvent('participant_checked_in', null, ['participant_id' => $participant->id]);
            if ($state->locked_at !== null) {
                $raffle->recordEvent('late_check_in', null, ['participant_id' => $participant->id, 'generation' => $state->generation]);
            }

            return response()->json([
                'success' => true,
                'name' => $participant->name,
                'message' => $state->locked_at === null
                    ? 'Registration successful!'
                    : 'Registration successful! You can enter the next shuffle, subject to category, planned counts and available prizes.',
            ]);
        });
    }
}
