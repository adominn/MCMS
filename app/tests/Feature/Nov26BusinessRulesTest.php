<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Curriculum\ProposalChecker;
use App\Modules\Records\CodlAnalytics;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['mcms.stub_idp' => true]);
    $this->seed(\Database\Seeders\DatabaseSeeder::class);
    $this->aina = User::where('name', 'Dr. Aina Zulkifli')->first();
    $this->hakim = User::where('name', 'Hakim Rahman')->first();
    $this->farid = User::where('name', 'Farid Hashim')->first();
    $this->amir = User::where('name', 'Amir Hakimi')->first();
});

it('auto-confirms eligible ACRs straight to verified on UCreds CSV completion with no manual confirmation task', function () {
    [$o, $v1, $mc, $people] = runningCohort();
    $amir = $this->amir;

    // Import valid UCreds CSV marks for Amir -> triggers auto-completion -> credential -> auto-confirmed ACR
    $csv = csvOf($o, [row($o, $amir, ['module1_mark' => '85', 'module2_mark' => '82', 'project_mark' => '88', 'progress_percent' => '100', 'modules_completed' => '2'])]);
    $file = UploadedFile::fake()->createWithContent('ucreds-results.csv', $csv);

    $this->actingAs($this->aina)
        ->post('/ucreds/check', ['offering_id' => $o, 'kind' => 'results', 'file' => $file])
        ->assertRedirect();
    $importId = (int) DB::table('import_files')->max('id');

    $this->actingAs($this->aina)
        ->post("/ucreds/imports/$importId/stage")
        ->assertRedirect();

    $acr = DB::table('acrs')->where('user_id', $amir->id)->first();
    expect($acr)->not->toBeNull()
        ->and($acr->status)->toBe('verified')
        ->and($acr->confirmed_at)->not->toBeNull()
        ->and(DB::table('tasks')->where('kind', 'acr_confirm')->where('ref_id', $acr->id)->exists())->toBeFalse()
        ->and(DB::table('tasks')->where('kind', 'acr_consent')->where('ref_id', $acr->id)->where('user_id', $amir->id)->whereNull('completed_at')->exists())->toBeTrue()
        ->and(DB::table('audit_events')->where('action', 'acr.auto_confirmed')->exists())->toBeTrue();

    // Learner can consent immediately without any Records Depositor manual step
    $this->actingAs($amir)
        ->post("/my-credit/{$acr->id}/consent", ['decision' => 'given'])
        ->assertSessionHasNoErrors();
    expect(DB::table('acrs')->where('id', $acr->id)->value('status'))->toBe('consent_given');

    // Policy caveat visible in Learner Credit Hub
    $this->actingAs($amir)->get('/my-credit')->assertOk()->assertSee('subject to the target programme curriculum remaining current');
});

it('skips Modules tab for MCE, uses Basics SLT with hidden backing module, defaults UCreds platform, and dims Comments on initial draft', function () {
    $id = newOwn(16);
    $this->actingAs($this->aina);

    // MCE hides Modules tab and redirects ?tab=modules to basics
    $this->get("/proposals/$id?tab=modules")->assertRedirect("/proposals/$id?tab=basics");
    $this->get("/proposals/$id?tab=basics")
        ->assertOk()
        ->assertDontSee("tab=modules")
        ->assertSee('Total planned learning time (SLT hours)')
        ->assertSee('tab-disabled'); // Comments tab dimmed/disabled on initial draft

    // Direct navigation to ?tab=comments falls back cleanly to basics on initial draft with 0 comments
    $this->get("/proposals/$id?tab=comments")->assertOk()->assertDontSee('No comments yet.')->assertSee('Total planned learning time (SLT hours)');

    // Updating planned_slt on Basics syncs the hidden backing module
    $this->post("/proposals/$id/basics", [
        'name_en' => 'Quick Welding Workshop',
        'name_ms' => 'Bengkel Kimpalan Pantas',
        'planned_slt' => 24,
    ])->assertRedirect();

    $mods = DB::table('mc_modules')->where('mc_version_id', $id)->get();
    expect($mods)->toHaveCount(1)
        ->and((int) $mods[0]->slt_hours)->toBe(24)
        ->and(DB::table('mc_versions')->where('id', $id)->value('achievement_level'))->toBe('whole');

    // ProposalChecker does not emit FR-52 ("Add at least one module") for MCE
    expect(blocking($id))->not->toContain('FR-52')->not->toContain('FR-29');

    // Readiness tab defaults platform to UCreds
    $this->get("/proposals/$id?tab=readiness")
        ->assertOk()
        ->assertSee('UCreds (UTeM Micro-Credential Platform)');

    // Credential tab auto-locks to Whole micro-credential and has no D-64 guide references
    $this->get("/proposals/$id?tab=credential")
        ->assertOk()
        ->assertSee('Whole micro-credential')
        ->assertSee('Auto-set by category &amp; model', false)
        ->assertDontSee('Guide Cl.');
});

