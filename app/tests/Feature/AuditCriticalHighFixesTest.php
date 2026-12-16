<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Achievement\Completion;
use App\Modules\CreditBank\CreditLedger;
use App\Modules\Enrolment\Enrolments;
use App\Modules\Notifications\Notifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['mcms.stub_idp' => true]);
    $this->seed(DatabaseSeeder::class);
});

it('DEF-01: creates an offering with a non-self facilitator without SQL error and notifies invitee cleanly', function () {
    [$v] = approvedV1();
    $lim = userLim();

    $res = $this->actingAs(userAina())->post('/offerings', [
        'mc_version_id' => $v,
        'cohort_name' => 'FAC-INVITE-01',
        'start_date' => today()->addDays(15)->toDateString(),
        'end_date' => today()->addDays(45)->toDateString(),
        'reg_opens_on' => today()->toDateString(),
        'reg_closes_on' => today()->addDays(14)->toDateString(),
        'delivery_mode' => 'online',
        'capacity' => 40,
        'fee' => 0,
        'assigned_facilitators' => [$lim->id],
    ]);

    $res->assertRedirect();
    $res->assertSessionHasNoErrors();

    $offeringId = (int) DB::table('offerings')->where('cohort_name', 'FAC-INVITE-01')->value('id');
    expect($offeringId)->toBeGreaterThan(0);

    $invite = DB::table('offering_facilitators')
        ->where('offering_id', $offeringId)
        ->where('user_id', $lim->id)
        ->first();
    expect($invite)->not->toBeNull();
    expect($invite->status)->toBe('invited');

    $notif = DB::table('notifications')
        ->where('user_id', $lim->id)
        ->where('template_key', 'facilitator.invited')
        ->first();
    expect($notif)->not->toBeNull();
    expect($notif->status)->toBe('sent');
    expect(Notifier::linkFor('facilitator.invited', $lim))->toBe('/reviews');
});

