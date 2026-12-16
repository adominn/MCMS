<?php

use App\Models\User;
use App\Modules\Learning\Template;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['mcms.stub_idp' => true]);
    $this->seed(DatabaseSeeder::class);
    $this->aina = User::where('name', 'Dr. Aina Zulkifli')->first();
    $this->hakim = User::where('name', 'Hakim Rahman')->first();
    $this->siti = User::where('name', 'Ir. Siti Aminah')->first();
    $this->amir = User::where('name', 'Amir Hakimi')->first();
    $this->farid = User::where('name', 'Farid Hashim')->first();
    $this->lim = User::create(['name' => 'Dr. Lim Wei Jie', 'email' => 'lim@utem.example.test']);
    $this->lim->roleAssignments()->create(['role' => 'lecturer', 'scope_type' => 'ptj', 'ptj_id' => DB::table('ptjs')->where('code', 'FTMK')->value('id')]);
});

if (! function_exists('learner')) {
function learner(string $name, string $matric): User
{
    $u = User::create(['name' => $name, 'email' => Str::slug($name).'@learner.example.test', 'participant_group' => 'working professional', 'institution_id' => $matric]);
    $u->roleAssignments()->create(['role' => 'student']);

    return $u;
}
}


/** A running cohort of an approved version with two modules and three assessments (module1_mark, module2_mark, project_mark), and three enrolled learners. */
if (! function_exists('runningCohort')) {
function runningCohort(): array
{
    [$o, $v1, $mc] = openCohort();
    DB::table('offerings')->where('id', $o)->update(['start_date' => today()->subDays(5), 'reg_opens_on' => today()->subDays(40), 'reg_closes_on' => today()->subDays(10), 'end_date' => today()->addDays(60)]);
    DB::table('mc_modules')->where('mc_version_id', $v1)->where('seq', 3)->delete(); // two modules
    $mods = DB::table('mc_modules')->where('mc_version_id', $v1)->orderBy('seq')->pluck('id');
    DB::table('assessment_component_outcomes')->delete();
    DB::table('assessment_components')->where('mc_version_id', $v1)->delete();
    foreach ([['Module 1', 'module1_mark', $mods[0], 30], ['Module 2', 'module2_mark', $mods[1], 30], ['Project', 'project_mark', null, 40]] as [$n, $k, $m, $w]) {
        DB::table('assessment_components')->insert(['mc_version_id' => $v1, 'mc_module_id' => $m, 'name_en' => $n, 'csv_key' => $k, 'weight_percent' => $w, 'max_mark' => 100, 'pass_mark' => 50]);
    }
    $people = [test()->amir, learner('Bee Tan', 'B032410002'), learner('Cee Lim', 'B032410003')];
    foreach ($people as $u) {
        $id = DB::table('enrolments')->insertGetId(['reference' => 'E-T-'.$u->id, 'user_id' => $u->id, 'offering_id' => $o, 'mc_version_id' => $v1, 'status' => 'enrolled', 'fee_amount' => 0, 'ack_text' => 'x', 'ack_versions' => '{}', 'status_changed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($mods as $m) {
            DB::table('module_enrolments')->insert(['enrolment_id' => $id, 'mc_module_id' => $m, 'enrolled_at' => now()]);
        }
    }
    app(\App\Modules\Offering\OfferingStatus::class)->refresh();

    return [$o, $v1, $mc, $people];
}
}


if (! function_exists('eref')) {
function eref(int $o, User $u): string
{
    return DB::table('enrolments')->where('offering_id', $o)->where('user_id', $u->id)->value('reference');
}
}


if (! function_exists('csvOf')) {
function csvOf(int $o, array $rows, ?array $header = null): string
{
    $v = DB::table('offerings')->find($o)->mc_version_id;
    $header ??= Template::results($v);
    $out = implode(',', $header)."\r\n";
    foreach ($rows as $r) {
        $out .= implode(',', array_map(fn ($h) => $r[$h] ?? '', $header))."\r\n";
    }

    return $out;
}
}


if (! function_exists('row')) {
function row(int $o, User $u, array $over = []): array
{
    return $over + ['learner_id' => $u->institution_id, 'enrolment_id' => eref($o, $u), 'offering' => Template::offeringRef($o), 'progress_percent' => '90', 'modules_completed' => '2', 'module1_mark' => '70', 'module2_mark' => '65', 'project_mark' => '80'];
}
}


if (! function_exists('upload')) {
function upload(int $o, string $csv, string $kind = 'results', ?User $by = null): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($by ?? test()->farid)->post('/admin/ucreds/check', ['offering_id' => $o, 'kind' => $kind, 'file' => UploadedFile::fake()->createWithContent("$kind-$o.csv", $csv)]);
}
}


if (! function_exists('importId')) {
function importId(): int
{
    return (int) DB::table('import_files')->max('id');
}
}


