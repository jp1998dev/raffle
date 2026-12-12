<?php

namespace App;

use App\Models\Participant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;

class ParticipantSpreadsheetImporter
{
    public const HEADERS = [
        'ID', 'Employee name', 'Designation', 'Reported service', 'Category',
        '3+ years core', 'Review notes', 'Source row', 'Attendance', 'General status', 'President status',
    ];

    public function import(UploadedFile $file): int
    {
        try {
            $reader = IOFactory::createReader(strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'Xlsx' : 'Csv');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($file->getRealPath());
        } catch (ReaderException $exception) {
            throw ValidationException::withMessages(['csv_file' => 'Unable to read the spreadsheet. Check that the file is a valid CSV or XLSX file.']);
        }

        try {
            $sheet = $spreadsheet->getSheetByName('01 Employee Master') ?? $spreadsheet->getSheet(0);
            $rows = $sheet->toArray(null, false, false, false);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        if (count($rows) > 10001) {
            throw ValidationException::withMessages(['csv_file' => 'The file cannot contain more than 10,000 employee rows.']);
        }

        $header = array_shift($rows) ?? [];
        $headers = array_map(fn ($value): string => strtolower(trim((string) $value, " \t\n\r\0\x0B\xEF\xBB\xBF")), $header);
        $required = ['id', 'employee name', 'designation', 'reported service', 'category', '3+ years core', 'president status'];
        if (count($headers) !== count(array_unique($headers)) || array_diff($required, $headers)) {
            throw ValidationException::withMessages(['csv_file' => 'The spreadsheet must contain the Employee Master headers without duplicates.']);
        }

        $indices = array_flip($headers);
        $employees = [];
        $seen = [];
        foreach ($rows as $offset => $row) {
            if (count(array_filter($row, fn ($value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }
            $get = fn (string $key): string => trim((string) ($row[$indices[$key]] ?? ''));
            $id = $get('id');
            $name = $get('employee name');
            $designation = $get('designation');
            $service = $get('reported service');
            $category = $get('category');
            $senior = strtolower($get('3+ years core'));
            $president = $get('president status');
            if (! preg_match('/^[0-9]{1,20}$/D', $id) || $name === '' || mb_strlen($name) > 255 ||
                mb_strlen($designation) > 255 || mb_strlen($service) > 255 ||
                ! in_array($category, ['1', '2'], true) || ! in_array($senior, ['yes', 'no'], true) ||
                ($category === '1' && $senior === 'yes') ||
                ! in_array(strtolower($president), ['pending', 'eligible', 'ineligible'], true) || isset($seen[$id])) {
                throw ValidationException::withMessages(['csv_file' => 'Invalid or duplicate employee data on row '.($offset + 2).'. Check ID, name, service, category, core flag, and president status.']);
            }
            $seen[$id] = true;
            $employees[] = [
                'source_employee_id' => $id,
                'name' => $name,
                'designation' => $designation,
                'reported_service' => $service,
                'employee_type' => $category,
                'is_senior_core' => $senior === 'yes',
                'president_status' => ucfirst(strtolower($president)),
            ];
        }

        if ($employees === []) {
            throw ValidationException::withMessages(['csv_file' => 'The spreadsheet has no employee rows.']);
        }

        DB::transaction(function () use ($employees): void {
            $raffle = app(OfficialRaffle::class);
            $raffle->assertUnlocked();
            $changes = [];
            foreach ($employees as $employee) {
                $before = Participant::where('source_employee_id', $employee['source_employee_id'])->first([
                    'source_employee_id', 'name', 'designation', 'reported_service', 'employee_type', 'is_senior_core', 'president_status',
                ]);
                $changes[] = ['before' => $before?->toArray(), 'after' => $employee];
                Participant::updateOrCreate(['source_employee_id' => $employee['source_employee_id']], $employee);
            }
            $raffle->recordEvent('roster_imported', auth()->id(), ['changes' => $changes]);
        });

        return count($employees);
    }
}
