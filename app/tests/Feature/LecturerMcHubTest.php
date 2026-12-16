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

it('centralizes lecturer MCs into /micro-credentials master-detail hub with 6 tabs', function () {
    $v = completeUmc();
    $mcId = (int) DB::table('mc_versions')->where('id', $v)->value('micro_credential_id');

    // Master list renders with KPIs, SLT/credit, and Awaiting UCred import filter
    $this->actingAs($this->aina)
        ->get(route('mcs'))
        ->assertOk()
        ->assertSee('My Micro-Credentials')
        ->assertSee('Software Testing')
        ->assertSee('Awaiting UCred Import')
        ->assertSee('UCred CSV Import');

    // Detail page renders sticky header, stepper, and all 7 tabs
    $this->actingAs($this->aina)
        ->get(route('mcs.show', ['mc' => $mcId, 'tab' => 'overview']))
        ->assertOk()
        ->assertSee('MC & Proposal Details')
        ->assertSee('Versions & Changes')
        ->assertSee('Evidence & Docs')
        ->assertSee('Cohorts & Offerings')
        ->assertSee('UCred Marks Import')
        ->assertSee('Quality & CQI')
        ->assertSee('Documents')
        ->assertSee('Micro-Credential Specification & Justification')
        ->assertSee('View Proposal')
        ->assertSee('Print Proposal PDF')
        ->assertSee('Change Requests')
        ->assertSee('attendance_percent');

    // Legacy /proposals redirects safely to /micro-credentials; /proposals/{id} editor still works
    $this->actingAs($this->aina)->get('/proposals')->assertRedirect();
    $this->actingAs($this->aina)->get(route('proposals.show', $v))->assertOk();
});