if (! function_exists('stageFile')) {
function stageFile(int $id): void
{
    test()->actingAs(test()->farid)->post("/admin/ucreds/imports/$id/stage")->assertSessionHasNoErrors();
}
}


/** Results staged for everyone, submitted by the lecturer. */
if (! function_exists('submittedResults')) {
function submittedResults(int $o, array $people, array $marks = []): void
{
    $rows = [];
    foreach ($people as $u) {
        $rows[] = row($o, $u, $marks[$u->id] ?? []);
    }
    upload($o, csvOf($o, $rows))->assertSessionHasNoErrors();
    stageFile(importId());
    test()->actingAs(test()->aina)->post("/offerings/$o/results", ['action' => 'submit'])->assertSessionHasNoErrors();
}
}


if (! function_exists('verifyAll')) {
function verifyAll(int $o, array $over = []): \Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->hakim)->post("/results/$o/verify", $over + ['evidence' => 'UCreds proctoring log and photo ID check']);
}
}


// ---- the enrolment export (FR-111, IR-19)

it('exports the enrolled participants in the published template, the same bytes every time (FR-111, IR-17)', function () {
    [$o, , , $people] = runningCohort();
    $r = $this->actingAs($this->farid)->get("/admin/ucreds/export/$o");
    $csv = $r->getContent();
    expect($csv)->toStartWith("learner_id,full_name,enrolment_id,offering,cohort,start_date,end_date\r\n")->not->toStartWith("\xEF\xBB\xBF")
        ->and(substr_count($csv, "\r\n"))->toBe(4)->and(strpos($csv, 'B032410001'))->toBeLessThan(strpos($csv, 'B032410002'))->and($csv)->toContain(Template::offeringRef($o))->not->toContain('@');
    expect($this->actingAs($this->farid)->get("/admin/ucreds/export/$o")->getContent())->toBe($csv)->and(DB::table('export_files')->count())->toBe(1)
        ->and(DB::table('export_files')->value('sha256'))->toBe(hash('sha256', $csv))->and(DB::table('audit_events')->where('action', 'export.logged')->count())->toBe(1);
});

