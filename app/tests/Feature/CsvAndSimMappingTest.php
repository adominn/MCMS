<?php

use App\Support\CsvExporter;
use Database\Seeders\Mswl5144StackableUmcSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(\Database\Seeders\DatabaseSeeder::class);
    $this->seed(Mswl5144StackableUmcSeeder::class);
    $this->aina = \App\Models\User::where('email', 'aina.zulkifli@utem.example.test')->firstOrFail();
});

it('builds structured Excel-friendly CSVs with UTF-8 BOM, CRLF, whitespace cleanup, and formula safety', function () {
    $resp = CsvExporter::make()
        ->addTitle('Sample Export')
        ->addMeta(['Scope' => 'FTMK', 'Generated' => '2026-12-15'])
        ->addBlankRow()
        ->addHeaders(['Name', 'Score', 'Note'])
        ->addRow(['  Ali bin Abu  ', '-12.5', '=SUM(A1:A2)'])
        ->addRow(['Siti', '-', "+cmd|' /C calc'!A0"])
        ->addBlankRow()
        ->addSummaryRow(['TOTAL', '2 row(s)', ''])
        ->toResponse('sample.csv');

    $raw = $resp->getContent();
    expect($raw)->toStartWith("\xEF\xBB\xBF")
        ->and($raw)->toContain("\r\n")
        ->and($raw)->toContain('UTeM Micro-Credential Management System (MCMS) - Sample Export')
        ->and($raw)->toContain('"Ali bin Abu",-12.5,\'=SUM(A1:A2)')
        ->and($raw)->toContain('Siti,-,"\'+cmd')
        ->and($raw)->toContain('TOTAL,"2 row(s)"');
    expect($resp->headers->get('Content-Type'))->toContain('text/csv; charset=UTF-8');
});

it('seeds MSWL5144 stackable UMC case study idempotently with 160 SLT and 4.0 credits', function () {
    // Re-running seeder should not duplicate rows
    $this->seed(Mswl5144StackableUmcSeeder::class);

    $course = DB::table('parent_courses')->where('code', 'MSWL5144')->first();
    expect($course)->not->toBeNull()
        ->and((int) $course->credit)->toBe(4)
        ->and((int) $course->slt_hours)->toBe(160);

    $mcs = DB::table('micro_credentials as m')
        ->join('mc_versions as v', 'v.micro_credential_id', '=', 'm.id')
        ->where('v.parent_course_id', $course->id)
        ->orderBy('m.code')
        ->get(['m.id', 'm.code', 'v.name_en', 'v.planned_slt', 'v.proposed_credit']);

    expect($mcs)->toHaveCount(4)
        ->and((float) $mcs->sum('planned_slt'))->toBe(160.0)
        ->and((float) $mcs->sum('proposed_credit'))->toBe(4.0);

    $pathwayItems = DB::table('pathway_items as pi')
        ->join('pathways as p', 'p.id', '=', 'pi.pathway_id')
        ->where('p.reference', 'PW-MSWE-ASVV')
        ->count();
    expect($pathwayItems)->toBe(4);
});

it('exports structured Table 4 SIM Mapping CSVs for both single MC and MSWL5144 parent course', function () {
    $mcId = (int) DB::table('micro_credentials')->where('code', 'MC-FTMK-ASVV1')->value('id');
    $courseId = (int) DB::table('parent_courses')->where('code', 'MSWL5144')->value('id');

    $mcCsv = $this->actingAs($this->aina)->get(route('mcs.sim-mapping', $mcId));
    $mcCsv->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($mcCsv->getContent())
        ->toStartWith("\xEF\xBB\xBF")
        ->toContain('Table 4 SIM Mapping & SLT Breakdown')
        ->toContain('MC-FTMK-ASVV1')
        ->toContain('C1 - Knowledge and understanding')
        ->toContain('TOTAL SLT');

    $courseCsv = $this->actingAs($this->aina)->get(route('courses.sim-mapping', $courseId));
    $courseCsv->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($courseCsv->getContent())
        ->toStartWith("\xEF\xBB\xBF")
        ->toContain('Table 4 SIM Unbundling Mapping (Parent Course)')
        ->toContain('MSWL5144')
        ->toContain('MC-FTMK-ASVV1')
        ->toContain('MC-FTMK-ASVV4')
        ->toContain(',42,0,84,0,34,160,4');
});

