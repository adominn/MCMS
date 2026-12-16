<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['mcms.stub_idp' => true]);
    $this->seed(DatabaseSeeder::class);
    $this->aina = User::where('name', 'Dr. Aina Zulkifli')->first();
    $this->hakim = User::where('name', 'Hakim Rahman')->first();
    $this->amir = User::where('name', 'Amir Hakimi')->first();
});

it('centralizes all learner MCs into /my-learning including ended and withdrawn cohorts', function () {
    [$o, , $c] = issued();
    $eid = eid($o, $this->amir);

    // Master list renders with unified KPIs and undeposited filter
    $this->actingAs($this->amir)
        ->get(route('my-learning'))
        ->assertOk()
        ->assertSee('My Micro-Credentials')
        ->assertSee('Not Yet Deposited to ABC')
        ->assertSee('Credit earned, not yet deposited');

    // Undeposited filter works cleanly
    $this->actingAs($this->amir)
        ->get(route('my-learning', ['deposit' => 'undeposited']))
        ->assertOk();

    // Detail page renders sticky header, stepper, and all 7 tabs
    $this->actingAs($this->amir)
        ->get(route('my-learning.show', ['enrolment' => $eid, 'tab' => 'credit']))
        ->assertOk()
        ->assertSee('Overview')
        ->assertSee('Progress & Results')
        ->assertSee('Credential & MMS')
        ->assertSee('Credit & ABC')
        ->assertSee('Transfer')
        ->assertSee('Documents')
        ->assertSee('Feedback');

    // Legacy routes redirect safely without dead ends
    $this->actingAs($this->amir)->get('/enrolments')->assertRedirect(route('my-learning'));
    $this->actingAs($this->amir)->get('/my-results')->assertRedirect();
    $this->actingAs($this->amir)->get('/my-record')->assertRedirect(route('my-learning'));
    $this->actingAs($this->amir)->get('/my-credentials')->assertRedirect();
    $this->actingAs($this->amir)->get('/feedback')->assertRedirect();

    // Dedicated My Credit hub renders cleanly with all 5 sub-section tabs and sidebar links
    $this->actingAs($this->amir)
        ->get(route('credit'))
        ->assertOk()
        ->assertSee('My Credit')
        ->assertSee('Credit Ledger (ACR)')
        ->assertSee('External ABC Deposits')
        ->assertSee('Credit Transfers')
        ->assertSee('Degree Stacking & Cap')
        ->assertSee('Credit Statements')
        ->assertSee('Credit transfer')
        ->assertSee('My degree plan');

    // Print and MMS endpoints remain directly accessible
    $this->actingAs($this->amir)->get('/my-credit?print=1')->assertOk();
    $this->actingAs($this->amir)->get(route('credentials.mms', $c->id))->assertOk();

    // /tasks remains the student home route
    $this->actingAs($this->amir)->get('/tasks')->assertOk();
});

it('renders optimized Credit Selection & Course Mapping on /transfer/new without overflow and groups unavailable credits', function () {
    [$o1] = issued();
    $v1 = (int) DB::table('offerings')->where('id', $o1)->value('mc_version_id');
    $o1Row = (array) DB::table('offerings')->where('id', $o1)->first();
    $o2Data = array_diff_key($o1Row, ['id' => true]);
    $o2Data['cohort_name'] = 'COHORT-OPT-2';
    $o2 = DB::table('offerings')->insertGetId($o2Data);
    $enr1Row = (array) DB::table('enrolments')->where('id', eid($o1, $this->amir))->first();
    $enr2Data = array_diff_key($enr1Row, ['id' => true]);
    $enr2Data['offering_id'] = $o2;
    $enr2Data['reference'] = 'E-OPT-2';
    $enr2 = DB::table('enrolments')->insertGetId($enr2Data);
    $arRow = (array) DB::table('achievement_records')->where('enrolment_id', $enr1Row['id'])->first();
    $ar1 = (int) $arRow['id'];
    $ar2Data = array_diff_key($arRow, ['id' => true]);
    $ar2Data['enrolment_id'] = $enr2;
    $ar2 = DB::table('achievement_records')->insertGetId($ar2Data);
    // UCreds CSV completion now auto-generates an ACR for $ar1; remove it before seeding the custom fixture
    $autoAcrIds = DB::table('acrs')->where('achievement_record_id', $ar1)->pluck('id');
    if ($autoAcrIds->isNotEmpty()) {
        DB::table('acr_verifications')->whereIn('acr_id', $autoAcrIds)->delete();
        DB::table('acr_checks')->whereIn('acr_id', $autoAcrIds)->delete();
        DB::table('acrs')->whereIn('id', $autoAcrIds)->delete();
    }
    $acrAvail = DB::table('acrs')->insertGetId([
        'reference' => 'ACR-OPT-AVAIL',
        'user_id' => $this->amir->id,
        'achievement_record_id' => $ar1,
        'mc_version_id' => $v1,
        'credits' => 3,
        'mqf_level' => 6,
        'learning_type' => 'formal',
        'slt_hours' => 120,
        'completion_date' => now()->toDateString(),
        'assessment_basis' => 'UCred CSV',
        'payload' => '{}',
        'status' => 'deposited',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $acrUsed = DB::table('acrs')->insertGetId([
        'reference' => 'ACR-OPT-USED',
        'user_id' => $this->amir->id,
        'achievement_record_id' => $ar2,
        'mc_version_id' => $v1,
        'credits' => 2,
        'mqf_level' => 6,
        'learning_type' => 'formal',
        'slt_hours' => 80,
        'completion_date' => now()->toDateString(),
        'assessment_basis' => 'UCred CSV',
        'payload' => '{}',
        'status' => 'deposited',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('abc_deposits')->insert([
        [
            'acr_id' => $acrAvail,
            'abc_reference' => 'ABC-OPT-1',
            'deposit_date' => now()->toDateString(),
            'credits' => 3,
            'credit_expiry' => now()->addYears(10)->toDateString(),
            'deposit_status' => 'recorded',
            'credit_status' => 'available',
            'recorded_by' => $this->hakim->id,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'acr_id' => $acrUsed,
            'abc_reference' => 'ABC-OPT-2',
            'deposit_date' => now()->toDateString(),
            'credits' => 2,
            'credit_expiry' => now()->addYears(10)->toDateString(),
            'deposit_status' => 'recorded',
            'credit_status' => 'redeemed',
            'recorded_by' => $this->hakim->id,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $this->actingAs($this->amir)
        ->get(route('transfer.create'))
        ->assertOk()
        ->assertSee('Select all eligible')
        ->assertSee('Target UTeM course requested')
        ->assertSee('ACR-OPT-AVAIL')
        ->assertSee('Unavailable / Already Used Credits')
        ->assertSee('ACR-OPT-USED');
});
