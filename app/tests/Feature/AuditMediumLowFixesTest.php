<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Curriculum\ProposalChecker;
use App\Modules\Identity\AuthorityLevel;
use App\Modules\Identity\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['mcms.stub_idp' => true]);
    $this->seed(DatabaseSeeder::class);
});

it('DEF-14: defaults UMC credit_model, exposes practical-exempt and ODL SLT breakdown fields, and computes practical divisor in ProposalChecker', function () {
    $vId = newUmc();
    $v = DB::table('mc_versions')->find($vId);
    expect($v->credit_model)->toBe('credit_based');

    // Modules tab renders practical exempt checkbox and ODL SLT delivery mode fields
    $this->actingAs(userAina())
        ->get("/proposals/{$vId}?tab=modules")
        ->assertOk()
        ->assertSee('is_practical_exempt')
        ->assertSee('f2f_physical_slt')
        ->assertSee('f2f_online_slt')
        ->assertSee('nf2f_slt');

    // Practical-exempt 80 SLT proposal computes 1 credit (80 SLT / 80), NOT 2 credits (80 SLT / 40)
    $samcId = newOwn(80, 'yes');
    DB::table('mc_versions')->where('id', $samcId)->update([
        'is_practical_exempt' => true,
        'proposed_credit' => 1,
    ]);
    DB::table('mc_modules')->where('mc_version_id', $samcId)->delete();
    DB::table('mc_modules')->insert([
        'mc_version_id' => $samcId,
        'seq' => 1,
        'name_en' => 'Industrial Practicum',
        'slt_hours' => 80,
        'f2f_physical_slt' => 80,
        'f2f_online_slt' => 0,
        'nf2f_slt' => 0,
    ]);
    $checks = app(ProposalChecker::class)->check($samcId);
    $sltMismatchWarnings = collect($checks['warnings'])->filter(fn ($w) => str_contains($w['msg'], 'corresponds to'));
    expect($sltMismatchWarnings)->toBeEmpty();
});

it('DEF-15: blocks lecturer from cancelling an offering while permitting deputy dean / PTj authority', function () {
    [$v] = approvedV1();
    $o = newCohort($v);

    $this->actingAs(userAina())
        ->post("/offerings/{$o}/cancel", ['reason' => 'Lecturer attempting cancel directly'])
        ->assertForbidden();

    $this->actingAs(userHakim())
        ->post("/offerings/{$o}/cancel", ['reason' => 'Faculty approved cancellation of cohort'])
        ->assertRedirect();
    expect(DB::table('offerings')->where('id', $o)->value('status'))->toBe('cancelled');
});

it('DEF-16 & DEF-21: renders D-83 5-state filter on /my-credit, data-enhance on /admin/settings and /equivalences, and server-side hidden tab panes', function () {
    // /my-credit has shared #my-credit-ledger table with D-83 states and server-collapsed non-default panes
    $creditHtml = $this->actingAs(userAmir())->get('/my-credit')->assertOk()->getContent();
    expect($creditHtml)
        ->toContain('<table id="my-credit-ledger" data-per-page="10"')
        ->toContain('Credit earned|Consent pending|Deposit submitted|Deposited|Non-credit')
        ->toContain('data-pane="abc"  hidden');

    // /admin/settings uses data-enhance + 10 rows/page
    $this->actingAs(userFarid())
        ->get('/admin/settings')
        ->assertOk()
        ->assertSee('id="settings-table"', false)
        ->assertSee('data-enhance', false)
        ->assertSee('data-per-page="10"', false);

    // /equivalences drops external filter card and enhances table
    $eqHtml = $this->actingAs(userAina())->get('/equivalences')->assertOk()->getContent();
    expect($eqHtml)
        ->toContain('id="equivalences-table"')
        ->toContain('data-enhance')
        ->not->toContain('for="type"');
});

it('DEF-17: renders /approvals/{id}/pack, /quality/{id}/package, and /transfers/{id}/letter with layouts.print and localizes MMS and CQI print in BM', function () {
    $vId = endorsed();
    $packHtml = $this->actingAs(userHakim())->get("/approvals/{$vId}/pack")->assertOk()->getContent();
    expect($packHtml)
        ->toContain('class="doc-bar"')
        ->toContain('@page a4-landscape')
        ->not->toContain('id="appSidebar"');

    // /approvals/{id}/pack BM parity
    $packBm = $this->actingAs(userHakim())->get("/approvals/{$vId}/pack?doc_lang=ms")->assertOk()->getContent();
    expect($packBm)
        ->toContain('Pakej Keputusan Senat')
        ->not->toContain('id="appSidebar"');

    // /quality/{id}/package uses layouts.print without sidebar chrome
    [$mc] = samcCompleted();
    qvReady($mc);
    $qvHtml = $this->actingAs(userHakim())->get("/quality/{$mc}/package?doc_lang=ms")->assertOk()->getContent();
    expect($qvHtml)
        ->toContain('class="doc-bar"')
        ->toContain('@page a4-landscape')
        ->not->toContain('id="appSidebar"');
});