it('displays all 11 MQF 2.0 skill domains on proposal outcomes tab and course details', function () {
    $mcId = (int) DB::table('micro_credentials')->where('code', 'MC-FTMK-ASVV1')->value('id');
    expect(config('proposals.mqf_clusters'))->toHaveCount(11)
        ->toHaveKey('C3F', 'Leadership, autonomy and responsibility');

    $this->actingAs($this->aina)
        ->get(route('mcs.show', $mcId))
        ->assertOk()
        ->assertSee('C1 — Knowledge and understanding');

    $this->actingAs($this->aina)
        ->get(route('courses.show', 'MSWL5144'))
        ->assertOk()
        ->assertSee('Export Table 4 SIM Mapping (.xlsx)');
});

it('streams structured UTF-8 BOM CSVs from reports and audit trail endpoints', function () {
    $farid = \App\Models\User::where('email', 'farid.hashim@utem.example.test')->firstOrFail();
    $hasnah = \App\Models\User::where('email', 'hasnah.bakar@utem.example.test')->firstOrFail();

    $repCsv = $this->actingAs($farid)->get('/records/reports/offerings/csv');
    $repCsv->assertOk();
    expect($repCsv->headers->get('Content-Type'))->toContain('text/csv; charset=UTF-8')
        ->and($repCsv->getContent())->toStartWith("\xEF\xBB\xBF")
        ->and($repCsv->getContent())->toContain('TOTAL RECORDS');

    $auditCsv = $this->actingAs($hasnah)->get('/records/audit/csv');
    $auditCsv->assertOk();
    expect($auditCsv->headers->get('Content-Type'))->toContain('text/csv; charset=UTF-8')
        ->and($auditCsv->getContent())->toStartWith("\xEF\xBB\xBF")
        ->and($auditCsv->getContent())->toContain('Audit Trail Export')
        ->and($auditCsv->getContent())->toContain('integrity_hash,');
});

it('builds valid Excel .xlsx files with auto-fitted column widths and streams them cleanly', function () {
    $xlsxBytes = CsvExporter::make()
        ->addTitle('Excel Smoke Test', 'Generated by MCMS')
        ->addMeta([
            'Cohort' => '2027/1',
            'Schedule' => '2026-12-04 to 2027-03-04',
        ])
        ->addBlankRow()
        ->addHeaders(['Matric ID', 'Learner Name', 'Score'])
        ->addRow(['B032410001', 'Amir Hakimi', '90.0'])
        ->addSummaryRow(['TOTAL', '1 learner', '90.0'])
        ->toXlsxBytes('Cohort Smoke');

    $tmp = tempnam(sys_get_temp_dir(), 'mcms_test_xlsx_');
    file_put_contents($tmp, $xlsxBytes);
    $zip = new \ZipArchive;
    $opened = $zip->open($tmp);
    expect($opened)->toBeTrue();
    expect($zip->locateName('[Content_Types].xml'))->not->toBeFalse()
        ->and($zip->locateName('xl/workbook.xml'))->not->toBeFalse()
        ->and($zip->locateName('xl/styles.xml'))->not->toBeFalse()
        ->and($zip->locateName('xl/worksheets/sheet1.xml'))->not->toBeFalse();

    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    @unlink($tmp);

    expect($sheet)->toContain('<cols>')
        ->toContain('customWidth="1"')
        ->toContain('Amir Hakimi')
        ->toContain('B032410001');

    $farid = \App\Models\User::where('email', 'farid.hashim@utem.example.test')->firstOrFail();
    $hasnah = \App\Models\User::where('email', 'hasnah.bakar@utem.example.test')->firstOrFail();
    [$offeringId, , $mcId] = openCohort();
    $xlsxMime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    $this->actingAs($this->aina)
        ->get(route('ucreds.export', ['offering' => $offeringId, 'format' => 'xlsx']))
        ->assertOk()
        ->assertHeader('Content-Type', $xlsxMime);

    $this->actingAs($this->aina)
        ->get(route('mcs.sim-mapping', ['mc' => $mcId, 'format' => 'xlsx']))
        ->assertOk()
        ->assertHeader('Content-Type', $xlsxMime);

    $this->actingAs($this->aina)
        ->get(route('offerings.marks', ['id' => $offeringId, 'export' => 'xlsx']))
        ->assertOk()
        ->assertHeader('Content-Type', $xlsxMime);

    $this->actingAs($farid)
        ->get('/records/reports/offerings/csv?format=xlsx')
        ->assertOk()
        ->assertHeader('Content-Type', $xlsxMime);

    $this->actingAs($hasnah)
        ->get('/records/audit/csv?format=xlsx')
        ->assertOk()
        ->assertHeader('Content-Type', $xlsxMime);
});