it('supports assessment type dropdown, CLO/MLO outcomes, and hides Comments tab until comments exist', function () {
    $v = completeUmc();
    $mcId = (int) DB::table('mc_versions')->where('id', $v)->value('micro_credential_id');

    // 1. Comments tab is hidden on 1st submission when no reviewer comments exist
    $this->actingAs($this->aina)
        ->get(route('proposals.show', ['id' => $v, 'tab' => 'basics']))
        ->assertOk()
        ->assertDontSee('tab=comments');

    // Direct access to ?tab=comments when 0 comments falls back to basics (no empty comments view)
    $this->actingAs($this->aina)
        ->get(route('proposals.show', ['id' => $v, 'tab' => 'comments']))
        ->assertOk()
        ->assertDontSee('No comments yet.');

    // Once a reviewer comment exists (next round), Comments tab appears with badge and is accessible
    $raId = DB::table('review_assignments')->insertGetId([
        'mc_version_id' => $v,
        'reviewer_id' => $this->hakim->id,
        'kind' => 'academic',
        'assigned_by' => $this->hakim->id,
        'due_on' => now()->addDays(7)->toDateString(),
        'scope' => 'full',
        'status' => 'in_progress',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('review_comments')->insert([
        'mc_version_id' => $v,
        'review_assignment_id' => $raId,
        'author_id' => $this->hakim->id,
        'item' => 'alignment',
        'text' => 'Clarify quiz rubric weighting.',
        'blocking' => true,
        'status' => 'open',
        'created_at' => now(),
    ]);
    $this->actingAs($this->aina)
        ->get(route('proposals.show', ['id' => $v, 'tab' => 'basics']))
        ->assertOk()
        ->assertSee('tab=comments')
        ->assertSee('Comments');

    $this->actingAs($this->aina)
        ->get(route('proposals.show', ['id' => $v, 'tab' => 'comments']))
        ->assertOk()
        ->assertSee('Clarify quiz rubric weighting.');

    // 2. Assessment type dropdown saves & renders properly
    $compId = (int) DB::table('assessment_components')->where('mc_version_id', $v)->value('id');
    $this->actingAs($this->aina)
        ->post(route('proposals.save', [$v, 'assessment']), [
            'action' => 'save',
            'rows' => [
                $compId => [
                    'name_en' => 'AI Testing Quiz',
                    'assessment_type' => 'quiz',
                    'weight_percent' => 100,
                    'csv_key' => 'quiz_1',
                    'max_mark' => 100,
                    'pass_mark' => 50,
                ],
            ],
        ])
        ->assertRedirect();

    expect(DB::table('assessment_components')->where('id', $compId)->value('assessment_type'))->toBe('quiz');

    $this->actingAs($this->aina)
        ->get(route('proposals.show', ['id' => $v, 'tab' => 'assessment']))
        ->assertOk()
        ->assertSee('Assessment type')
        ->assertSee('Quiz / Kuiz');

    // 3. Option A: CLOs on Learning outcomes tab, MLOs mapped to CLO inside each Module card
    $this->actingAs($this->aina)
        ->post(route('proposals.save', [$v, 'outcomes']), ['action' => 'add_clo'])
        ->assertRedirect();

    $modId = (int) DB::table('mc_modules')->where('mc_version_id', $v)->orderBy('seq')->value('id');
    expect($modId)->toBeGreaterThan(0);

    // Add MLO directly inside Module 1 on the Modules tab
    $this->actingAs($this->aina)
        ->post(route('proposals.save', [$v, 'modules']), ['add_mlo_module_id' => $modId])
        ->assertRedirect();

    $mlo = DB::table('learning_outcomes')
        ->where('mc_version_id', $v)
        ->where('mc_module_id', $modId)
        ->where('outcome_level', 'mlo')
        ->first();
    expect($mlo)->not->toBeNull();

    // Edit and map MLO to CLO2 inside the Modules tab
    $this->actingAs($this->aina)
        ->post(route('proposals.save', [$v, 'modules']), [
            'action' => 'save',
            'mlos' => [
                $mlo->id => [
                    'code' => 'MLO1.1',
                    'parent_clo_code' => 'CLO2',
                    'text_en' => 'Design dynamic test cases using black-box techniques.',
                    'text_ms' => 'Mereka bentuk kes ujian dinamik menggunakan teknik kotak hitam.',
                ],
            ],
        ])
        ->assertRedirect();

    $savedMlo = DB::table('learning_outcomes')->where('id', $mlo->id)->first();
    expect($savedMlo->outcome_level)->toBe('mlo')
        ->and((int) $savedMlo->mc_module_id)->toBe($modId)
        ->and($savedMlo->code)->toBe('MLO1.1')
        ->and($savedMlo->parent_clo_code)->toBe('CLO2')
        ->and((int) $savedMlo->parent_clo_id)->toBe(2);

    // Verify Modules tab renders MLO box inside the module card
    $this->actingAs($this->aina)
        ->get(route('proposals.show', ['id' => $v, 'tab' => 'modules']))
        ->assertOk()
        ->assertSee('Module Learning Outcomes (MLO)')
        ->assertSee('MLO1.1')
        ->assertSee('Design dynamic test cases using black-box techniques.');

    // Verify Learning Outcomes tab renders full-width CLO cards + MLO & CLO mapping summary
    $this->actingAs($this->aina)
        ->get(route('proposals.show', ['id' => $v, 'tab' => 'outcomes']))
        ->assertOk()
        ->assertSee('Course Learning Outcomes (CLO)')
        ->assertSee('Module Learning Outcomes (MLO)')
        ->assertSee('MLO1.1')
        ->assertSee('CLO2');

    // Verify MC Hub overview shows CLO + Module MLO mapping + Assessment Type
    $this->actingAs($this->aina)
        ->get(route('mcs.show', ['mc' => $mcId, 'tab' => 'overview']))
        ->assertOk()
        ->assertSee('Course Learning Outcomes (CLO)')
        ->assertSee('Module Learning Outcomes (MLO)')
        ->assertSee('MLO1.1')
        ->assertSee('CLO2')
        ->assertSee('Quiz / Kuiz');
});

it('renders bounded Cohort Marks & Results page and gates redundant UCred CSV uploads when all marks are imported', function () {
    [$o] = issued();
    $vId = (int) DB::table('offerings')->where('id', $o)->value('mc_version_id');
    $mcId = (int) DB::table('mc_versions')->where('id', $vId)->value('micro_credential_id');

    // Dedicated Cohort Marks & Results page renders fixed 6-column table, filters, breakdown modal, and CSV export
    $this->actingAs($this->aina)
        ->get(route('offerings.marks', $o))
        ->assertOk()
        ->assertSee('Cohort Marks & Results')
        ->assertSee('Amir Hakimi')
        ->assertSee('All marks imported')
        ->assertSee('Attendance & Progress')
        ->assertSee('Details')
        ->assertSee('Request Mark Correction')
        ->assertSee('Export Excel (.xlsx)');

    // CSV export streams valid UTF-8 CSV with learner marks
    $this->actingAs($this->aina)
        ->get(route('offerings.marks', ['id' => $o, 'export' => 'csv']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertSee('Amir Hakimi');

    // Lecturer can open learner's MMS (PDF) directly without hitting the student-only handoff screen
    $pubCode = DB::table('credentials')->where('enrolment_id', eid($o, $this->amir))->value('public_code');
    expect($pubCode)->not->toBeNull();
    $this->actingAs($this->aina)
        ->get(route('public.verify.mms', $pubCode))
        ->assertOk()
        ->assertSee('Malaysian Micro-Credential Statement');

    // MC Hub UCred Marks tab stays bounded (no learner list dump) and hides upload box when all marks are imported
    $this->actingAs($this->aina)
        ->get(route('mcs.show', ['mc' => $mcId, 'tab' => 'ucreds']))
        ->assertOk()
        ->assertSee('Cohort Marks & Roster Summary')
        ->assertSee('View Marks')
        ->assertSee('All cohort marks are up to date.')
        ->assertDontSee('Check & Preview CSV');

    // Cohort detail page shows Marks & Results button
    $this->actingAs($this->aina)
        ->get(route('offerings.show', $o))
        ->assertOk()
        ->assertSee('Marks & Results');
});