it('leaves out a participant who has not paid or has no matric number', function () {
    [$o] = runningCohort();
    $nobody = learner('No Matric', 'X1');
    $nobody->update(['institution_id' => null]);
    $pending = learner('Pending Pay', 'B032410009');
    foreach ([[$nobody, 'enrolled'], [$pending, 'pending_payment']] as [$u, $s]) {
        DB::table('enrolments')->insert(['reference' => 'E-X-'.$u->id, 'user_id' => $u->id, 'offering_id' => $o, 'mc_version_id' => DB::table('offerings')->find($o)->mc_version_id, 'status' => $s, 'fee_amount' => 0, 'ack_text' => 'x', 'ack_versions' => '{}', 'status_changed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->actingAs($this->farid)->get("/admin/ucreds/export/$o")->assertDontSee('B032410009')->assertDontSee('No Matric');
});

it('lets only the CODL administrator use the exchange (D-12)', function () {
    [$o] = runningCohort();
    foreach ([$this->aina, $this->hakim, $this->amir] as $u) {
        $this->actingAs($u)->get('/admin/ucreds')->assertForbidden();
        $this->actingAs($u)->get("/admin/ucreds/export/$o")->assertForbidden();
    }
    $this->actingAs($this->hakim)->post('/admin/ucreds/check', ['offering_id' => $o, 'kind' => 'results', 'file' => UploadedFile::fake()->createWithContent('r.csv', 'x')])->assertForbidden();
    $this->actingAs($this->farid)->get('/admin/ucreds')->assertOk()->assertSee('UCreds exchange');
});

// ---- the whole file is rejected (FR-113)

it('rejects the whole file for a wrong header, naming the column (FR-113)', function () {
    [$o, , , $people] = runningCohort();
    $header = array_values(array_diff(Template::results(DB::table('offerings')->find($o)->mc_version_id), ['module2_mark']));
    upload($o, csvOf($o, [row($o, $people[0])], $header))->assertRedirect();
    $f = DB::table('import_files')->first();
    expect($f->status)->toBe('rejected')->and($f->file_error)->toContain('Column module2_mark is missing')->and($f->file_error)->toContain('template results v3')
        ->and(DB::table('assessment_results')->count())->toBe(0);
    $this->actingAs($this->farid)->get('/admin/ucreds/imports/'.$f->id)->assertSee('The whole file is rejected')->assertDontSee('Stage');
    $this->actingAs($this->farid)->post('/admin/ucreds/imports/'.$f->id.'/stage')->assertForbidden();
    upload($o, csvOf($o, [row($o, $people[0]) + ['surprise' => '1']], array_merge(Template::results(DB::table('offerings')->find($o)->mc_version_id), ['surprise'])));
    expect(DB::table('import_files')->orderByDesc('id')->value('file_error'))->toContain('Column surprise is not part of the template');
});

it('rejects a cohort that is not running or ended, an empty file and a file that is not UTF-8', function () {
    [$o, , , $people] = runningCohort();
    DB::table('offerings')->where('id', $o)->update(['start_date' => today()->addDays(10)]);
    app(\App\Modules\Offering\OfferingStatus::class)->refresh();
    upload($o, csvOf($o, [row($o, $people[0])]));
    expect(DB::table('import_files')->orderByDesc('id')->value('file_error'))->toContain('running or ended');
    DB::table('offerings')->where('id', $o)->update(['start_date' => today()->subDays(5)]);
    app(\App\Modules\Offering\OfferingStatus::class)->refresh();
    upload($o, '');
    expect(DB::table('import_files')->orderByDesc('id')->value('file_error'))->toContain('empty');
    upload($o, "learner_id\r\n\xFF\xFE\r\n");
    expect(DB::table('import_files')->orderByDesc('id')->value('file_error'))->toContain('not valid UTF-8');
});

it('refuses a file that was already imported and blocks re-import once the cohort is fully verified (SDD 6.2.3, D-78)', function () {
    [$o, , , $people] = runningCohort();
    $partialCsv = csvOf($o, [row($o, $people[0]), row($o, $people[1])]);
    upload($o, $partialCsv);
    stageFile(importId());
    upload($o, $partialCsv);
    $f = DB::table('import_files')->orderByDesc('id')->first();
    expect($f->status)->toBe('rejected')->and($f->file_error)->toContain('already imported')->and($f->duplicate_of_id)->not->toBeNull();

    // Once the final learner is imported too, uploading another results CSV for this cohort is blocked upfront
    upload($o, csvOf($o, [row($o, $people[2])]));
    stageFile(importId());
    upload($o, csvOf($o, [row($o, $people[2])]))->assertSessionHasErrors('offering_id');
});

// ---- bad rows are listed, good rows stay (FR-113)

it('lists each bad row with its reason and keeps the good rows (FR-113)', function () {
    [$o, , , $people] = runningCohort();
    $rows = [
        row($o, $people[0]),
        row($o, $people[1], ['project_mark' => '']),
        row($o, $people[2], ['module1_mark' => '101', 'module2_mark' => '70.555']),
        row($o, $people[0], ['learner_id' => 'NOPE']),
        row($o, $people[0], ['offering' => 'O-9999', 'progress_percent' => '120', 'modules_completed' => '9']),
        row($o, $people[0]),
    ];
    upload($o, csvOf($o, $rows));
    $f = DB::table('import_files')->first();
    $msgs = DB::table('import_row_errors')->orderBy('line')->pluck('message', 'line');
    expect($f->status)->toBe('checked')->and($f->row_count)->toBe(6)->and($f->rejected_count)->toBe(5)
        ->and($msgs[3])->toContain('project_mark is empty')
        ->and($msgs[4])->toContain('module1_mark is out of range (0 to 100)')->toContain('module2_mark is not a number with at most two decimals')
        ->and($msgs[5])->toContain('unknown matric number')
        ->and($msgs[6])->toContain('offering must be '.Template::offeringRef($o))->toContain('progress_percent must be a whole number from 0 to 100')->toContain('modules_completed must be a whole number from 0 to 2')
        ->and($msgs[7])->toContain('duplicate of line 2');
    $this->actingAs($this->farid)->get('/admin/ucreds/imports/'.$f->id)->assertSee('1 rows ready')->assertSee('5 rejected')->assertSee('Stage 1 rows')->assertSee('project_mark is empty');
    $csv = $this->actingAs($this->farid)->get('/admin/ucreds/imports/'.$f->id.'/errors.csv');
    expect($csv->getContent())->toStartWith("line,learner_id,message\r\n")->toContain('project_mark is empty');
});

it('refuses a row whose enrolment belongs to someone else, and one whose results are already verified', function () {
    [$o, , , $people] = runningCohort();
    upload($o, csvOf($o, [row($o, $people[0], ['enrolment_id' => eref($o, $people[1])])]));
    expect(DB::table('import_row_errors')->value('message'))->toContain('enrolment_id does not belong to this learner');
    // Import & verify only Amir so cohort still accepts a partial upload, then re-upload Amir's row
    upload($o, csvOf($o, [row($o, $people[0])]));
    stageFile(importId());
    upload($o, csvOf($o, [row($o, $people[0], ['module1_mark' => '90'])]));
    expect(DB::table('import_row_errors')->orderByDesc('id')->value('message'))->toContain('already verified');
});

// ---- staging & automatic verification/completion (FR-114, D-78)

it('commits the good rows as Verified from UCred CSV, awards badges, and auto-completes passing learners (D-78)', function () {
    [$o, , , $people] = runningCohort();
    upload($o, csvOf($o, [row($o, $people[0]), row($o, $people[1], ['module2_mark' => '']), row($o, $people[2])]));
    $id = importId();
    stageFile($id);
    $f = DB::table('import_files')->find($id);
    expect($f->status)->toBe('partly_accepted')->and($f->staged_count)->toBe(2)->and($f->rejected_count)->toBe(1)
        ->and(DB::table('assessment_results')->count())->toBe(6)->and(DB::table('assessment_results')->where('status', 'verified')->count())->toBe(6)
        ->and(DB::table('assessment_results')->pluck('source')->unique()->all())->toBe(['import'])->and(DB::table('assessment_results')->pluck('import_file_id')->unique()->all())->toBe([$id])
        ->and(DB::table('module_achievements')->count())->toBe(4)->and(DB::table('digital_badges')->count())->toBe(4)
        ->and(DB::table('enrolments')->where('user_id', $this->amir->id)->value('progress_percent'))->toBe(90)
        ->and(DB::table('enrolments')->where('user_id', $this->amir->id)->value('status'))->toBe('completed')
        ->and(DB::table('audit_events')->where('action', 'results.staged')->exists())->toBeTrue();
    $this->actingAs($this->farid)->post("/admin/ucreds/imports/$id/stage")->assertForbidden(); // once
});

it('tells the lecturer which rows were rejected during UCred CSV import (FL-07, D-78)', function () {
    [$o, , , $people] = runningCohort();
    upload($o, csvOf($o, [row($o, $people[0]), row($o, $people[1], ['module2_mark' => ''])]));
    stageFile(importId());
    $body = DB::table('notifications')->where('user_id', $this->aina->id)->where('template_key', 'results.staged')->where('channel', 'in_system')->value('body');
    expect($body)->toContain('1 rows were rejected')->toContain('module2_mark is empty');
});

// ---- cohort marks ledger & lecturer-scoped UCred CSV import (D-78)

it('removes manual mark entry routes and shows UCred CSV marks on the cohort marks ledger (D-78)', function () {
    [$o, , , $people] = runningCohort();
    upload($o, csvOf($o, [row($o, $people[0]), row($o, $people[1], ['project_mark' => ''])]));
    stageFile(importId());
    $this->actingAs($this->aina)->get("/offerings/$o/results")->assertNotFound();
    $this->actingAs($this->aina)->post("/offerings/$o/results", ['action' => 'save'])->assertNotFound();
    $this->actingAs($this->aina)->get("/offerings/$o/marks")
        ->assertOk()
        ->assertSee('Amir Hakimi')
        ->assertSee('Bee Tan')
        ->assertSee('Awaiting CSV')
        ->assertSee('Completed');
});

it('lets the owning lecturer import UCred CSV marks for their own cohort while blocking other lecturers (D-78)', function () {
    [$o, , , $people] = runningCohort();
    $csv = csvOf($o, array_map(fn ($u) => row($o, $u), $people));

    // Another lecturer cannot upload UCred CSV for Aina's offering
    $this->actingAs($this->lim)->post('/ucreds/check', [
        'offering_id' => $o,
        'kind' => 'results',
        'file' => UploadedFile::fake()->createWithContent('other.csv', $csv),
    ])->assertForbidden();

    // Owning lecturer uploads and commits UCred CSV directly; no post-import DD verification task is opened
    $this->actingAs($this->aina)->post('/ucreds/check', [
        'offering_id' => $o,
        'kind' => 'results',
        'file' => UploadedFile::fake()->createWithContent('aina.csv', $csv),
    ])->assertRedirect();
    $imp = importId();
    $this->actingAs($this->aina)->post("/ucreds/imports/$imp/stage")->assertSessionHasNoErrors();

    expect(DB::table('assessment_results')->where('status', 'verified')->count())->toBe(9)
        ->and(DB::table('enrolments')->where('offering_id', $o)->where('status', 'completed')->count())->toBe(3)
        ->and(DB::table('tasks')->where('kind', 'verify_results')->whereNull('completed_at')->exists())->toBeFalse();
});

it('gives no pass for progress or attendance alone (FR-121)', function () {
    [$o, , , $people] = runningCohort();
    upload($o, csvOf($o, [
        row($o, $people[0], ['progress_percent' => '100', 'modules_completed' => '2']),
        row($o, $people[1], ['module1_mark' => '10', 'module2_mark' => '10', 'project_mark' => '10', 'progress_percent' => '100']),
    ]));
    stageFile(importId());
    $bee = DB::table('enrolments')->where('user_id', $people[1]->id)->where('offering_id', $o)->value('id');
    expect(DB::table('module_achievements')->where('enrolment_id', $bee)->count())->toBe(0)
        ->and(DB::table('enrolments')->where('id', $bee)->value('status'))->toBe('enrolled'); // 100% progress, marks below the pass mark
});

it('keeps a cohort\'s marks ledger to its own lecturer and authorised faculty/CODL', function () {
    [$o] = runningCohort();
    $this->actingAs($this->aina)->get("/offerings/$o/marks")->assertOk();
    $this->actingAs($this->lim)->get("/offerings/$o/marks")->assertNotFound();
    $this->actingAs($this->amir)->get("/offerings/$o/marks")->assertForbidden();
});

// ---- integrity cases (FR-122)

it('holds the results of a flagged participant, which cannot be verified until the case is resolved (FR-122)', function () {
    [$o, , , $people] = runningCohort();
    $bee = DB::table('enrolments')->where('user_id', $people[1]->id)->where('offering_id', $o)->value('id');
    $case = DB::table('integrity_cases')->insertGetId([
        'offering_id' => $o,
        'enrolment_id' => $bee,
        'opened_by' => $this->aina->id,
        'reason' => 'Two identical project files',
        'status' => 'open',
        'created_at' => now(),
    ]);

    upload($o, csvOf($o, array_map(fn ($u) => row($o, $u), $people)));
    stageFile(importId());

    // Bee is held due to open integrity case while Amir & Cee are verified and completed
    expect(DB::table('assessment_results')->where('enrolment_id', $bee)->pluck('status')->unique()->all())->toBe(['held'])
        ->and(DB::table('assessment_results')->where('status', 'verified')->count())->toBe(6)
        ->and(DB::table('enrolments')->where('id', $bee)->value('status'))->toBe('enrolled');

    $this->actingAs($this->hakim)->post("/results/$o/cases/$case/resolve", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->hakim)->post("/results/$o/cases/$case/resolve", ['reason' => 'Cleared after an interview'])->assertSessionHasNoErrors();
    expect(DB::table('assessment_results')->where('enrolment_id', $bee)->pluck('status')->unique()->all())->toBe(['provisional']);
    verifyAll($o);
    expect(DB::table('assessment_results')->where('enrolment_id', $bee)->pluck('status')->unique()->all())->toBe(['verified']);
});

// ---- verification engine & PTj scope (FR-123, FR-124, FR-126)

it('scopes the results overview by PTj and records verification metadata and audit logs (FR-123)', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people);

    $this->actingAs($this->amir)->get('/results')->assertForbidden();
    $this->actingAs($this->aina)->get('/results')->assertForbidden();
    $fke = User::create(['name' => 'Dean FKE', 'email' => 'fke@utem.example.test']);
    $fke->roleAssignments()->create(['role' => 'deputy_dean', 'scope_type' => 'ptj', 'ptj_id' => DB::table('ptjs')->where('code', 'FTKE')->value('id')]);
    $this->actingAs($fke)->get('/results')->assertOk()->assertDontSee('Software Testing');

    $counts = verifyAll($o);
    $r = DB::table('assessment_results')->where('status', 'verified')->first();
    expect($counts['verified'])->toBe(9)
        ->and(DB::table('assessment_results')->where('status', 'verified')->count())->toBe(9)
        ->and($r->verified_by)->toBe($this->hakim->id)->and($r->verified_at)->not->toBeNull()->and($r->verification_evidence)->toContain('proctoring')
        ->and(DB::table('audit_events')->where('action', 'results.verified')->exists())->toBeTrue();
});

it('shows the deputy dean cohort results overview and detailed marks summary (FR-124)', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people, [$people[1]->id => ['module2_mark' => '40']]);
    verifyAll($o);
    $this->actingAs($this->hakim)->get("/offerings/$o/marks")->assertOk()->assertSee('Marks Imported')->assertSee('Average Mark')->assertSee('Bee Tan')->assertSee('40');
    $this->actingAs($this->hakim)->get('/results')->assertOk()->assertSee('Software Testing')->assertSee('Running');
});

