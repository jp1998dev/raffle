<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ParticipantImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    public function test_csv_import_uses_reference_headers_and_preserves_existing_status(): void
    {
        $participant = Participant::create([
            'source_employee_id' => '42',
            'name' => 'Old Name',
            'employee_type' => '1',
            'is_registered' => true,
            'has_won' => true,
        ]);
        $csv = "ID,Employee name,Designation,Reported service,Category,3+ years core,Review notes,Source row,Attendance,General status,President status\n".
            "42,Updated Name,IT,4 years,2,Yes,,,Unconfirmed,Pending,Pending\n";

        $this->actingAs($this->admin())->post(route('admin.upload-csv'), [
            'csv_file' => UploadedFile::fake()->createWithContent('employees.csv', $csv),
        ])->assertSessionHasNoErrors();

        $participant->refresh();
        $this->assertSame('Updated Name', $participant->name);
        $this->assertSame('IT', $participant->designation);
        $this->assertSame('2', $participant->employee_type);
        $this->assertSame('4 years', $participant->reported_service);
        $this->assertTrue($participant->is_senior_core);
        $this->assertTrue($participant->is_registered);
        $this->assertTrue($participant->has_won);
    }

    public function test_invalid_or_duplicate_employee_ids_reject_the_entire_import(): void
    {
        $header = "ID,Employee name,Designation,Reported service,Category,3+ years core,President status\n";
        $csv = $header."15,First,IT,3 years,2,Yes,Pending\n15,Second,IT,1 year,1,No,Ineligible\n";
        $this->actingAs($this->admin())->from(route('admin.dashboard'))->post(route('admin.upload-csv'), [
            'csv_file' => UploadedFile::fake()->createWithContent('employees.csv', $csv),
        ])->assertSessionHasErrors('csv_file');
        $this->assertDatabaseMissing('participants', ['source_employee_id' => '15']);
    }

    public function test_excel_workbook_uses_employee_master_sheet(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('01 Employee Master');
        $sheet->fromArray([
            ['ID', 'Employee name', 'Designation', 'Reported service', 'Category', '3+ years core', 'President status'],
            ['100', 'Excel Employee', 'Admin', '', '2', 'No', 'Pending'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'roster');
        (new Xlsx($spreadsheet))->save($path);

        try {
            $this->actingAs($this->admin())->post(route('admin.upload-csv'), [
                'csv_file' => new UploadedFile($path, 'roster.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('participants', ['source_employee_id' => '100', 'name' => 'Excel Employee']);
        } finally {
            unlink($path);
            $spreadsheet->disconnectWorksheets();
        }
    }

    public function test_historical_participants_are_not_available_for_new_raffle_registration(): void
    {
        $historical = Participant::create(['name' => 'Historic Employee', 'employee_type' => 'Regular']);
        Participant::create([
            'source_employee_id' => '101',
            'name' => 'Current Employee',
            'employee_type' => '1',
            'designation' => 'Faculty',
        ]);

        $this->getJson(route('participant.search', ['q' => 'Employee']))
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Current Employee')
            ->assertJsonMissingPath('0.employee_type');
        $this->postJson(route('participant.register'), ['id' => $historical->id])
            ->assertUnprocessable();
        $this->assertFalse($historical->fresh()->is_registered);
    }

    public function test_template_has_workbook_headers(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.employee-template'));
        $response->assertOk()->assertDownload('employee-master-template.csv');
        $this->assertStringContainsString('Reported service', $response->streamedContent());
        $this->assertStringContainsString('President status', $response->streamedContent());
    }
}