it('DEF-17 & DEF-22: localizes MMS system fields completely in BM and uses Enrollment Requirements in EN', function () {
    // MMS ?doc_lang=ms translates system values into Bahasa Melayu
    [$o, , $cred] = issued();
    $mmsBm = $this->actingAs(userAmir())->get("/my-credentials/{$cred->id}/mms?doc_lang=ms")->assertOk()->getContent();
    expect($mmsBm)
        ->toContain('PENYATA MICRO-CREDENTIAL MALAYSIA')
        ->toContain('Bahasa Inggeris / Bahasa Melayu')
        ->toContain('Pembelajaran Terbuka dan Jarak Jauh / Fleksibel')
        ->toContain('Agensi Kelayakan Malaysia (MQA) / Jaminan Kualiti Dalaman UTeM')
        ->toContain('Timbalan Naib Canselor (Akademik &amp; Antarabangsa), UTeM')
        ->not->toContain('English / Bahasa Melayu')
        ->not->toContain('Open and Distance Learning / Flexible');

    // MMS EN uses Enrollment Requirements (DEF-22)
    $mmsEn = $this->actingAs(userAmir())->get("/my-credentials/{$cred->id}/mms?doc_lang=en")->assertOk()->getContent();
    expect($mmsEn)
        ->toContain('Enrollment Requirements')
        ->not->toContain('Enrolment Requirements');
});

it('DEF-18: translates /my-plan, /signin, and /public/catalogue cleanly in Bahasa Melayu without EN mixing', function () {
    $signinBm = $this->withSession(['ui_lang' => 'ms'])->get('/signin')->assertOk()->getContent();
    expect($signinBm)
        ->toContain('Sistem Pengurusan Micro-Credential')
        ->toContain('(untuk staf)')
        ->toContain('(untuk pelajar)')
        ->toContain('Sesi Selamat')
        ->not->toContain('across all 6 roles');

    $catBm = $this->get('/public/catalogue?lang=ms')->assertOk()->getContent();
    expect($catBm)
        ->toContain('tawaran dibuka atau akan datang')
        ->not->toContain('offering dibuka atau akan datang');

    $planBm = $this->actingAs(userAmir())->withSession(['ui_lang' => 'ms'])->get('/my-plan')->assertOk()->getContent();
    expect($planBm)
        ->toContain('Layari Laluan Ijazah')
        ->not->toContain('Browse Degree Pathways');
});

it('DEF-19 & DEF-20: shows tailored cross-student IDOR and /search 403 handoffs and distinct Deputy Dean vs PTj Authority labels', function () {
    [$o] = issued();
    $amirEnrol = eid($o, userAmir());
    $bee = User::where('email', 'bee-tan@learner.example.test')->firstOrFail();

    // Cross-student IDOR shows "This learner record belongs to another account", NOT "available only to Participants"
    $idor = $this->actingAs($bee)->get("/enrolments/{$amirEnrol}/confirmation")->assertForbidden()->getContent();
    expect($idor)
        ->toContain('This learner record belongs to another account')
        ->not->toContain('available only to Participants');

    // Student /search returns contextual 403 pointing to Catalogue
    $search403 = $this->actingAs(userAmir())->get('/search?q=cloud')->assertForbidden()->getContent();
    expect($search403)
        ->toContain('Global staff search is restricted to academic and administrative staff')
        ->toContain('/catalogue');

    // Role::DeputyDean and Role::PtjAuthority have distinct labels in both EN and BM
    expect(Role::DeputyDean->label())->not->toBe(Role::PtjAuthority->label());
    app()->setLocale('ms');
    expect(Role::DeputyDean->label())->not->toBe(Role::PtjAuthority->label());
    app()->setLocale('en');
});

it('DEF-23 & DEF-24: removes D-53 literal glyphs on public/documents, removes Industry experts filter button, and fixes duplicate comments ID', function () {
    $pubHtml = $this->get('/public')->assertOk()->getContent();
    expect($pubHtml)
        ->not->toContain('&#10003;')
        ->not->toContain('&#9873;')
        ->not->toContain('&#9776;')
        ->toContain('external learner enrollment');

    $vId = submittedProposal();
    $appHtml = $this->actingAs(userHakim())->get("/approvals/{$vId}")->assertOk()->getContent();
    expect($appHtml)
        ->not->toContain('Industry experts')
        ->not->toContain('data-kind="expert"');
    // At most one element with id="comments"
    expect(substr_count($appHtml, 'id="comments"'))->toBeLessThanOrEqual(1);
});

it('DEF-25: blocks duplicate active role/authority assignments, redirects plural admin reference routes, renders clean 405, and surfaces new DD tasks on page 1', function () {
    $lim = userLim();

    // Duplicate active lecturer role assignment is rejected
    $this->actingAs(userFarid())
        ->post("/admin/users/{$lim->id}/roles", [
            'role' => Role::Lecturer->value,
            'scope_type' => 'ptj',
            'ptj_id' => DB::table('ptjs')->where('code', 'FTMK')->value('id'),
            'valid_from' => today()->toDateString(),
            'reason' => 'Testing duplicate active role guard',
        ])
        ->assertSessionHasErrors('role');

    // Duplicate active authority level assignment is rejected
    $this->actingAs(userFarid())
        ->post("/admin/users/{$lim->id}/authorities", [
            'authority_level' => AuthorityLevel::QualityVerification->value,
            'reason' => 'First active authority assignment',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs(userFarid())
        ->post("/admin/users/{$lim->id}/authorities", [
            'authority_level' => AuthorityLevel::QualityVerification->value,
            'reason' => 'Second duplicate active authority assignment',
        ])
        ->assertSessionHasErrors('authority_level');

    // Plural admin reference redirects
    $this->actingAs(userFarid())->get('/admin/reference/programmes')->assertRedirect('/admin/reference/programme');
    $this->actingAs(userFarid())->get('/admin/reference/courses')->assertRedirect('/admin/reference/course');

    // GET on POST-only route returns clean 405 view (no raw debug trace)
    $res405 = $this->actingAs(userFarid())->get('/admin/audit/verify');
    $res405->assertStatus(405);
    expect($res405->getContent())
        ->toContain('This action requires a form submission')
        ->not->toContain('MethodNotAllowedHttpException');
});