it('creates module badges for the modules met and none for a module not met, but no credential (FR-126, BR-20)', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people, [$people[1]->id => ['module2_mark' => '40']]); // Bee fails module 2
    $counts = verifyAll($o);
    expect($counts['verified'])->toBe(9)->and($counts['badges'])->toBe(5);
    $bee = DB::table('enrolments')->where('user_id', $people[1]->id)->where('offering_id', $o)->value('id');
    $amir = DB::table('enrolments')->where('user_id', $this->amir->id)->where('offering_id', $o)->value('id');
    expect(DB::table('module_achievements')->where('enrolment_id', $bee)->count())->toBe(1)->and(DB::table('module_achievements')->where('enrolment_id', $amir)->count())->toBe(2)
        ->and(DB::table('digital_badges')->count())->toBe(5)->and(DB::table('digital_badges')->value('code'))->toStartWith('B-'.now()->year.'-')
        ->and(DB::table('enrolments')->whereIn('status', ['completed'])->count())->toBe(0); // verifying does not complete the micro-credential (D-15)
});

it('verifies one module at a time (FR-124)', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people);
    $m1 = DB::table('mc_modules')->where('seq', 1)->where('mc_version_id', DB::table('offerings')->find($o)->mc_version_id)->value('id');
    verifyAll($o, ['scopes' => ['m'.$m1]]);
    expect(DB::table('assessment_results')->where('status', 'verified')->count())->toBe(3)->and(DB::table('assessment_results')->where('status', 'provisional')->count())->toBe(6)
        ->and(DB::table('module_achievements')->count())->toBe(3);
    verifyAll($o);
    expect(DB::table('assessment_results')->where('status', 'verified')->count())->toBe(9)->and(DB::table('module_achievements')->count())->toBe(6);
});