it('DEF-02: completes a newly created MCE on verified assessment marks and issues non-credit credential and MMS', function () {
    $v = newOwn(20, 'no'); // MCE (< 40 SLT, non-credit)
    // Add one MCE assessment component directly (MCE hides Modules tab and has only a hidden backing module)
    $hiddenModId = DB::table('mc_modules')->where('mc_version_id', $v)->value('id');
    $compId = DB::table('assessment_components')->insertGetId([
        'mc_version_id' => $v,
        'mc_module_id' => $hiddenModId,
        'name_en' => 'Executive Practical Assessment',
        'csv_key' => 'exec_practical',
        'weight_percent' => 100,
        'max_mark' => 100,
        'pass_mark' => 50,
    ]);
    DB::table('mc_versions')->where('id', $v)->update(['status' => 'approved']);

    $o = DB::table('offerings')->insertGetId([
        'mc_version_id' => $v,
        'cohort_name' => 'MCE-COMP-01',
        'start_date' => today()->subDays(5)->toDateString(),
        'end_date' => today()->addDays(25)->toDateString(),
        'delivery_mode' => 'online',
        'capacity' => 30,
        'reg_opens_on' => today()->subDays(15)->toDateString(),
        'reg_closes_on' => today()->subDays(6)->toDateString(),
        'fee' => 0,
        'status' => 'running',
        'created_by' => userAina()->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $amir = userAmir();
    $enrolId = DB::table('enrolments')->insertGetId([
        'reference' => 'ENR-MCE-TEST-1',
        'user_id' => $amir->id,
        'offering_id' => $o,
        'mc_version_id' => $v,
        'status' => 'enrolled',
        'fee_amount' => 0,
        'ack_text' => 'Test ack',
        'ack_versions' => '{}',
        'modules_completed' => 0,
        'status_changed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    // Run the full lecturer UCred CSV check + commit workflow for the MCE cohort
    $csv = csvOf($o, [row($o, $amir, ['modules_completed' => '0', 'exec_practical' => '88'])]);
    $this->actingAs(userAina())->post('/ucreds/check', [
        'offering_id' => $o,
        'kind' => 'results',
        'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent("results-$o.csv", $csv),
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs(userAina())->post('/ucreds/imports/'.importId().'/stage')
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $check = Completion::check($enrolId);
    expect($check['met'])->toBeTrue();
    expect(collect($check['items'])->every('ok'))->toBeTrue();

    expect(DB::table('enrolments')->where('id', $enrolId)->value('status'))->toBe('completed');
    $cred = DB::table('credentials')->where('enrolment_id', $enrolId)->first();
    expect($cred)->not->toBeNull();
    // Non-credit MCE must NOT generate an ACR
    expect(DB::table('acrs')->where('user_id', $amir->id)->where('mc_version_id', $v)->exists())->toBeFalse();

    $this->actingAs($amir)->get("/my-credentials/{$cred->id}/mms")->assertOk();
});

it('DEF-03: allows a learner to re-enrol in a cohort after withdrawing without duplicate-key 500', function () {
    [$o, $v] = openCohort(['fee' => 0]);
    $amir = userAmir();

    // First enrolment + withdrawal
    $e1 = DB::table('enrolments')->insertGetId([
        'reference' => 'ENR-RE-001',
        'user_id' => $amir->id,
        'offering_id' => $o,
        'mc_version_id' => $v,
        'status' => 'withdrawn',
        'withdraw_reason' => 'Schedule clash',
        'fee_amount' => 0,
        'ack_text' => 'Old ack',
        'ack_versions' => '{}',
        'status_changed_at' => now()->subDay(),
        'created_at' => now()->subDays(2),
        'updated_at' => now()->subDay(),
    ]);

    // Step 1 + Step 2: Re-enrol in the exact same cohort
    $this->actingAs($amir)->post("/register/$o/eligibility", ['phone' => '012-3456789', 'prerequisites_ok' => 1])
        ->assertRedirect("/register/$o")
        ->assertSessionHasNoErrors();

    $res = $this->actingAs($amir)->post("/register/$o/acknowledge", ['ack_statement' => 1, 'pdpa' => 1]);
    $res->assertRedirect("/register/$o");
    $res->assertSessionHasNoErrors();

    $row = DB::table('enrolments')->find($e1);
    expect($row->status)->toBe('enrolled');
    expect($row->withdraw_reason)->toBeNull();
    expect(DB::table('enrolment_status_log')
        ->where('enrolment_id', $e1)
        ->where('from_status', 'withdrawn')
        ->where('to_status', 'registered')
        ->exists())->toBeTrue();
});

it('DEF-04 & DEF-06: lets Records Custodian inspect credentials missing statement key and open MMS and record sheet', function () {
    [$v] = approvedV1();
    $o = newCohort($v, ['cohort_name' => 'CRED-CUST-01']);
    $amir = userAmir();
    $enrolId = DB::table('enrolments')->insertGetId([
        'reference' => 'ENR-CUST-001',
        'user_id' => $amir->id,
        'offering_id' => $o,
        'mc_version_id' => $v,
        'status' => 'completed',
        'fee_amount' => 0,
        'ack_text' => 'Ack',
        'ack_versions' => '{}',
        'status_changed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $credId = DB::table('credentials')->insertGetId([
        'enrolment_id' => $enrolId,
        'number' => 'UTEM-MC-2026-9999',
        'public_code' => 'CUST9-99999',
        'status' => 'valid',
        // Minimal JSON intentionally omitting "statement" and "holder" keys (reproduces DEF-04)
        'content' => json_encode(['name' => ['en' => 'Cloud Native Dev'], 'issued' => today()->toDateString()]),
        'jwt' => 'header.payload.signature',
        'kid' => 'key-test-1',
        'issued_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $custodian = userHasnah();
    $this->actingAs($custodian)->get("/credentials/$credId")->assertOk()->assertSee('UTEM-MC-2026-9999');
    $this->actingAs($custodian)->get("/credentials/$credId/mms")->assertOk();
    $this->actingAs($custodian)->get("/credentials/$credId/sheet")->assertOk();
});

it('DEF-05: routes DD from /results/{id} to /offerings/{id}/marks with pending mark change approval UI', function () {
    [$v] = approvedV1();
    $o = newCohort($v, ['cohort_name' => 'MARKS-DD-01']);
    DB::table('offerings')->where('id', $o)->update(['status' => 'running']);
    $compId = (int) DB::table('assessment_components')->where('mc_version_id', $v)->value('id');
    $amir = userAmir();
    $enrolId = DB::table('enrolments')->insertGetId([
        'reference' => 'ENR-DDM-1',
        'user_id' => $amir->id,
        'offering_id' => $o,
        'mc_version_id' => $v,
        'status' => 'enrolled',
        'fee_amount' => 0,
        'ack_text' => 'Ack',
        'ack_versions' => '{}',
        'status_changed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $resId = DB::table('assessment_results')->insertGetId([
        'enrolment_id' => $enrolId,
        'assessment_component_id' => $compId,
        'score' => 70,
        'source' => 'csv',
        'status' => 'verified',
        'verified_by' => userAina()->id,
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Lecturer requests a mark change
    $this->actingAs(userAina())->post("/results/$resId/change", [
        'new_score' => 82,
        'reason' => 'Corrected quiz transcription error from UCred export',
    ])->assertRedirect(route('offerings.marks', $o));

    $chg = DB::table('result_change_requests')->where('assessment_result_id', $resId)->first();
    expect($chg)->not->toBeNull();

    // Task points to /offerings/{o}/marks (not broken /results/{o})
    $task = DB::table('tasks')->where('kind', 'result_change')->orderByDesc('id')->first();
    expect($task)->not->toBeNull();
    expect($task->link)->toBe(route('offerings.marks', $o, false));

    // Legacy /results/{o} still redirects cleanly for DD
    $this->actingAs(userHakim())->get("/results/$o")->assertRedirect(route('offerings.marks', $o));

    // DD sees pending mark change request on /offerings/{o}/marks and approves it without 500
    $this->actingAs(userHakim())->get(route('offerings.marks', $o))
        ->assertOk()
        ->assertSee('Pending Mark Change Requests')
        ->assertSee('Corrected quiz transcription error from UCred export');

    $this->actingAs(userHakim())->post("/results/$o/changes/{$chg->id}", [
        'decision' => 'approve',
        'note' => 'Verified against raw quiz script',
    ])->assertRedirect(route('offerings.marks', $o));

    expect((float) DB::table('assessment_results')->where('id', $resId)->value('score'))->toBe(82.0);
    // /results index reflects D-78 copy (no stale "stay provisional until you verify" text)
    $this->actingAs(userHakim())->get('/results')
        ->assertOk()
        ->assertDontSee('stay provisional until you verify');
});

it('DEF-07: renders /equivalences Propose Equivalence pane with hidden attribute instead of inline display:none', function () {
    $html = $this->actingAs(userAina())->get('/equivalences')->assertOk()->getContent();
    expect($html)->toContain('data-pane="propose" hidden');
    expect($html)->not->toContain('data-pane="propose" style="display:none"');
});

it('DEF-08: handles curriculum placement and prerequisite additions without undefined array key or duplicate 500 errors', function () {
    $progId = (int) DB::table('programmes')->value('id');
    $courses = DB::table('parent_courses')->orderBy('id')->limit(2)->pluck('id')->all();
    expect(count($courses))->toBe(2);

    $verId = DB::table('programme_versions')->insertGetId([
        'programme_id' => $progId,
        'academic_session' => 'TEST-2029/2030',
        'version_label' => 'Session TEST-2029/2030',
        'total_credits' => 120,
        'status' => 'draft',
        'created_by' => userHakim()->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // First placement without credits_override input (previously crashed with Undefined array key)
    $this->actingAs(userHakim())->post("/programme-versions/$verId/placements", [
        'parent_course_id' => $courses[0],
        'year_no' => 1,
        'semester_no' => 1,
        'component_code' => 'P',
        'requirement_type' => 'required',
    ])->assertRedirect()->assertSessionHasNoErrors();

    // Duplicate placement returns validation error, not 500
    $this->actingAs(userHakim())->post("/programme-versions/$verId/placements", [
        'parent_course_id' => $courses[0],
        'year_no' => 1,
        'semester_no' => 2,
        'component_code' => 'P',
        'requirement_type' => 'required',
    ])->assertRedirect()->assertSessionHasErrors('parent_course_id');

    // First prerequisite without min_grade input (previously crashed with Undefined array key)
    $this->actingAs(userHakim())->post("/programme-versions/$verId/prerequisites", [
        'parent_course_id' => $courses[1],
        'prerequisite_course_id' => $courses[0],
    ])->assertRedirect()->assertSessionHasNoErrors();

    // Duplicate prerequisite returns validation error, not 500
    $this->actingAs(userHakim())->post("/programme-versions/$verId/prerequisites", [
        'parent_course_id' => $courses[1],
        'prerequisite_course_id' => $courses[0],
    ])->assertRedirect()->assertSessionHasErrors('prerequisite_course_id');
});

it('DEF-09: blocks premature redemption during under_eval and renders staff ACR evidence without student-only /my-credit redirect', function () {
    $dep = deposited();
    $bits = bits();
    $courseId = (int) DB::table('parent_courses')->where('programme_id', $bits->id)->value('id');
    $acr = DB::table('acrs')->find($dep->acr_id);

    $appId = DB::table('transfer_applications')->insertGetId([
        'reference' => 'TR-DEF09-001',
        'user_id' => $acr->user_id,
        'applied_by' => $acr->user_id,
        'applied_at' => now(),
        'programme_id' => $bits->id,
        'status' => 'under_eval',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $lineId = DB::table('transfer_lines')->insertGetId([
        'transfer_application_id' => $appId,
        'abc_deposit_id' => $dep->id,
        'acr_id' => $acr->id,
        'mc_version_id' => $acr->mc_version_id,
        'parent_course_id' => $courseId,
        'target_version' => (string) ($bits->curriculum_version ?? '2025/2026'),
        'source_version_no' => 1,
        'credits_requested' => $acr->credits,
        'credits_approved' => 0,
        'decision' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Simulate deposit already provisional from another application while this application is under_eval
    DB::table('abc_deposits')->where('id', $dep->id)->update(['credit_status' => 'provisional']);

    // 1. Single Redemption form must NOT render on /transfers/{id} while under_eval
    $this->actingAs(userZulkifli())->get("/transfers/{$appId}")
        ->assertOk()
        ->assertDontSee('Single Redemption (Programme Completion / Withdrawal)')
        ->assertDontSee('/my-credit/');

    // 2. Direct POST /transfers/redeem-bulk while under_eval is rejected with 422
    $this->actingAs(userZulkifli())->post('/transfers/redeem-bulk', [
        'line_ids' => [$lineId],
        'evidence_ref' => 'SEN-TEST-01',
        'what' => 'completed',
    ])->assertStatus(422);

    // 3. Staff requesting ACR document by reference gets 200 OK evidence view, NOT a 302 to student-only /my-credit/{id}
    $this->actingAs(userFarid())->get('/transfers/'.$appId.'/document/'.rawurlencode((string) $acr->reference).'?embed=1')
        ->assertOk();
});

it('DEF-10: removes #theme-toggle-btn and enforces data-theme="light" on public and authenticated layouts', function () {
    $this->get('/public')
        ->assertOk()
        ->assertSee('data-theme="light"', false)
        ->assertDontSee('id="theme-toggle-btn"', false);

    $this->actingAs(userAmir())->get('/tasks')
        ->assertOk()
        ->assertSee('data-theme="light"', false)
        ->assertDontSee('id="theme-toggle-btn"', false);
});

it('DEF-12: removes P1-P8 and (D-52) leaks across retention, cohort trace, pathways, and user admin', function () {
    $this->actingAs(userFarid())->get('/records/retention')
        ->assertOk()
        ->assertDontSee('P1 (Penyelaras')
        ->assertDontSee('P6/P7')
        ->assertDontSee('(P6)')
        ->assertDontSee('(P7)');

    [$v] = approvedV1();
    $oId = newCohort($v, ['cohort_name' => 'TRACE-D64-01']);
    $this->actingAs(userHasnah())->get("/records/cohort/$oId")
        ->assertOk()
        ->assertDontSee('P1 / P2')
        ->assertDontSee('P6 / P7');

    $bits = bits();
    $pwId = DB::table('pathways')->insertGetId([
        'reference' => 'PW-D64-TEST-01',
        'programme_id' => $bits->id,
        'version_no' => 1,
        'status' => 'published',
        'created_by' => userHakim()->id,
        'approved_by' => userZulkifli()->id,
        'approved_on' => today()->toDateString(),
        'approval_ref' => 'SEN-2026-D64',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $this->actingAs(userHakim())->get("/pathways/$pwId")
        ->assertOk()
        ->assertDontSee('(P1 Coordinator)')
        ->assertDontSee('(P2 Faculty Rep)')
        ->assertDontSee('(P3/P4 Assessor)');

    $this->get("/public/pathways/$pwId/print?doc_lang=en")
        ->assertOk()
        ->assertDontSee('Komponen Program')
        ->assertDontSee('Jumlah Kredit Bergraduat')
        ->assertDontSee('(P1 Coordinator)');

    // UserAdmin SoD error message must not leak "(D-52)"
    $res = $this->actingAs(userFarid())->post('/admin/users/'.userAina()->id.'/roles', [
        'role' => 'deputy_dean',
        'scope_type' => 'ptj',
        'ptj_id' => DB::table('ptjs')->where('code', 'FTMK')->value('id'),
        'valid_from' => today()->toDateString(),
        'reason' => 'Testing SoD message',
    ]);
    $res->assertSessionHasErrors('role');
    $roleErr = implode(' ', session('errors')->get('role'));
    expect($roleErr)->not->toContain('(D-52)');
});

it('DEF-13: renders Bahasa Melayu validation messages when locale is ms on /transfer and /proposals', function () {
    $amir = userAmir();
    $amir->update(['locale' => 'ms']);

    $transferRes = $this->actingAs($amir)->withSession(['ui_lang' => 'ms'])->post('/transfer', [
        'programme_id' => DB::table('programmes')->value('id'),
    ]);
    $transferRes->assertSessionHasErrors(['deposits', 'course']);
    $transferMsgs = implode(' ', session('errors')->all());
    expect($transferMsgs)->toContain('Pilih kredit yang ingin anda gunakan.');
    expect($transferMsgs)->toContain('Ruangan kursus sasaran diperlukan.');
    expect($transferMsgs)->not->toContain('field is required');
    expect($transferMsgs)->not->toContain('Choose the credit');

    $aina = userAina();
    $aina->update(['locale' => 'ms']);
    $propRes = $this->actingAs($aina)->withSession(['ui_lang' => 'ms'])->post('/proposals', [
        'origin' => 'own',
        'proposal_type' => 'new',
        'ptj_id' => DB::table('ptjs')->where('code', 'FTMK')->value('id'),
        'name_en' => '',
    ]);
    $propRes->assertSessionHasErrors('name_en');
    $propMsgs = implode(' ', session('errors')->all());
    expect($propMsgs)->toContain('Ruangan tajuk Bahasa Inggeris diperlukan.');
    expect($propMsgs)->not->toContain('The name en field is required');
});