it('enforces two-stage sequential Offering approval (Deputy Dean endorse -> CODL final approve)', function () {
    [$v1] = approvedV1();
    $o = newCohort($v1);
    answerAll($o);
    sendChecklist($o)->assertSessionHasNoErrors();

    // CODL cannot approve before Deputy Dean endorses
    codlApproveOffering($o)->assertForbidden();
    expect(DB::table('offerings')->find($o)->readiness_state)->toBe('pending');

    // Stage 1: Deputy Dean endorses -> readiness_state = 'endorsed', status stays 'not_ready', opens CODL task
    confirmReady($o)->assertSessionHasNoErrors();
    $afterDean = DB::table('offerings')->find($o);
    expect($afterDean->readiness_state)->toBe('endorsed')
        ->and($afterDean->codl_approval_state)->toBe('pending')
        ->and($afterDean->status)->toBe('not_ready')
        ->and(DB::table('tasks')->where('kind', 'readiness_codl')->where('ref_id', $o)->whereNull('completed_at')->exists())->toBeTrue();

    // Offering is NOT public yet
    $this->get("/public/offering/$o")->assertNotFound();

    // Stage 2: CODL grants final approval -> readiness_state = 'ready', status = 'open', closes CODL task
    codlApproveOffering($o)->assertSessionHasNoErrors();
    $afterCodl = DB::table('offerings')->find($o);
    expect($afterCodl->readiness_state)->toBe('ready')
        ->and($afterCodl->codl_approval_state)->toBe('approved')
        ->and($afterCodl->status)->toBe('open')
        ->and(DB::table('tasks')->where('kind', 'readiness_codl')->where('ref_id', $o)->whereNull('completed_at')->exists())->toBeFalse();

    $this->get("/public/offering/$o")->assertOk();
});

it('renders CODL Visual Analytics Dashboard on CODL Home and Reports', function () {
    approvedV1();

    $summary = CodlAnalytics::summary();
    expect($summary['totals']['approved_mcs'])->toBeGreaterThanOrEqual(1)
        ->and($summary['by_category'])->toHaveKeys(['umc', 'samc', 'mce'])
        ->and($summary['by_faculty'])->not->toBeEmpty();

    $this->actingAs($this->farid)
        ->get('/tasks')
        ->assertOk()
        ->assertSee('CODL Micro-Credential Analytics')
        ->assertSee('MCs by Category')
        ->assertSee('MCs by Faculty')
        ->assertSee('Stackable Degree Progress');

    $this->actingAs($this->farid)
        ->get(route('reports'))
        ->assertOk()
        ->assertSee('CODL Micro-Credential Analytics');
});

it('enforces CQI >30% content change threshold as material change and shows credit transfer residency guidance', function () {
    [$o] = issued();
    $this->actingAs($this->aina)->post('/cqi', ['offering_id' => $o])->assertRedirect();
    $cqiId = (int) DB::table('cqi_records')->max('id');

    // Complete domains and submit CQI to Deputy Dean
    $p = ['met' => [], 'finding' => []];
    foreach (array_keys(config('monitoring.domains')) as $k) {
        $p['met'][$k] = '1';
        $p['finding'][$k] = 'Evidence for '.$k;
    }
    $this->actingAs($this->aina)->post("/cqi/$cqiId/domains", $p)->assertSessionHasNoErrors();
    $this->actingAs($this->aina)->post("/cqi/$cqiId/submit")->assertSessionHasNoErrors();

    // > 30% content change rejects non-material decision (continue_minor_cqi)
    $this->actingAs($this->hakim)->post("/cqi/$cqiId/c9-decision", [
        'c9_decision' => 'continue_minor_cqi',
        'c9_is_material_change' => 0,
        'c9_content_change_percent' => 35,
    ])->assertSessionHasErrors('c9_decision');

    // > 30% content change with reapproval_needed succeeds and auto-forces c9_is_material_change = true
    $this->actingAs($this->hakim)->post("/cqi/$cqiId/c9-decision", [
        'c9_decision' => 'reapproval_needed',
        'c9_is_material_change' => 0,
        'c9_content_change_percent' => 40,
    ])->assertSessionHasNoErrors();

    $rec = DB::table('cqi_records')->find($cqiId);
    expect((int) $rec->c9_content_change_percent)->toBe(40)
        ->and((bool) $rec->c9_is_material_change)->toBeTrue();

    // Credit Transfer creation page displays non-piecemeal / 70-30 residency guidance
    $this->actingAs($this->amir)->get('/transfer/new')->assertOk()->assertSee('should not be submitted piecemeal');
});