it('does not let someone verify results they entered themselves (FR-14)', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people);
    DB::table('assessment_results')->limit(1)->update(['entered_by' => $this->hakim->id]);
    expect(fn () => verifyAll($o))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(DB::table('assessment_results')->where('status', 'verified')->count())->toBe(0);
});

// ---- change after verification (FR-125)

it('never overwrites a verified result: the lecturer asks for a change and the deputy dean decides (FR-125)', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people, [$people[1]->id => ['module2_mark' => '40']]);
    verifyAll($o);
    $bee = DB::table('enrolments')->where('user_id', $people[1]->id)->where('offering_id', $o)->value('id');
    $res = DB::table('assessment_results')->where('enrolment_id', $bee)->where('assessment_component_id', DB::table('assessment_components')->where('csv_key', 'module2_mark')->value('id'))->first();

    $this->actingAs($this->aina)->post("/offerings/$o/results", ['action' => 'save', 'score' => [$bee => [$res->assessment_component_id => '99']]])->assertNotFound();
    expect((float) DB::table('assessment_results')->find($res->id)->score)->toBe(40.0); // untouched
    $this->actingAs($this->aina)->post("/results/{$res->id}/change", ['new_score' => '55', 'reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->aina)->post("/results/{$res->id}/change", ['new_score' => '155', 'reason' => 'Marking error'])->assertSessionHasErrors('new_score');
    $this->actingAs($this->aina)->post("/results/{$res->id}/change", ['new_score' => '55', 'reason' => 'Marking error found on re-check'])->assertSessionHasNoErrors();
    $q = DB::table('result_change_requests')->first();
    expect($q->status)->toBe('requested')->and(DB::table('tasks')->where('kind', 'result_change')->whereNull('completed_at')->exists())->toBeTrue();

    $this->actingAs($this->hakim)->post("/results/$o/changes/{$q->id}", ['decision' => 'approve', 'note' => ''])->assertSessionHasErrors('note');
    $this->actingAs($this->hakim)->post("/results/$o/changes/{$q->id}", ['decision' => 'approve', 'note' => 'Checked against the script'])->assertSessionHasNoErrors();
    $rev = DB::table('assessment_result_revisions')->first();
    expect((float) DB::table('assessment_results')->find($res->id)->score)->toBe(55.0)->and((float) $rev->old_score)->toBe(40.0)->and((float) $rev->new_score)->toBe(55.0)->and($rev->approved_by)->toBe($this->hakim->id)
        ->and(DB::table('audit_events')->where('action', 'result.change_approved')->exists())->toBeTrue()
        ->and(DB::table('module_achievements')->where('enrolment_id', $bee)->count())->toBe(2) // the module is now met, so its badge is created
        ->and(DB::table('tasks')->where('kind', 'result_change')->whereNull('completed_at')->exists())->toBeFalse();
});

it('does not let the requester approve a change, and can reject one', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people);
    verifyAll($o);
    $res = DB::table('assessment_results')->first();
    DB::table('result_change_requests')->insert(['assessment_result_id' => $res->id, 'new_score' => 10, 'reason' => 'Self service', 'requested_by' => $this->hakim->id, 'created_at' => now()]);
    $q = DB::table('result_change_requests')->first();
    $this->actingAs($this->hakim)->post("/results/$o/changes/{$q->id}", ['decision' => 'approve', 'note' => 'Approving my own'])->assertForbidden();
    $this->actingAs($this->aina)->post("/results/{$res->id}/change", ['new_score' => '60', 'reason' => 'Please raise it'])->assertSessionHasNoErrors();
    $q2 = DB::table('result_change_requests')->orderByDesc('id')->first();
    $this->actingAs($this->hakim)->post("/results/$o/changes/{$q2->id}", ['decision' => 'reject', 'note' => 'The script shows 70, no change'])->assertSessionHasNoErrors();
    expect(DB::table('result_change_requests')->find($q2->id)->status)->toBe('rejected')->and(DB::table('assessment_result_revisions')->count())->toBe(0);
});

// ---- badge import (FR-115)

it('matches an imported UCreds badge to a verified achievement and flags one without (FR-115)', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people, [$people[1]->id => ['module2_mark' => '40']]);
    verifyAll($o);
    $badge = fn (User $u, int $m, string $id) => ['learner_id' => $u->institution_id, 'enrolment_id' => eref($o, $u), 'module_no' => (string) $m, 'badge_id' => $id, 'badge_url' => "https://ucreds.example.test/b/$id", 'badge_date' => '2026-12-01'];
    $csv = implode(',', Template::BADGES)."\r\n";
    foreach ([$badge($this->amir, 1, 'UC-1'), $badge($people[1], 2, 'UC-2'), $badge($people[2], 1, 'UC-3')] as $r) {
        $csv .= implode(',', $r)."\r\n";
    }
    upload($o, $csv, 'badges');
    $id = importId();
    expect(DB::table('import_row_errors')->where('import_file_id', $id)->value('message'))->toContain('no verified achievement for this module'); // Bee did not meet module 2
    stageFile($id);
    $amirAch = DB::table('module_achievements')->where('enrolment_id', DB::table('enrolments')->where('user_id', $this->amir->id)->value('id'))->orderBy('id')->first();
    expect(DB::table('digital_badges')->where('module_achievement_id', $amirAch->id)->value('external_id'))->toBe('UC-1')
        ->and(DB::table('digital_badges')->whereNotNull('external_id')->count())->toBe(2)->and(DB::table('audit_events')->where('action', 'badges.imported')->exists())->toBeTrue();
    $amirEnr = eid($o, $this->amir);
    $this->actingAs($this->amir)->get("/my-learning/$amirEnr?tab=results")->assertOk()->assertSee('UC-1');
});

it('rejects a badge row with a bad link, date or module', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people);
    verifyAll($o);
    $csv = implode(',', Template::BADGES)."\r\n".implode(',', [$this->amir->institution_id, eref($o, $this->amir), '9', '', 'http://insecure.example.test/b', '01/12/2026'])."\r\n";
    upload($o, $csv, 'badges');
    $m = DB::table('import_row_errors')->value('message');
    expect($m)->toContain('module_no must be a whole number from 1 to 2')->toContain('badge_id is required')->toContain('badge_url must be an https link')->toContain('badge_date must be an ISO 8601 date');
});

// ---- the participant sees verified results only (FR-128)

it('shows the participant verified results only, with badges (FR-128)', function () {
    [$o, $v1, , $people] = runningCohort();
    submittedResults($o, $people);
    $enrId = DB::table('enrolments')->where('offering_id', $o)->where('user_id', $this->amir->id)->value('id');

    $this->actingAs($this->amir)->get("/my-results/$enrId")
        ->assertRedirect(route('my-learning.show', ['enrolment' => $enrId, 'tab' => 'results']));
    $this->actingAs($this->amir)->get("/my-learning/$enrId?tab=results")
        ->assertOk()
        ->assertSee('Awaiting UCred CSV')
        ->assertDontSee('Not passed')
        ->assertDontSee('>70<', false);

    verifyAll($o);

    // Legacy listing route redirects to Learner MC Hub
    $this->actingAs($this->amir)->get('/my-results')->assertRedirect();
    $this->actingAs($this->amir)->get('/my-learning')
        ->assertOk()
        ->assertSee('My Micro-Credentials')
        ->assertDontSee('Bee Tan');

    // Dedicated Learner Hub Results tab displays breakdown and verified scores
    $this->actingAs($this->amir)->get("/my-learning/$enrId?tab=results")
        ->assertOk()
        ->assertSee('70')
        ->assertSee('Passed')
        ->assertSee('Module Breakdown &amp; Digital Badges', false)
        ->assertSee('90%')
        ->assertDontSee('Bee Tan');

    // Access control: non-students forbidden, other student cannot view
    $this->actingAs($this->aina)->get('/my-results')->assertForbidden();
    $this->actingAs($this->aina)->get("/my-results/$enrId")->assertForbidden();
    $this->actingAs($people[1])->get("/my-results/$enrId")->assertForbidden();
});

it('displays an overview learning table and navigates to the learner results tab', function () {
    [$o, $v1, , $people] = runningCohort();
    submittedResults($o, $people);
    verifyAll($o);

    $title = DB::table('mc_versions')->where('id', $v1)->value('name_en');
    $enrId = DB::table('enrolments')->where('offering_id', $o)->where('user_id', $this->amir->id)->value('id');

    $res = $this->actingAs($this->amir)->get('/my-learning');
    $res->assertOk()
        ->assertSee('My Micro-Credentials')
        ->assertSee('learner-mcs-table')
        ->assertSee($title)
        ->assertSee(route('my-learning.show', $enrId), false);

    $resDetail = $this->actingAs($this->amir)->get("/my-learning/$enrId?tab=results");
    $resDetail->assertOk()
        ->assertSee($title)
        ->assertSee('Assessment Results &amp; Weighted Calculation', false);
});

// ---- the assessment plan (FR-119)

it('takes the mark column, maximum and pass mark from the proposal and blocks a pass mark above the maximum (FR-39, FR-119)', function () {
    $id = completeUmc();
    $c = DB::table('assessment_components')->where('mc_version_id', $id)->value('id');
    $this->actingAs($this->aina)->post("/proposals/$id/assessment", ['rows' => [$c => ['name_en' => 'Project', 'weight_percent' => '100', 'csv_key' => 'project_mark', 'max_mark' => '80', 'pass_mark' => '40']]]);
    $row = DB::table('assessment_components')->find($c);
    expect($row->csv_key)->toBe('project_mark')->and((float) $row->max_mark)->toBe(80.0)->and((float) $row->pass_mark)->toBe(40.0);
    $this->actingAs($this->aina)->post("/proposals/$id/assessment", ['rows' => [$c => ['name_en' => 'Project', 'weight_percent' => '100', 'csv_key' => 'Bad Key!', 'max_mark' => '80', 'pass_mark' => '99']]]);
    $row = DB::table('assessment_components')->find($c);
    expect($row->csv_key)->toBeNull()->and((float) $row->pass_mark)->toBe(80.0)->and(Template::key($row))->toBe('project_mark'); // the pass mark is held at the maximum; the key is made from the name
});

it('revokes module achievement and badge when score lowered below pass mark and notifies learner', function () {
    [$o, , , $people] = runningCohort();
    submittedResults($o, $people);
    verifyAll($o);

    $bee = DB::table('enrolments')->where('user_id', $people[1]->id)->where('offering_id', $o)->value('id');
    expect(DB::table('module_achievements')->where('enrolment_id', $bee)->count())->toBe(2);

    $comp1 = DB::table('assessment_components')->where('csv_key', 'module1_mark')->value('id');
    $res1 = DB::table('assessment_results')->where('enrolment_id', $bee)->where('assessment_component_id', $comp1)->first();

    // Lecturer requests lowering score below pass mark (e.g. to 30)
    $this->actingAs($this->aina)->post("/results/{$res1->id}/change", ['new_score' => '30', 'reason' => 'Plagiarism found after re-check'])
        ->assertSessionHasNoErrors();
    $q = DB::table('result_change_requests')->where('assessment_result_id', $res1->id)->orderByDesc('id')->first();

    // Deputy dean approves change
    $this->actingAs($this->hakim)->post("/results/$o/changes/{$q->id}", ['decision' => 'approve', 'note' => 'Penalty confirmed'])
        ->assertSessionHasNoErrors();

    // Module 1 achievement and badge revoked
    expect(DB::table('module_achievements')->where('enrolment_id', $bee)->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'achievement.revoked')->exists())->toBeTrue()
        ->and(DB::table('notifications')->where('user_id', $people[1]->id)->whereIn('template_key', ['results.changed', 'results.verified'])->exists())->toBeTrue();
});

it('displays Not passed on student results view when verified score is below pass mark', function () {
    [$o, , , $people] = runningCohort();
    $student = $people[0];
    submittedResults($o, $people, [$student->id => ['module1_mark' => '25', 'module2_mark' => '30', 'project_mark' => '20']]);
    verifyAll($o);
    $enrId = eid($o, $student);

    $this->actingAs($student)->get("/my-learning/$enrId?tab=results")
        ->assertOk()
        ->assertSee('Not passed')
        ->assertDontSee('>Passed<', false);
});

it('verifies a single finished module for badge awards while later modules have blank marks', function () {
    [$o, , , $people] = runningCohort();
    $versionId = DB::table('offerings')->find($o)->mc_version_id;
    $mod1 = DB::table('mc_modules')->where('mc_version_id', $versionId)->where('seq', 1)->first();
    $comp1 = DB::table('assessment_components')->where('mc_version_id', $versionId)->where('mc_module_id', $mod1->id)->first();

    foreach ($people as $u) {
        DB::table('assessment_results')->insert([
            'enrolment_id' => eid($o, $u),
            'assessment_component_id' => $comp1->id,
            'score' => 78,
            'source' => 'import',
            'entered_by' => $this->aina->id,
            'status' => 'provisional',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // Verify Module 1 only -> module badges are awarded immediately while later modules stay ungraded
    $counts = verifyAll($o, ['scopes' => ["m{$mod1->id}"]]);

    expect($counts['verified'])->toBe(3)
        ->and(DB::table('module_achievements')->where('mc_module_id', $mod1->id)->count())->toBe(3)
        ->and(DB::table('digital_badges')->count())->toBe(3)
        ->and(DB::table('assessment_results')->where('assessment_component_id', '!=', $comp1->id)->count())->toBe(0);
});
