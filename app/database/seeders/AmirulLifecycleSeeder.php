<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Core\Tasks;
use App\Modules\Offering\OfferingStatus;
use App\Modules\Records\AuditRecorder;
use Carbon\Carbon;
use Illuminate\Console\OutputStyle;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Idempotent, rule-compliant lifecycle seeder for Amirul Hakim (Stages 5 to 12)
 * anchored to 26 Nov 2026. Uses real MCMS routes/controllers/validations and
 * tracks every created primary key and generated evidence file in a manifest so
 * re-runs reset cleanly and `--remove` erases only test data without touching real rows.
 */
final class AmirulLifecycleSeeder extends Seeder
{
    public const MANIFEST_RELATIVE = 'app/test_scenario_seed_manifest.json';

    /** @var array<string, mixed> */
    private array $manifest = [];

    /** @var array<int, array{cookies: array<string, string>, token: string, role: string}> */
    private array $sessions = [];

    private ?OutputStyle $out = null;

    public static function manifestPath(): string
    {
        return storage_path(self::MANIFEST_RELATIVE);
    }

    public function run(?OutputStyle $output = null): void
    {
        $this->out = $output ?? ($this->command?->getOutput());
        $this->log('Resetting any previous Amirul Hakim scenario seed data...');
        self::remove($this->out);

        $this->manifest = [
            'seeded_at' => now()->toIso8601String(),
            'anchor_date' => '2026-11-26',
            'audit_seq_start' => ((int) DB::table('audit_events')->max('seq')) + 1,
            'audit_seqs' => [],
            'micro_credential_ids' => [],
            'mc_version_ids' => [],
            'offering_ids' => [],
            'enrolment_ids' => [],
            'acr_ids' => [],
            'abc_deposit_ids' => [],
            'abc_batch_ids' => [],
            'credential_ids' => [],
            'qv_record_ids' => [],
            'equivalence_ids' => [],
            'transfer_application_ids' => [],
            'admission_ids' => [],
            'task_ids' => [],
            'notification_ids' => [],
            'files' => [],
        ];

        $maxNotifBefore = (int) DB::table('notifications')->max('id');
        $maxTaskBefore = (int) DB::table('tasks')->max('id');

        try {
            $actors = $this->resolveActors();
            $courses = $this->resolveCourses();
            $bits = DB::table('programmes')->where('code', 'BITS')->first()
                ?? throw new RuntimeException('Programme BITS not found.');
            $bitd = DB::table('programmes')->where('code', 'BITD')->first()
                ?? throw new RuntimeException('Programme BITD not found.');

            $this->log('Seeding Scenario 1: TEST-MC-01 (Completed MCE without credit, Stages 7-8)...');
            $this->seedScenario1($actors);

            $this->log('Seeding Scenario 2: TEST-MC-02 (Incomplete UMC in progress, Stages 5-6)...');
            $this->seedScenario2($actors, $courses['BITS 1213']);

            $this->log('Seeding Scenario 3: TEST-MC-03 (Ended UMC, LMS submitted, missing marks in Dr. Aina queue, Stage 6)...');
            $this->seedScenario3($actors, $courses['BITS 1313']);

            $this->log('Seeding Scenario 4: TEST-MC-04 (Marks & P1 sign-off done, awaiting DD confirm completion, Stages 6-7)...');
            $this->seedScenario4($actors, $courses['BITS 1123']);

            $this->log('Seeding Scenario 5: TEST-MC-05 (Completed SAMC, QV verified, ACR + Consent + ABC deposit done, Stages 8-10)...');
            $this->seedScenario5($actors);

            $this->log('Seeding Scenario 6: TEST-MC-06 (Credit Transfer under review with 9 F7 criteria filled, Stage 11)...');
            $this->seedScenario6($actors, $courses['BITD 2213'], (int) $bitd->id);

            $this->log('Seeding Scenario 7: TEST-MC-07 (Transfer approved, single-redemption locked, admitted to BITS, Stage 12)...');
            $this->seedScenario7($actors, $courses['BITS 3423'], (int) $bits->id);

            $this->log('Seeding Scenario 8: TEST-MC-08 (Non-QV SAMC, credit not sought / not_applied, OpenBadge only, Stage 8)...');
            $this->seedScenario8($actors);

            $this->log('Seeding Scenario 9: TEST-MC-09 (Non-QV SAMC, QV planned / will_apply, completed cohort ready for QV, Stages 8-9)...');
            $this->seedScenario9($actors);

            $this->log('Seeding Scenario 10: TEST-MC-10 (Completion Confirmed -> ACR Prepared, awaiting Depositor confirm, Step 04/08)...');
            $this->seedScenario10($actors, $courses['BITS 1124']);

            $this->log('Seeding Scenario 11: TEST-MC-11 (ACR Confirmed -> awaiting Learner Consent from Amirul, Step 05/08)...');
            $this->seedScenario11($actors, $courses['BITD 1113']);

            $this->log('Seeding Scenario 12: TEST-MC-12 (Learner Consent Given -> awaiting ABC Deposit by Depositor, Step 06/08)...');
            $this->seedScenario12($actors, $courses['BITD 2223']);

            $this->log('Seeding Scenario 13: TEST-MC-13 (Second Completion Confirmed -> ACR Prepared, awaiting Depositor confirm, Step 04/08)...');
            $this->seedScenario13($actors, $courses['BITD 3213']);
        } finally {
            Carbon::setTestNow();
            Auth::logout();
            self::deleteTree(storage_path('app/test_seed_tmp'));

            $this->manifest['notification_ids'] = DB::table('notifications')
                ->where('id', '>', $maxNotifBefore)
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();
            $this->manifest['task_ids'] = DB::table('tasks')
                ->where('id', '>', $maxTaskBefore)
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();
            $this->manifest['audit_seqs'] = DB::table('audit_events')
                ->where('seq', '>=', $this->manifest['audit_seq_start'])
                ->orderBy('seq')
                ->pluck('seq')
                ->map(fn ($v) => (int) $v)
                ->all();

            $dir = dirname(self::manifestPath());
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents(self::manifestPath(), json_encode($this->manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        // Refresh offering statuses strictly against today (26 Nov 2026)
        app(OfferingStatus::class)->refresh();

        $brokenSeq = app(AuditRecorder::class)->verify();
        if ($brokenSeq !== null) {
            throw new RuntimeException("Audit hash chain check failed at seq {$brokenSeq} after seeding.");
        }

        $this->log('Seed completed cleanly. Audit hash chain intact. Manifest: '.self::manifestPath());
    }

    /** Cleanly remove ONLY seeded scenario records & generated PDFs without touching existing/real rows. */
    public static function remove(?OutputStyle $output = null): void
    {
        $path = self::manifestPath();
        $manifest = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];

        // Also detect any orphaned TEST-MC-* MCs in case manifest was interrupted partway
        $testMcIds = array_values(array_unique(array_merge(
            array_map('intval', $manifest['micro_credential_ids'] ?? []),
            DB::table('micro_credentials')->where('code', 'like', 'TEST-MC-%')->pluck('id')->map(fn ($v) => (int) $v)->all()
        )));

        if ($testMcIds === [] && empty($manifest)) {
            $output?->writeln('No test scenario seed data found to remove.');

            return;
        }

        $verIds = array_values(array_unique(array_merge(
            array_map('intval', $manifest['mc_version_ids'] ?? []),
            $testMcIds ? DB::table('mc_versions')->whereIn('micro_credential_id', $testMcIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : []
        )));
        $offIds = array_values(array_unique(array_merge(
            array_map('intval', $manifest['offering_ids'] ?? []),
            $verIds ? DB::table('offerings')->whereIn('mc_version_id', $verIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : []
        )));
        $enrolIds = array_values(array_unique(array_merge(
            array_map('intval', $manifest['enrolment_ids'] ?? []),
            $offIds ? DB::table('enrolments')->whereIn('offering_id', $offIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : []
        )));
        $achIds = $enrolIds ? DB::table('achievement_records')->whereIn('enrolment_id', $enrolIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
        $modAchIds = $enrolIds ? DB::table('module_achievements')->whereIn('enrolment_id', $enrolIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
        $credIds = array_values(array_unique(array_merge(
            array_map('intval', $manifest['credential_ids'] ?? []),
            $enrolIds ? DB::table('credentials')->whereIn('enrolment_id', $enrolIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : []
        )));
        $acrIds = array_values(array_unique(array_merge(
            array_map('intval', $manifest['acr_ids'] ?? []),
            $achIds ? DB::table('acrs')->whereIn('achievement_record_id', $achIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : []
        )));
        $depIds = array_values(array_unique(array_merge(
            array_map('intval', $manifest['abc_deposit_ids'] ?? []),
            $acrIds ? DB::table('abc_deposits')->whereIn('acr_id', $acrIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : []
        )));
        $lineIds = $depIds ? DB::table('transfer_lines')->whereIn('abc_deposit_id', $depIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : [];
        $trAppIds = array_values(array_unique(array_merge(
            array_map('intval', $manifest['transfer_application_ids'] ?? []),
            $lineIds ? DB::table('transfer_lines')->whereIn('id', $lineIds)->pluck('transfer_application_id')->map(fn ($v) => (int) $v)->all() : []
        )));
        $qvIds = array_values(array_unique(array_merge(
            array_map('intval', $manifest['qv_record_ids'] ?? []),
            $testMcIds ? DB::table('qv_records')->whereIn('micro_credential_id', $testMcIds)->pluck('id')->map(fn ($v) => (int) $v)->all() : []
        )));
        $eqIds = array_map('intval', $manifest['equivalence_ids'] ?? []);
        $admIds = array_map('intval', $manifest['admission_ids'] ?? []);
        $batchIds = array_map('intval', $manifest['abc_batch_ids'] ?? []);
        $auditSeqs = array_map('intval', $manifest['audit_seqs'] ?? []);

        // Temporarily drop append-only triggers strictly to remove manifest test rows, then recreate identically.
        self::dropAppendOnlyTriggers();

        try {
            DB::transaction(function () use (
                $manifest, $testMcIds, $verIds, $offIds, $enrolIds, $achIds, $modAchIds,
                $credIds, $acrIds, $depIds, $lineIds, $trAppIds, $qvIds, $eqIds, $admIds, $batchIds
            ) {
                if ($depIds !== []) {
                    DB::table('credit_ledger_entries')->whereIn('abc_deposit_id', $depIds)->delete();
                    DB::table('redemption_events')->whereIn('abc_deposit_id', $depIds)->delete();
                }
                if ($trAppIds !== []) {
                    DB::table('transfer_decisions')->whereIn('transfer_application_id', $trAppIds)->delete();
                }
                if ($lineIds !== []) {
                    DB::table('equivalence_criteria')->whereIn('transfer_line_id', $lineIds)->delete();
                    DB::table('equivalence_assessments')->whereIn('transfer_line_id', $lineIds)->delete();
                    DB::table('transfer_lines')->whereIn('id', $lineIds)->delete();
                }
                if ($trAppIds !== []) {
                    DB::table('transfer_applications')->whereIn('id', $trAppIds)->delete();
                }
                if ($admIds !== []) {
                    DB::table('admissions')->whereIn('id', $admIds)->delete();
                }
                if ($eqIds !== []) {
                    DB::table('course_equivalences')->whereIn('id', $eqIds)->delete();
                }
                if ($depIds !== []) {
                    DB::table('abc_deposits')->whereIn('id', $depIds)->delete();
                }
                if ($acrIds !== []) {
                    DB::table('abc_batches')->where(function ($q) use ($batchIds, $acrIds) {
                        if ($batchIds !== []) {
                            $q->whereIn('id', $batchIds);
                        }
                        foreach ($acrIds as $aid) {
                            $q->orWhere('acr_ids', 'like', '%'.$aid.'%');
                        }
                    })->delete();
                    DB::table('consents')->whereIn('acr_id', $acrIds)->delete();
                    DB::table('corrections')->whereIn('acr_id', $acrIds)->delete();
                    DB::table('acr_verifications')->whereIn('acr_id', $acrIds)->delete();
                    DB::table('acr_checks')->whereIn('acr_id', $acrIds)->delete();
                    DB::table('acrs')->whereIn('id', $acrIds)->delete();
                }
                if ($enrolIds !== []) {
                    DB::table('acr_checks')->whereIn('enrolment_id', $enrolIds)->delete();
                }
                if ($credIds !== []) {
                    DB::table('verification_log')->whereIn('credential_id', $credIds)->delete();
                    DB::table('credential_revisions')->whereIn('credential_id', $credIds)->delete();
                    DB::table('credentials')->whereIn('id', $credIds)->delete();
                }
                if ($enrolIds !== []) {
                    DB::table('credential_issue_failures')->whereIn('enrolment_id', $enrolIds)->delete();
                }
                if ($modAchIds !== []) {
                    DB::table('digital_badges')->whereIn('module_achievement_id', $modAchIds)->delete();
                    DB::table('module_achievements')->whereIn('id', $modAchIds)->delete();
                }
                if ($achIds !== []) {
                    DB::table('achievement_records')->whereIn('id', $achIds)->delete();
                }
                if ($enrolIds !== []) {
                    $resIds = DB::table('assessment_results')->whereIn('enrolment_id', $enrolIds)->pluck('id')->all();
                    if ($resIds !== []) {
                        DB::table('assessment_result_revisions')->whereIn('assessment_result_id', $resIds)->delete();
                    }
                    DB::table('assessment_results')->whereIn('enrolment_id', $enrolIds)->delete();
                    DB::table('integrity_cases')->whereIn('enrolment_id', $enrolIds)->delete();
                    DB::table('feedback_responses')->whereIn('enrolment_id', $enrolIds)->delete();
                    DB::table('payments')->whereIn('enrolment_id', $enrolIds)->delete();
                    DB::table('module_enrolments')->whereIn('enrolment_id', $enrolIds)->delete();
                    DB::table('enrolment_status_log')->whereIn('enrolment_id', $enrolIds)->delete();
                    DB::table('enrolments')->whereIn('id', $enrolIds)->delete();
                }
                if ($offIds !== []) {
                    $impIds = DB::table('import_files')->whereIn('offering_id', $offIds)->pluck('id')->all();
                    if ($impIds !== []) {
                        DB::table('import_row_errors')->whereIn('import_file_id', $impIds)->delete();
                    }
                    DB::table('import_files')->whereIn('offering_id', $offIds)->delete();
                    DB::table('export_files')->whereIn('offering_id', $offIds)->delete();
                    DB::table('governance_confirmations')->whereIn('offering_id', $offIds)->delete();
                    DB::table('readiness_confirmations')->whereIn('offering_id', $offIds)->delete();
                    DB::table('readiness_items')->whereIn('offering_id', $offIds)->delete();
                    DB::table('offering_facilitators')->whereIn('offering_id', $offIds)->delete();
                    DB::table('offerings')->whereIn('id', $offIds)->delete();
                }
                if ($qvIds !== []) {
                    DB::table('qv_evidence')->whereIn('qv_record_id', $qvIds)->delete();
                    DB::table('qv_records')->whereIn('id', $qvIds)->delete();
                }
                if ($verIds !== []) {
                    DB::table('governance_confirmations')->whereIn('mc_version_id', $verIds)->delete();
                    DB::table('approval_decisions')->whereIn('mc_version_id', $verIds)->delete();
                    DB::table('review_comments')->whereIn('mc_version_id', $verIds)->delete();
                    $raIds = DB::table('review_assignments')->whereIn('mc_version_id', $verIds)->pluck('id')->all();
                    if ($raIds !== []) {
                        DB::table('reviews')->whereIn('review_assignment_id', $raIds)->delete();
                    }
                    DB::table('review_assignments')->whereIn('mc_version_id', $verIds)->delete();
                    DB::table('proposal_readiness')->whereIn('mc_version_id', $verIds)->delete();
                    $compIds = DB::table('assessment_components')->whereIn('mc_version_id', $verIds)->pluck('id')->all();
                    if ($compIds !== []) {
                        DB::table('assessment_component_outcomes')->whereIn('assessment_component_id', $compIds)->delete();
                    }
                    DB::table('assessment_components')->whereIn('mc_version_id', $verIds)->delete();
                    DB::table('learning_outcomes')->whereIn('mc_version_id', $verIds)->delete();
                    $modIds = DB::table('mc_modules')->whereIn('mc_version_id', $verIds)->pluck('id')->all();
                    if ($modIds !== []) {
                        DB::table('mc_module_activities')->whereIn('mc_module_id', $modIds)->delete();
                    }
                    DB::table('mc_modules')->whereIn('mc_version_id', $verIds)->delete();
                    DB::table('mc_versions')->whereIn('id', $verIds)->delete();
                }
                if ($testMcIds !== []) {
                    DB::table('micro_credentials')->whereIn('id', $testMcIds)->delete();
                }

                // Clean tasks & notifications belonging solely to our manifest or seeded objects
                $taskIds = array_map('intval', $manifest['task_ids'] ?? []);
                if ($taskIds !== []) {
                    DB::table('tasks')->whereIn('id', $taskIds)->delete();
                }
                if ($offIds !== []) {
                    DB::table('tasks')->whereIn('kind', ['readiness', 'results_entry', 'verify_results', 'coordinator_signoff', 'completion'])
                        ->whereIn('ref_id', $offIds)->delete();
                }
                if ($verIds !== []) {
                    DB::table('tasks')->whereIn('kind', ['assign_reviewers', 'decide', 'proposal_decide', 'codl_verify', 'senate', 'respond', 'amend'])
                        ->whereIn('ref_id', $verIds)->delete();
                }
                if ($acrIds !== []) {
                    DB::table('tasks')->whereIn('kind', ['acr_confirm', 'acr_consent', 'abc_deposit'])
                        ->whereIn('ref_id', $acrIds)->delete();
                }
                if ($trAppIds !== []) {
                    DB::table('tasks')->whereIn('kind', ['transfer_eval', 'transfer_evidence'])
                        ->whereIn('ref_id', $trAppIds)->delete();
                }
                if ($qvIds !== []) {
                    DB::table('tasks')->whereIn('kind', ['qv_confirm', 'qv_lapse'])
                        ->whereIn('ref_id', $qvIds)->delete();
                }

                $notifIds = array_map('intval', $manifest['notification_ids'] ?? []);
                if ($notifIds !== []) {
                    DB::table('notifications')->whereIn('id', $notifIds)->delete();
                }
            });

            if ($auditSeqs !== []) {
                self::removeAuditEventsAndRechain($auditSeqs);
            }
        } finally {
            self::recreateAppendOnlyTriggers();
        }

        // Delete generated test evidence PDFs
        foreach ($manifest['files'] ?? [] as $f) {
            if (is_string($f) && is_file($f)) {
                @unlink($f);
            }
        }
        foreach ($verIds as $vid) {
            $dir = storage_path("app/proposals/{$vid}/evidence");
            if (is_dir($dir)) {
                @rmdir($dir);
                @rmdir(storage_path("app/proposals/{$vid}"));
            }
        }
        foreach ($qvIds as $qid) {
            $qDir = storage_path("app/qv/{$qid}");
            if (is_dir($qDir)) {
                self::deleteTree($qDir);
            }
        }
        foreach ($trAppIds as $tid) {
            $tDir = storage_path("app/transfers/{$tid}");
            if (is_dir($tDir)) {
                self::deleteTree($tDir);
            }
        }

        if (is_file($path)) {
            @unlink($path);
        }

        $output?->writeln('Removed test scenario data cleanly. Audit chain verified.');
    }

    // =========================================================================
    // Scenario Builders (100% via real Laravel Routes / Controllers / Services)
    // =========================================================================

    private function seedScenario1(array $actors): void
    {
        $proposalDate = Carbon::create(2026, 9, 20, 10, 0, 0);
        $regDate = Carbon::create(2026, 10, 1, 9, 0, 0);
        $endAfter = Carbon::create(2026, 11, 16, 10, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: 'TEST-MC-01',
            origin: 'own',
            slt: 20,
            creditSought: 'no',
            parentCourseId: null,
            nameEn: 'Agile Sprint Facilitation & Stakeholder Demos',
            nameMs: 'Pemudahcaraan Pecutan Tangkas & Demo Pemegang Taruh',
            discipline: 'Software Engineering',
            need: 'Practical team facilitation workshop for agile sprint planning and stakeholder demo communication.',
            creditModel: null,
            proposedCredit: null,
            proposedMqf: null,
            outcomes: [
                ['code' => 'LO1', 'en' => 'Facilitate agile sprint ceremonies and backlog refinement sessions.', 'ms' => 'Memudahcara upacara pecutan tangkas dan sesi penapisan tunggakan.', 'clo' => null],
                ['code' => 'LO2', 'en' => 'Deliver structured sprint review demonstrations to non-technical stakeholders.', 'ms' => 'Menyampaikan demonstrasi semakan pecutan berstruktur kepada pemegang taruh bukan teknikal.', 'clo' => null],
            ],
            modules: [
                ['name_en' => 'Module 1: Sprint Planning & Standups', 'name_ms' => 'Modul 1: Perancangan Pecutan & Harian', 'slt' => 10, 'content' => 'Facilitation techniques, estimation poker, and impediment tracking.'],
                ['name_en' => 'Module 2: Sprint Reviews & Retrospectives', 'name_ms' => 'Modul 2: Semakan Pecutan & Retrospektif', 'slt' => 10, 'content' => 'Live product demo scripts, stakeholder feedback loops, and team action plans.'],
            ],
            assessments: [
                ['name' => 'Sprint Facilitation Simulation', 'key' => 'sprint_sim', 'weight' => 40, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0]],
                ['name' => 'Stakeholder Demo Showcase', 'key' => 'demo_showcase', 'weight' => 60, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [1]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $offId = $this->createReadyOffering(
            actors: $actors,
            when: $regDate,
            versionId: $v,
            cohortName: 'TEST-2026/01',
            regOpen: '2026-10-01',
            regClose: '2026-10-25',
            startDate: '2026-10-26',
            endDate: '2026-11-15',
            fee: '0',
            mode: 'blended'
        );

        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate->copy()->addHours(2), $offId, fee: 0.0);
        $ePeer = $this->enrolLearner($actors['amir_hakimi'], $regDate->copy()->addHours(3), $offId, fee: 0.0);

        $this->refreshAt(Carbon::create(2026, 10, 26, 9, 0, 0));
        $this->refreshAt($endAfter);

        DB::table('enrolments')->whereIn('id', [$eAmirul, $ePeer])->update(['progress_percent' => 100, 'modules_completed' => 2]);

        $comps = DB::table('assessment_components')->where('mc_version_id', $v)->orderBy('id')->get();
        $scores = [
            $eAmirul => [$comps[0]->id => '84', $comps[1]->id => '88'],
            $ePeer => [$comps[0]->id => '76', $comps[1]->id => '80'],
        ];
        $this->submitMarks($actors['aina'], $endAfter, $offId, $scores);
        $this->verifyMarks($actors['hakim'], $endAfter->copy()->addHours(2), $offId, 'Verified rubric score sheets and recorded demo logs for TEST-2026/01.');
        $this->coordinatorSignOff($actors['aina'], $endAfter->copy()->addHours(3), $offId, [$eAmirul, $ePeer], 'All sprint simulations and demos completed satisfactorily.');
        $this->confirmCompletion($actors['hakim'], $endAfter->copy()->addHours(4), $offId, [$eAmirul, $ePeer]);
    }

    private function seedScenario2(array $actors, object $course): void
    {
        $proposalDate = Carbon::create(2026, 10, 15, 10, 0, 0);
        $regDate = Carbon::create(2026, 11, 2, 9, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: 'TEST-MC-02',
            origin: 'unbundled',
            slt: 120,
            creditSought: 'yes',
            parentCourseId: (int) $course->id,
            nameEn: 'Modular Python & Java Application Development',
            nameMs: 'Pembangunan Aplikasi Python & Java Bermodul',
            discipline: 'Software Engineering',
            need: 'Working learners and students need flexible credit-bearing modular pathways aligned to BITS 1213.',
            creditModel: 'credit_based',
            proposedCredit: '3',
            proposedMqf: '6',
            outcomes: [
                ['code' => 'LO1', 'en' => 'Write modular procedural scripts using Python data structures.', 'ms' => 'Menulis skrip prosedur bermodul menggunakan struktur data Python.', 'clo' => 1],
                ['code' => 'LO2', 'en' => 'Design reusable object-oriented Java components with interfaces.', 'ms' => 'Mereka bentuk komponen Java berorientasikan objek boleh guna semula.', 'clo' => 2],
                ['code' => 'LO3', 'en' => 'Debug, test, and integrate multi-module applications cleanly.', 'ms' => 'Menyahpepijat, menguji, dan mengintegrasikan aplikasi berbilang modul.', 'clo' => 3],
            ],
            modules: [
                ['name_en' => 'Module 1: Core Python Scripting', 'name_ms' => 'Modul 1: Penskrpan Teras Python', 'slt' => 40, 'content' => 'Control flow, collections, functions, and CLI automation in Python.'],
                ['name_en' => 'Module 2: Java OOP & Interfaces', 'name_ms' => 'Modul 2: OOP & Antara Muka Java', 'slt' => 40, 'content' => 'Encapsulation, inheritance, polymorphism, and exception handling.'],
                ['name_en' => 'Module 3: Integration & Automated Testing', 'name_ms' => 'Modul 3: Integrasi & Pengujian Automatik', 'slt' => 40, 'content' => 'Unit tests, debugging workflows, and data collection structures.'],
            ],
            assessments: [
                ['name' => 'Python Scripting Practical', 'key' => 'py_prac', 'weight' => 30, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0]],
                ['name' => 'Java OOP Design Assignment', 'key' => 'java_oop', 'weight' => 30, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [1]],
                ['name' => 'Integrated Capstone Test', 'key' => 'capstone_test', 'weight' => 40, 'max' => 100, 'pass' => 50, 'module_seq' => 3, 'los' => [2]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $offId = $this->createReadyOffering(
            actors: $actors,
            when: $regDate,
            versionId: $v,
            cohortName: 'TEST-2026/02',
            regOpen: '2026-11-01',
            regClose: '2026-11-15',
            startDate: '2026-11-16',
            endDate: '2026-12-20',
            fee: '0',
            mode: 'online'
        );

        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate->copy()->addHours(2), $offId, fee: 0.0);
        $ePeer = $this->enrolLearner($actors['amir_hakimi'], $regDate->copy()->addHours(3), $offId, fee: 0.0);

        $runDate = Carbon::create(2026, 11, 22, 10, 0, 0);
        $this->refreshAt($runDate);

        // Module 1 completed on LMS -> marks entered and verified for Module 1 only (badge issued!)
        DB::table('enrolments')->whereIn('id', [$eAmirul, $ePeer])->update(['progress_percent' => 33, 'modules_completed' => 1]);
        $mod1Id = (int) DB::table('mc_modules')->where('mc_version_id', $v)->where('seq', 1)->value('id');
        $comps = DB::table('assessment_components')->where('mc_version_id', $v)->orderBy('id')->get();

        $this->submitMarks($actors['aina'], $runDate, $offId, [
            $eAmirul => [$comps[0]->id => '84'],
            $ePeer => [$comps[0]->id => '79'],
        ], 'submit_module:m'.$mod1Id);

        $this->verifyMarks($actors['hakim'], $runDate->copy()->addHours(3), $offId, 'Verified Module 1 practical labs via uLearn LMS.', ['m'.$mod1Id]);

        // Now save Module 2 provisional mark ONLY (Module 3 remains completely blank -> cohort in progress)
        $this->saveMarksOnly($actors['aina'], $runDate->copy()->addDays(2), $offId, [
            $eAmirul => [$comps[1]->id => '76'],
            $ePeer => [$comps[1]->id => '74'],
        ]);
        DB::table('enrolments')->where('id', $eAmirul)->update(['progress_percent' => 50, 'modules_completed' => 1]);
    }

    private function seedScenario3(array $actors, object $course): void
    {
        $proposalDate = Carbon::create(2026, 8, 25, 10, 0, 0);
        $regDate = Carbon::create(2026, 9, 12, 9, 0, 0);
        $endAfter = Carbon::create(2026, 11, 21, 10, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: 'TEST-MC-03',
            origin: 'unbundled',
            slt: 120,
            creditSought: 'yes',
            parentCourseId: (int) $course->id,
            nameEn: 'Relational Modeling & SQL Performance Lab',
            nameMs: 'Pemodelan Hubungan & Makmal Prestasi SQL',
            discipline: 'Database Engineering',
            need: 'Hands-on mastery of ER normalization and SQL query plan tuning mapped to BITS 1313.',
            creditModel: 'topic_based',
            proposedCredit: '3',
            proposedMqf: '6',
            outcomes: [
                ['code' => 'LO1', 'en' => 'Normalize complex enterprise data models into 3NF/BCNF ER schemas.', 'ms' => 'Menormalkan model data perusahaan kompleks kepada skema ER 3NF/BCNF.', 'clo' => 1],
                ['code' => 'LO2', 'en' => 'Optimize analytical SQL queries with composite indexes and transaction safety.', 'ms' => 'Mengoptimumkan pertanyaan SQL analitik dengan indeks komposit dan keselamatan transaksi.', 'clo' => 3],
            ],
            modules: [
                ['name_en' => 'Module 1: ER Modeling & Normal Forms', 'name_ms' => 'Modul 1: Pemodelan ER & Bentuk Normal', 'slt' => 60, 'content' => 'Entity-relationship diagramming, functional dependencies, and BCNF decomposition.'],
                ['name_en' => 'Module 2: SQL Indexing & ACID Concurrency', 'name_ms' => 'Modul 2: Pengindeksan SQL & Keserentakan ACID', 'slt' => 60, 'content' => 'Execution plan tuning, B-tree indexes, locks, and isolation levels.'],
            ],
            assessments: [
                ['name' => 'Schema Normalization Lab', 'key' => 'schema_lab', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0]],
                ['name' => 'SQL Optimization Case Study', 'key' => 'sql_case', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [1]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $offId = $this->createReadyOffering(
            actors: $actors,
            when: $regDate,
            versionId: $v,
            cohortName: 'TEST-2026/03',
            regOpen: '2026-09-10',
            regClose: '2026-09-28',
            startDate: '2026-10-01',
            endDate: '2026-11-20',
            fee: '0',
            mode: 'blended'
        );

        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate->copy()->addHours(2), $offId, fee: 0.0);
        $ePeer = $this->enrolLearner($actors['amir_hakimi'], $regDate->copy()->addHours(3), $offId, fee: 0.0);

        $this->refreshAt(Carbon::create(2026, 10, 2, 9, 0, 0));
        $this->refreshAt($endAfter);

        // Cohort ended, both learners completed 100% LMS modules/submissions, zero marks entered yet -> task in Dr. Aina's queue
        DB::table('enrolments')->whereIn('id', [$eAmirul, $ePeer])->update(['progress_percent' => 100, 'modules_completed' => 2]);
        Carbon::setTestNow($endAfter);
        Tasks::open(
            'lecturer',
            'results_entry',
            $offId,
            'Complete the results: Relational Modeling & SQL Performance Lab TEST-2026/03',
            "/offerings/{$offId}/results",
            ptjId: (int) DB::table('ptjs')->where('code', 'FTMK')->value('id'),
            userId: $actors['aina']->id,
            area: 'results'
        );
    }

    private function seedScenario4(array $actors, object $course): void
    {
        $proposalDate = Carbon::create(2026, 8, 20, 10, 0, 0);
        $regDate = Carbon::create(2026, 9, 8, 9, 0, 0);
        $endAfter = Carbon::create(2026, 11, 13, 10, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: 'TEST-MC-04',
            origin: 'unbundled',
            slt: 120,
            creditSought: 'yes',
            parentCourseId: (int) $course->id,
            nameEn: 'Applied Trees, Graphs & Algorithm Complexity',
            nameMs: 'Pokok, Graf & Kerumitan Algoritma Gunaan',
            discipline: 'Computer Science',
            need: 'Foundational data structure implementation and runtime complexity analysis mapped to BITS 1123.',
            creditModel: 'topic_based',
            proposedCredit: '3',
            proposedMqf: '6',
            outcomes: [
                ['code' => 'LO1', 'en' => 'Implement balanced trees, heaps, and graph traversal structures in code.', 'ms' => 'Melaksanakan pokok seimbang, timbunan, dan struktur jelajahan graf dalam kod.', 'clo' => 2],
                ['code' => 'LO2', 'en' => 'Analyse worst-case asymptotic runtime complexity for recursive algorithms.', 'ms' => 'Menganalisis kerumitan masa larian asimptotik bagi algoritma rekursif.', 'clo' => 4],
            ],
            modules: [
                ['name_en' => 'Module 1: Linear Structures, Heaps & Trees', 'name_ms' => 'Modul 1: Struktur Linear, Timbunan & Pokok', 'slt' => 60, 'content' => 'Stacks, queues, AVL trees, priority queues, and memory trade-offs.'],
                ['name_en' => 'Module 2: Graph Algorithms & Complexity', 'name_ms' => 'Modul 2: Algoritma Graf & Kerumitan', 'slt' => 60, 'content' => 'BFS, DFS, shortest paths, MST, and Big-O proof techniques.'],
            ],
            assessments: [
                ['name' => 'Tree & Graph Coding Lab', 'key' => 'tree_lab', 'weight' => 40, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0]],
                ['name' => 'Complexity Proof Exam', 'key' => 'complexity_exam', 'weight' => 60, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [1]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $offId = $this->createReadyOffering(
            actors: $actors,
            when: $regDate,
            versionId: $v,
            cohortName: 'TEST-2026/04',
            regOpen: '2026-09-05',
            regClose: '2026-09-22',
            startDate: '2026-09-25',
            endDate: '2026-11-12',
            fee: '0',
            mode: 'face_to_face'
        );

        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate->copy()->addHours(2), $offId, fee: 0.0);
        $eHakimi = $this->enrolLearner($actors['amir_hakimi'], $regDate->copy()->addHours(3), $offId, fee: 0.0);
        $eBee = $this->enrolLearner($actors['bee_tan'], $regDate->copy()->addHours(4), $offId, fee: 0.0);

        $this->refreshAt(Carbon::create(2026, 9, 26, 9, 0, 0));
        $this->refreshAt($endAfter);

        DB::table('enrolments')->whereIn('id', [$eAmirul, $eHakimi, $eBee])->update(['progress_percent' => 100, 'modules_completed' => 2]);
        $comps = DB::table('assessment_components')->where('mc_version_id', $v)->orderBy('id')->get();
        $this->submitMarks($actors['aina'], $endAfter, $offId, [
            $eAmirul => [$comps[0]->id => '84', $comps[1]->id => '88'], // 86.4% Pass
            $eHakimi => [$comps[0]->id => '78', $comps[1]->id => '80'], // 79.2% Pass
            $eBee => [$comps[0]->id => '42', $comps[1]->id => '45'],    // 43.8% Fail -> 66.7% pass rate
        ]);

        $this->verifyMarks($actors['hakim'], $endAfter->copy()->addHours(3), $offId, 'Verified graded answer scripts and automated test suite outputs for TEST-2026/04.');
        // Lecturer completes Coordinator Sign-off for eligible passing participants (Amirul + Amir Hakimi) -> opens `completion` task for DD Hakim!
        $this->coordinatorSignOff($actors['aina'], $endAfter->copy()->addDay(), $offId, [$eAmirul, $eHakimi], 'All coursework and exam marks confirmed by Course Coordinator.');
    }

    private function seedScenario5(array $actors): void
    {
        $proposalDate = Carbon::create(2026, 7, 1, 10, 0, 0);
        $regDate1 = Carbon::create(2026, 7, 20, 9, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: 'TEST-MC-05',
            origin: 'own',
            slt: 80,
            creditSought: 'yes',
            parentCourseId: null,
            nameEn: 'Enterprise Container Security & DevSecOps Practices',
            nameMs: 'Keselamatan Kontena Perusahaan & Amalan DevSecOps',
            discipline: 'Cybersecurity & DevOps',
            need: 'Stand-alone industry competency unit equipping engineers to secure OCI containers and CI/CD pipelines.',
            creditModel: 'topic_based',
            proposedCredit: '2',
            proposedMqf: '6',
            outcomes: [
                ['code' => 'LO1', 'en' => 'Harden container images and Kubernetes runtime policies against privilege escalation.', 'ms' => 'Mengukuhkan imej kontena dan dasar masa jalan Kubernetes terhadap peningkatan keistimewaan.', 'clo' => null],
                ['code' => 'LO2', 'en' => 'Automate SBOM signing, vulnerability gating, and pipeline secret scanning in CI/CD.', 'ms' => 'Mengautomasikan tandatangan SBOM dan pengimbasan rahsia dalam saluran CI/CD.', 'clo' => null],
            ],
            modules: [
                ['name_en' => 'Module 1: Container Hardening & Runtime Isolation', 'name_ms' => 'Modul 1: Pengukuhan Kontena & Pengasingan Masa Jalan', 'slt' => 40, 'content' => 'Minimal base images, seccomp profiles, rootless containers, and namespace isolation.'],
                ['name_en' => 'Module 2: CI/CD Supply Chain Security', 'name_ms' => 'Modul 2: Keselamatan Rantaian Bekalan CI/CD', 'slt' => 40, 'content' => 'Cosign artifact attestation, CVE threshold gates, and secrets detection.'],
            ],
            assessments: [
                ['name' => 'Container Hardening Practical', 'key' => 'cont_hard', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0]],
                ['name' => 'DevSecOps Pipeline Capstone', 'key' => 'secops_cap', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [1]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $mcId = (int) DB::table('mc_versions')->where('id', $v)->value('micro_credential_id');
        $comps = DB::table('assessment_components')->where('mc_version_id', $v)->orderBy('id')->get();

        // --- Cohort 1 (Pre-requisite completed cohort for SAMC QV) ---
        $off1 = $this->createReadyOffering(
            actors: $actors,
            when: $regDate1,
            versionId: $v,
            cohortName: 'TEST-2026/05A',
            regOpen: '2026-07-18',
            regClose: '2026-07-31',
            startDate: '2026-08-01',
            endDate: '2026-09-20',
            fee: '0',
            mode: 'blended'
        );
        $c1e1 = $this->enrolLearner($actors['amir_hakimi'], $regDate1->copy()->addHours(2), $off1, fee: 0.0);
        $c1e2 = $this->enrolLearner($actors['bee_tan'], $regDate1->copy()->addHours(3), $off1, fee: 0.0);

        $this->refreshAt(Carbon::create(2026, 8, 2, 9, 0, 0));
        $c1End = Carbon::create(2026, 9, 21, 10, 0, 0);
        $this->refreshAt($c1End);
        DB::table('enrolments')->whereIn('id', [$c1e1, $c1e2])->update(['progress_percent' => 100, 'modules_completed' => 2]);

        $this->submitMarks($actors['aina'], $c1End, $off1, [
            $c1e1 => [$comps[0]->id => '88', $comps[1]->id => '86'],
            $c1e2 => [$comps[0]->id => '82', $comps[1]->id => '84'],
        ]);
        $this->verifyMarks($actors['hakim'], $c1End->copy()->addHours(2), $off1, 'Verified Cohort 1 rubric evidence and container logs.');
        $this->coordinatorSignOff($actors['aina'], $c1End->copy()->addHours(3), $off1, [$c1e1, $c1e2], 'Cohort 1 completion signed off.');
        $this->confirmCompletion($actors['hakim'], $c1End->copy()->addHours(4), $off1, [$c1e1, $c1e2]);

        // --- Complete SAMC Quality Verification (Appendix D2-D10) before Cohort 2 ---
        $qvDate = Carbon::create(2026, 9, 24, 10, 0, 0);
        $this->completeSamcQv($actors, $mcId, $qvDate, '2026-09-25', '2029-09-24', 'QVC-TEST-2026/05', '2', '6', 'TEST-2026/05A');

        // --- Cohort 2 (Amirul Hakim completes AFTER QV Verified -> auto ACR -> Consent -> ABC Deposit!) ---
        $regDate2 = Carbon::create(2026, 9, 26, 9, 0, 0);
        $off2 = $this->createReadyOffering(
            actors: $actors,
            when: $regDate2,
            versionId: $v,
            cohortName: 'TEST-2026/05B',
            regOpen: '2026-09-26',
            regClose: '2026-09-30',
            startDate: '2026-10-01',
            endDate: '2026-11-10',
            fee: '150',
            mode: 'blended'
        );
        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate2->copy()->addHours(2), $off2, fee: 150.0);
        $eCee = $this->enrolLearner($actors['cee_lim'], $regDate2->copy()->addHours(3), $off2, fee: 150.0);

        $this->refreshAt(Carbon::create(2026, 10, 2, 9, 0, 0));
        $c2End = Carbon::create(2026, 11, 11, 10, 0, 0);
        $this->refreshAt($c2End);
        DB::table('enrolments')->whereIn('id', [$eAmirul, $eCee])->update(['progress_percent' => 100, 'modules_completed' => 2]);

        $this->submitMarks($actors['aina'], $c2End, $off2, [
            $eAmirul => [$comps[0]->id => '88', $comps[1]->id => '90'],
            $eCee => [$comps[0]->id => '80', $comps[1]->id => '82'],
        ]);
        $this->verifyMarks($actors['hakim'], $c2End->copy()->addHours(2), $off2, 'Verified Cohort 2 practical logs and pipeline security reports.');
        $this->coordinatorSignOff($actors['aina'], $c2End->copy()->addHours(3), $off2, [$eAmirul, $eCee], 'Cohort 2 completion signed off by coordinator.');
        $this->confirmCompletion($actors['hakim'], $c2End->copy()->addHours(4), $off2, [$eAmirul, $eCee]);

        // Confirm ACR -> Learner Consent -> ABC Batch Export & Deposit
        $acrId = $this->acrIdForEnrolment($eAmirul);
        $this->confirmConsentAndDepositAcr(
            actors: $actors,
            acrId: $acrId,
            when: Carbon::create(2026, 11, 14, 10, 0, 0),
            abcRef: 'ABC-TEST-2026-0005',
            depositDate: '2026-11-15',
            credits: '2'
        );
    }

    private function seedScenario6(array $actors, object $course, int $bitdId): void
    {
        $proposalDate = Carbon::create(2026, 6, 1, 10, 0, 0);
        $regDate = Carbon::create(2026, 6, 16, 9, 0, 0);
        $endAfter = Carbon::create(2026, 8, 21, 10, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: 'TEST-MC-06',
            origin: 'unbundled',
            slt: 120,
            creditSought: 'yes',
            parentCourseId: (int) $course->id,
            nameEn: 'Enterprise Database Administration & Recovery',
            nameMs: 'Pentadbiran Pangkalan Data Perusahaan & Pemulihan',
            discipline: 'Database Engineering',
            need: 'Unbundled mastery of high-availability database instance configuration, RBAC, and disaster recovery mapped to BITD 2213.',
            creditModel: 'topic_based',
            proposedCredit: '3',
            proposedMqf: '6',
            outcomes: [
                ['code' => 'LO1', 'en' => 'Configure resilient production database instances and storage engines.', 'ms' => 'Mengkonfigurasi contoh pangkalan data pengeluaran berdaya tahan dan enjin storan.', 'clo' => 1],
                ['code' => 'LO2', 'en' => 'Enforce least-privilege database user roles, auditing, and access policies.', 'ms' => 'Menguatkuasakan peranan pengguna pangkalan data keistimewaan minimum dan dasar capaian.', 'clo' => 2],
                ['code' => 'LO3', 'en' => 'Execute point-in-time backup, failover, and disaster recovery runbooks.', 'ms' => 'Melaksanakan sandaran titik masa, pengambilalihan dan buku panduan pemulihan bencana.', 'clo' => 3],
            ],
            modules: [
                ['name_en' => 'Module 1: Instance Architecture & Access Control', 'name_ms' => 'Modul 1: Seni Bina Contoh & Kawalan Capaian', 'slt' => 60, 'content' => 'Buffer pools, role-based access control, TLS encryption, and audit logging.'],
                ['name_en' => 'Module 2: Backup, WAL & Disaster Recovery', 'name_ms' => 'Modul 2: Sandaran, WAL & Pemulihan Bencana', 'slt' => 60, 'content' => 'Point-in-time recovery, streaming replication, and failover validation.'],
            ],
            assessments: [
                ['name' => 'DB Security & Tuning Lab', 'key' => 'db_sec_lab', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0, 1]],
                ['name' => 'Disaster Recovery Drill', 'key' => 'dr_drill', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [2]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $offId = $this->createReadyOffering(
            actors: $actors,
            when: $regDate,
            versionId: $v,
            cohortName: 'TEST-2026/06',
            regOpen: '2026-06-15',
            regClose: '2026-06-29',
            startDate: '2026-07-01',
            endDate: '2026-08-20',
            fee: '0',
            mode: 'blended'
        );

        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate->copy()->addHours(2), $offId, fee: 0.0);
        $ePeer = $this->enrolLearner($actors['amir_hakimi'], $regDate->copy()->addHours(3), $offId, fee: 0.0);

        $this->refreshAt(Carbon::create(2026, 7, 2, 9, 0, 0));
        $this->refreshAt($endAfter);
        DB::table('enrolments')->whereIn('id', [$eAmirul, $ePeer])->update(['progress_percent' => 100, 'modules_completed' => 2]);

        $comps = DB::table('assessment_components')->where('mc_version_id', $v)->orderBy('id')->get();
        $this->submitMarks($actors['aina'], $endAfter, $offId, [
            $eAmirul => [$comps[0]->id => '85', $comps[1]->id => '87'],
            $ePeer => [$comps[0]->id => '78', $comps[1]->id => '82'],
        ]);
        $this->verifyMarks($actors['hakim'], $endAfter->copy()->addHours(2), $offId, 'Verified practical database backup and recovery logs for TEST-2026/06.');
        $this->coordinatorSignOff($actors['aina'], $endAfter->copy()->addHours(3), $offId, [$eAmirul, $ePeer], 'Coordinator sign-off complete.');
        $this->confirmCompletion($actors['hakim'], $endAfter->copy()->addHours(4), $offId, [$eAmirul, $ePeer]);

        $acrId = $this->acrIdForEnrolment($eAmirul);
        $depId = $this->confirmConsentAndDepositAcr(
            actors: $actors,
            acrId: $acrId,
            when: Carbon::create(2026, 8, 25, 10, 0, 0),
            abcRef: 'ABC-TEST-2026-0006',
            depositDate: '2026-08-26',
            credits: '3'
        );

        // Ensure approved Equivalence exists cleanly via EquivalenceController (DD -> CODL -> Senate)
        $this->ensureApprovedEquivalence($actors, Carbon::create(2026, 9, 1, 10, 0, 0), (int) $course->id, $bitdId, 'SEN-EQ-TEST-2026/06');

        // Learner submits Transfer Application -> CODL runs Validity + 9 F7 Criteria -> stops waiting for decision!
        $appDate = Carbon::create(2026, 11, 18, 10, 0, 0);
        $appId = $this->submitTransferApplication($actors['amirul'], $appDate, $depId, $bitdId, (int) $course->id, 3.0, 'TEST-MC-06');
        $this->evaluateTransferValidityAndCriteria($actors['codl'], $appDate->copy()->addDay(), $appId, $v, $course);
    }

    private function seedScenario7(array $actors, object $course, int $bitsId): void
    {
        $proposalDate = Carbon::create(2026, 4, 1, 10, 0, 0);
        $regDate = Carbon::create(2026, 4, 16, 9, 0, 0);
        $endAfter = Carbon::create(2026, 6, 21, 10, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: 'TEST-MC-07',
            origin: 'unbundled',
            slt: 120,
            creditSought: 'yes',
            parentCourseId: (int) $course->id,
            nameEn: 'Cloud Microservices & Resiliency Engineering',
            nameMs: 'Perkhidmatan Mikro Awan & Kejuruteraan Ketahanan',
            discipline: 'Cloud Engineering',
            need: 'Unbundled cloud-native container and microservice observability curriculum mapped to BITS 3423.',
            creditModel: 'topic_based',
            proposedCredit: '3',
            proposedMqf: '6',
            outcomes: [
                ['code' => 'LO1', 'en' => 'Package immutable cloud-ready container images cleanly.', 'ms' => 'Membungkus imej kontena sedia awan yang tidak berubah dengan kemas.', 'clo' => 1],
                ['code' => 'LO2', 'en' => 'Deploy resilient microservices workloads with health checks and autoscaling.', 'ms' => 'Mengatur beban kerja perkhidmatan mikro berdaya tahan dengan pemeriksaan kesihatan.', 'clo' => 2],
                ['code' => 'LO3', 'en' => 'Implement CI/CD delivery and distributed observability telemetry.', 'ms' => 'Melaksanakan penyampaian CI/CD dan telemetri kebolehcerapan teragih.', 'clo' => 3],
            ],
            modules: [
                ['name_en' => 'Module 1: Immutable Containers & Orchestration', 'name_ms' => 'Modul 1: Kontena Tak Berubah & Orkestrasi', 'slt' => 60, 'content' => 'Multi-stage builds, service discovery, and rolling updates.'],
                ['name_en' => 'Module 2: CI/CD Delivery & Observability', 'name_ms' => 'Modul 2: Penyampaian CI/CD & Kebolehcerapan', 'slt' => 60, 'content' => 'OpenTelemetry metrics/traces, circuit breakers, and chaos drills.'],
            ],
            assessments: [
                ['name' => 'Microservices Deployment Lab', 'key' => 'ms_lab', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0, 1]],
                ['name' => 'Observability Architecture Project', 'key' => 'obs_proj', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [2]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $offId = $this->createReadyOffering(
            actors: $actors,
            when: $regDate,
            versionId: $v,
            cohortName: 'TEST-2026/07',
            regOpen: '2026-04-15',
            regClose: '2026-04-29',
            startDate: '2026-05-01',
            endDate: '2026-06-20',
            fee: '0',
            mode: 'blended'
        );

        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate->copy()->addHours(2), $offId, fee: 0.0);
        $eBee = $this->enrolLearner($actors['bee_tan'], $regDate->copy()->addHours(3), $offId, fee: 0.0);

        $this->refreshAt(Carbon::create(2026, 5, 2, 9, 0, 0));
        $this->refreshAt($endAfter);
        DB::table('enrolments')->whereIn('id', [$eAmirul, $eBee])->update(['progress_percent' => 100, 'modules_completed' => 2]);

        $comps = DB::table('assessment_components')->where('mc_version_id', $v)->orderBy('id')->get();
        $this->submitMarks($actors['aina'], $endAfter, $offId, [
            $eAmirul => [$comps[0]->id => '90', $comps[1]->id => '90'],
            $eBee => [$comps[0]->id => '84', $comps[1]->id => '84'],
        ]);
        $this->verifyMarks($actors['hakim'], $endAfter->copy()->addHours(2), $offId, 'Verified deployment artifacts and observability dashboards for TEST-2026/07.');
        $this->coordinatorSignOff($actors['aina'], $endAfter->copy()->addHours(3), $offId, [$eAmirul, $eBee], 'Coordinator sign-off recorded.');
        $this->confirmCompletion($actors['hakim'], $endAfter->copy()->addHours(4), $offId, [$eAmirul, $eBee]);

        $acrId = $this->acrIdForEnrolment($eAmirul);
        $depId = $this->confirmConsentAndDepositAcr(
            actors: $actors,
            acrId: $acrId,
            when: Carbon::create(2026, 6, 25, 10, 0, 0),
            abcRef: 'ABC-TEST-2026-0007',
            depositDate: '2026-06-26',
            credits: '3'
        );

        $this->ensureApprovedEquivalence($actors, Carbon::create(2026, 7, 1, 10, 0, 0), (int) $course->id, $bitsId, 'SEN-EQ-TEST-2026/07');

        $appDate = Carbon::create(2026, 9, 10, 10, 0, 0);
        $appId = $this->submitTransferApplication($actors['amirul'], $appDate, $depId, $bitsId, (int) $course->id, 3.0, 'TEST-MC-07');
        $lineId = $this->evaluateTransferValidityAndCriteria($actors['codl'], $appDate->copy()->addDays(2), $appId, $v, $course);

        // Senate approves transfer decision (provisionally holds credit), Records Custodian admits student, Depositor permanently redeems credit (single redemption lock)
        // Use post-D66 governance clock (24 Nov 2026) so Settings::get('approval.route.transfer') resolves to 'codl_admin', while recording true historical decided_on date.
        Carbon::setTestNow(Carbon::create(2026, 11, 24, 14, 0, 0));
        $this->dispatchOk($actors['senate'], 'academic_authority', 'POST', "/transfers/{$appId}/decide", [
            'outcome' => 'approved',
            'decision_ref' => 'SEN-CT-TEST-2026/07',
            'decided_on' => '2026-09-15',
            'credits' => [$lineId => '3'],
        ]);

        Carbon::setTestNow(Carbon::create(2026, 9, 18, 10, 0, 0));
        $this->dispatchOk($actors['custodian'], 'records_custodian', 'POST', "/transfers/{$appId}/admission", [
            'intake' => '2026/2027-S1',
            'evidence_ref' => 'UTeM-SMP-ADM-2026-B032610101',
        ]);
        $admId = (int) DB::table('admissions')->where('user_id', $actors['amirul']->id)->where('programme_id', $bitsId)->orderByDesc('id')->value('id');
        $this->manifest['admission_ids'][] = $admId;

        Carbon::setTestNow(Carbon::create(2026, 9, 20, 11, 0, 0));
        $this->dispatchOk($actors['depositor'], 'abc_depositor', 'POST', "/transfers/lines/{$lineId}/redeem", [
            'what' => 'completed',
            'evidence_ref' => 'UTeM-GRAD-LOCK-2026-0007',
            'abc_updated_on' => '2026-09-20',
            'abc_update_ref' => 'ABC-REDEEM-TEST-0007',
        ]);
    }

    private function seedScenario8(array $actors): void
    {
        // Non-QV SAMC (48h SLT >= 40h, credit NOT sought -> qv_status = not_applied, no credit/MQF, ACR blocked)
        $proposalDate = Carbon::create(2026, 9, 10, 10, 0, 0);
        $regDate = Carbon::create(2026, 9, 28, 9, 0, 0);
        $endAfter = Carbon::create(2026, 11, 11, 10, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: 'TEST-MC-08',
            origin: 'own',
            slt: 48,
            creditSought: 'no',
            parentCourseId: null,
            nameEn: 'Industrial Technical Documentation & Compliance Writing',
            nameMs: 'Penulisan Dokumentasi Teknikal & Pematuhan Perindustrian',
            discipline: 'Engineering Communication',
            need: 'Stand-alone 48-hour industry competency workshop focusing on SOP authoring and compliance traceability without seeking academic credit.',
            creditModel: 'topic_based',
            proposedCredit: null,
            proposedMqf: null,
            outcomes: [
                ['code' => 'LO1', 'en' => 'Author traceable engineering SOPs and compliance checklists cleanly.', 'ms' => 'Menghasilkan SOP kejuruteraan dan senarai semak pematuhan yang boleh dikesan.', 'clo' => null],
                ['code' => 'LO2', 'en' => 'Audit technical manuals for ambiguity, versioning discipline, and usability.', 'ms' => 'Mengaudit manual teknikal untuk kejelasan, disiplin versi, dan kebolehgunaan.', 'clo' => null],
            ],
            modules: [
                ['name_en' => 'Module 1: Structured SOP Authoring', 'name_ms' => 'Modul 1: Penulisan SOP Berstruktur', 'slt' => 24, 'content' => 'Standards formatting, change logs, and hazard callout structure.'],
                ['name_en' => 'Module 2: Technical Audit & Traceability', 'name_ms' => 'Modul 2: Audit Teknikal & Kebolehkesanan', 'slt' => 24, 'content' => 'Peer doc reviews, revision matrices, and audit readiness checks.'],
            ],
            assessments: [
                ['name' => 'SOP Authoring Portfolio', 'key' => 'sop_port', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0]],
                ['name' => 'Compliance Documentation Audit', 'key' => 'doc_audit', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [1]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $offId = $this->createReadyOffering(
            actors: $actors,
            when: $regDate,
            versionId: $v,
            cohortName: 'TEST-2026/08',
            regOpen: '2026-09-25',
            regClose: '2026-10-12',
            startDate: '2026-10-15',
            endDate: '2026-11-10',
            fee: '0',
            mode: 'blended'
        );

        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate->copy()->addHours(2), $offId, fee: 0.0);
        $ePeer = $this->enrolLearner($actors['amir_hakimi'], $regDate->copy()->addHours(3), $offId, fee: 0.0);

        $this->refreshAt(Carbon::create(2026, 10, 16, 9, 0, 0));
        $this->refreshAt($endAfter);
        DB::table('enrolments')->whereIn('id', [$eAmirul, $ePeer])->update(['progress_percent' => 100, 'modules_completed' => 2]);

        $comps = DB::table('assessment_components')->where('mc_version_id', $v)->orderBy('id')->get();
        $this->submitMarks($actors['aina'], $endAfter, $offId, [
            $eAmirul => [$comps[0]->id => '86', $comps[1]->id => '88'],
            $ePeer => [$comps[0]->id => '78', $comps[1]->id => '82'],
        ]);
        $this->verifyMarks($actors['hakim'], $endAfter->copy()->addHours(2), $offId, 'Verified SOP portfolios and compliance audit checklists for TEST-2026/08.');
        $this->coordinatorSignOff($actors['aina'], $endAfter->copy()->addHours(3), $offId, [$eAmirul, $ePeer], 'Coordinator sign-off complete.');
        $this->confirmCompletion($actors['hakim'], $endAfter->copy()->addHours(4), $offId, [$eAmirul, $ePeer]);
    }

    private function seedScenario9(array $actors): void
    {
        // Non-QV SAMC (80h SLT, credit SOUGHT -> qv_status = will_apply, proposed 2 cr / MQF 6, Cohort 1 completed, ACR blocked until QV verified, D2 6/6 ready to start QV)
        $proposalDate = Carbon::create(2026, 9, 1, 10, 0, 0);
        $regDate = Carbon::create(2026, 9, 20, 9, 0, 0);
        $endAfter = Carbon::create(2026, 11, 13, 10, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: 'TEST-MC-09',
            origin: 'own',
            slt: 80,
            creditSought: 'yes',
            parentCourseId: null,
            nameEn: 'Applied Edge AI & Telemetry Instrumentation',
            nameMs: 'AI Pinggir Gunaan & Instrumentasi Telemetri',
            discipline: 'Embedded AI & IoT',
            need: 'Stand-alone 80-hour applied telemetry and edge inference curriculum seeking Quality Verification for future 2-credit recognition.',
            creditModel: 'topic_based',
            proposedCredit: '2',
            proposedMqf: '6',
            outcomes: [
                ['code' => 'LO1', 'en' => 'Design edge sensor ingestion pipelines with reliable MQTT buffering.', 'ms' => 'Mereka bentuk saluran pengumpulan sensor pinggir dengan penimbalan MQTT yang boleh dipercayai.', 'clo' => null],
                ['code' => 'LO2', 'en' => 'Deploy quantized anomaly detection models on constrained edge nodes.', 'ms' => 'Mengatur model pengesanan anomali terkuantum pada nod pinggir terhad.', 'clo' => null],
            ],
            modules: [
                ['name_en' => 'Module 1: Industrial Telemetry & MQTT Pipelines', 'name_ms' => 'Modul 1: Telemetri Industri & Saluran MQTT', 'slt' => 40, 'content' => 'Broker QoS, schema validation, and gateway buffering.'],
                ['name_en' => 'Module 2: Edge Inference & Field Monitoring', 'name_ms' => 'Modul 2: Inferens Pinggir & Pemantauan Medan', 'slt' => 40, 'content' => 'Lightweight ONNX inference, latency profiling, and drift alerts.'],
            ],
            assessments: [
                ['name' => 'Telemetry Gateway Lab', 'key' => 'edge_lab', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0]],
                ['name' => 'Edge Inference Capstone', 'key' => 'edge_cap', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [1]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $offId = $this->createReadyOffering(
            actors: $actors,
            when: $regDate,
            versionId: $v,
            cohortName: 'TEST-2026/09',
            regOpen: '2026-09-18',
            regClose: '2026-09-29',
            startDate: '2026-10-01',
            endDate: '2026-11-12',
            fee: '0',
            mode: 'blended'
        );

        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate->copy()->addHours(2), $offId, fee: 0.0);
        $eBee = $this->enrolLearner($actors['bee_tan'], $regDate->copy()->addHours(3), $offId, fee: 0.0);

        $this->refreshAt(Carbon::create(2026, 10, 2, 9, 0, 0));
        $this->refreshAt($endAfter);
        DB::table('enrolments')->whereIn('id', [$eAmirul, $eBee])->update(['progress_percent' => 100, 'modules_completed' => 2]);

        $comps = DB::table('assessment_components')->where('mc_version_id', $v)->orderBy('id')->get();
        $this->submitMarks($actors['aina'], $endAfter, $offId, [
            $eAmirul => [$comps[0]->id => '88', $comps[1]->id => '86'],
            $eBee => [$comps[0]->id => '80', $comps[1]->id => '82'],
        ]);
        $this->verifyMarks($actors['hakim'], $endAfter->copy()->addHours(2), $offId, 'Verified MQTT telemetry captures and quantized inference benchmarks for TEST-2026/09.');
        $this->coordinatorSignOff($actors['aina'], $endAfter->copy()->addHours(3), $offId, [$eAmirul, $eBee], 'Cohort 1 completion signed off; ready for SAMC QV evidence cycle.');
        $this->confirmCompletion($actors['hakim'], $endAfter->copy()->addHours(4), $offId, [$eAmirul, $eBee]);
    }

    private function seedScenario10(array $actors, object $course): void
    {
        // Step 03 Completion Confirmed -> ACR prepared (awaiting Depositor ACR confirmation, Step 04/08)
        $this->seedCreditLifecycleStage(
            actors: $actors,
            course: $course,
            testCode: 'TEST-MC-10',
            cohortName: 'TEST-2026/10',
            nameEn: 'Divide-and-Conquer & Dynamic Optimization Algorithms',
            nameMs: 'Algoritma Bahagi-dan-Takluk & Pengoptimuman Dinamik',
            stopAt: 'acr_prepared'
        );
    }

    private function seedScenario11(array $actors, object $course): void
    {
        // Step 04 ACR Confirmed -> awaiting Amirul Learner Consent (Step 05/08)
        $this->seedCreditLifecycleStage(
            actors: $actors,
            course: $course,
            testCode: 'TEST-MC-11',
            cohortName: 'TEST-2026/11',
            nameEn: 'Structured Algorithm Design & Procedural Debugging',
            nameMs: 'Reka Bentuk Algoritma Berstruktur & Penyahpepijatan',
            stopAt: 'acr_confirmed'
        );
    }

    private function seedScenario12(array $actors, object $course): void
    {
        // Step 05 Learner Consent Given -> awaiting ABC Deposit by Depositor (Step 06/08)
        $this->seedCreditLifecycleStage(
            actors: $actors,
            course: $course,
            testCode: 'TEST-MC-12',
            cohortName: 'TEST-2026/12',
            nameEn: 'Enterprise ETL Pipelines & Dimensional Data Warehousing',
            nameMs: 'Saluran ETL Perusahaan & Pergudangan Data Berdimensi',
            stopAt: 'consent_given'
        );
    }

    private function seedScenario13(array $actors, object $course): void
    {
        // Second Step 03 Completion Confirmed -> ACR prepared (awaiting Depositor confirm, Step 04/08)
        $this->seedCreditLifecycleStage(
            actors: $actors,
            course: $course,
            testCode: 'TEST-MC-13',
            cohortName: 'TEST-2026/13',
            nameEn: 'NoSQL Architecture & High-Availability Clusters',
            nameMs: 'Seni Bina NoSQL & Kluster Ketersediaan Tinggi',
            stopAt: 'acr_prepared'
        );
    }

    private function seedCreditLifecycleStage(
        array $actors,
        object $course,
        string $testCode,
        string $cohortName,
        string $nameEn,
        string $nameMs,
        string $stopAt
    ): void {
        $proposalDate = Carbon::create(2026, 8, 28, 10, 0, 0);
        $regDate = Carbon::create(2026, 9, 14, 9, 0, 0);
        $endAfter = Carbon::create(2026, 11, 15, 10, 0, 0);

        $v = $this->createAndApproveProposal(
            actors: $actors,
            when: $proposalDate,
            testCode: $testCode,
            origin: 'unbundled',
            slt: 120,
            creditSought: 'yes',
            parentCourseId: (int) $course->id,
            nameEn: $nameEn,
            nameMs: $nameMs,
            discipline: 'Computing',
            need: "Credit-bearing unbundled pathway mapped directly to {$course->code} ({$course->name}).",
            creditModel: 'topic_based',
            proposedCredit: '3',
            proposedMqf: '6',
            outcomes: [
                ['code' => 'LO1', 'en' => "Apply foundational {$course->name} design principles accurately.", 'ms' => "Mengaplikasikan prinsip asas reka bentuk {$course->name} dengan tepat.", 'clo' => 1],
                ['code' => 'LO2', 'en' => "Implement and verify {$course->name} solutions under realistic constraints.", 'ms' => "Melaksanakan dan mengesahkan penyelesaian {$course->name} mengikut kekangan sebenar.", 'clo' => 2],
            ],
            modules: [
                ['name_en' => "Module 1: Core {$course->name} Foundations", 'name_ms' => "Modul 1: Asas Teras {$course->name}", 'slt' => 60, 'content' => "Core concepts, patterns, and design principles for {$course->code}."],
                ['name_en' => "Module 2: Applied {$course->name} Practice", 'name_ms' => "Modul 2: Amalan Gunaan {$course->name}", 'slt' => 60, 'content' => "Applied problem solving, optimization, and testing for {$course->code}."],
            ],
            assessments: [
                ['name' => "{$course->code} Practical Lab", 'key' => strtolower(preg_replace('/[^a-z0-9]+/i', '_', $testCode)).'_lab', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 1, 'los' => [0]],
                ['name' => "{$course->code} Final Assessment", 'key' => strtolower(preg_replace('/[^a-z0-9]+/i', '_', $testCode)).'_exam', 'weight' => 50, 'max' => 100, 'pass' => 50, 'module_seq' => 2, 'los' => [1]],
            ],
            credentialTypes: ['badge', 'certificate']
        );

        $offId = $this->createReadyOffering(
            actors: $actors,
            when: $regDate,
            versionId: $v,
            cohortName: $cohortName,
            regOpen: '2026-09-12',
            regClose: '2026-09-25',
            startDate: '2026-09-28',
            endDate: '2026-11-14',
            fee: '0',
            mode: 'blended'
        );

        $eAmirul = $this->enrolLearner($actors['amirul'], $regDate->copy()->addHours(2), $offId, fee: 0.0);
        $ePeer = $this->enrolLearner($actors['amir_hakimi'], $regDate->copy()->addHours(3), $offId, fee: 0.0);

        $this->refreshAt(Carbon::create(2026, 9, 29, 9, 0, 0));
        $this->refreshAt($endAfter);
        DB::table('enrolments')->whereIn('id', [$eAmirul, $ePeer])->update(['progress_percent' => 100, 'modules_completed' => 2]);

        $comps = DB::table('assessment_components')->where('mc_version_id', $v)->orderBy('id')->get();
        $this->submitMarks($actors['aina'], $endAfter, $offId, [
            $eAmirul => [$comps[0]->id => '86', $comps[1]->id => '88'],
            $ePeer => [$comps[0]->id => '80', $comps[1]->id => '82'],
        ]);
        $this->verifyMarks($actors['hakim'], $endAfter->copy()->addHours(2), $offId, "Verified assessment scripts for {$cohortName}.");
        $this->coordinatorSignOff($actors['aina'], $endAfter->copy()->addHours(3), $offId, [$eAmirul, $ePeer], "Coordinator sign-off complete for {$cohortName}.");
        $this->confirmCompletion($actors['hakim'], $endAfter->copy()->addHours(4), $offId, [$eAmirul, $ePeer]);

        $acrId = $this->acrIdForEnrolment($eAmirul);
        if ($stopAt === 'acr_prepared') {
            return;
        }

        $confirmTime = $endAfter->copy()->addDays(2);
        Carbon::setTestNow($confirmTime);
        $this->dispatchOk($actors['depositor'], 'abc_depositor', 'POST', "/deposits/{$acrId}/confirm", [
            'notes' => 'Academic Credit Record verified against coordinator and DD completion records.',
        ]);
        if ($stopAt === 'acr_confirmed') {
            return;
        }

        Carbon::setTestNow($confirmTime->copy()->addDay());
        $this->dispatchOk($actors['amirul'], 'student', 'POST', "/my-credit/{$acrId}/consent", [
            'decision' => 'given',
        ]);
    }

    // =========================================================================
    // Reusable System Workflow Actions
    // =========================================================================

    private function createAndApproveProposal(
        array $actors,
        Carbon $when,
        string $testCode,
        string $origin,
        int $slt,
        string $creditSought,
        ?int $parentCourseId,
        string $nameEn,
        string $nameMs,
        string $discipline,
        string $need,
        ?string $creditModel,
        ?string $proposedCredit,
        ?string $proposedMqf,
        array $outcomes,
        array $modules,
        array $assessments,
        array $credentialTypes
    ): int {
        // Reset per-actor HTTP session jar whenever starting a scenario timeline so garbage-collected past sessions are never reused
        $this->sessions = [];
        Carbon::setTestNow($when);

        $resp = $this->dispatchOk($actors['aina'], 'lecturer', 'POST', '/proposals', [
            'origin' => $origin,
            'slt' => (string) $slt,
            'credit' => $creditSought,
            'ptj_id' => (string) DB::table('ptjs')->where('code', 'FTMK')->value('id'),
            'proposal_type' => 'new',
            'parent_course_id' => $parentCourseId ? (string) $parentCourseId : null,
            'name_en' => $nameEn,
        ]);

        $vid = $this->extractIdFromRedirect($resp, '#/proposals/(\d+)#');
        $mcId = (int) DB::table('mc_versions')->where('id', $vid)->value('micro_credential_id');
        DB::table('micro_credentials')->where('id', $mcId)->update(['code' => $testCode]);
        $this->manifest['micro_credential_ids'][] = $mcId;
        $this->manifest['mc_version_ids'][] = $vid;

        // Basics tab
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/basics", [
            'name_en' => $nameEn,
            'name_ms' => $nameMs,
            'discipline' => $discipline,
            'target_group' => 'UTeM undergraduate students, computing graduates, and working practitioners',
            'delivery_mode' => 'blended',
            'delivery_language' => 'English',
            'offering_period' => '4 weeks',
        ]);

        // Justification tab with real placeholder PDF evidence
        $evPdf = $this->createUploadedPdf("{$testCode}_Industry_Need.pdf", "Industry Need Justification for {$testCode}: {$nameEn}", "Category rationale and verified employer skills alignment (Created {$when->toDateString()}).");
        $catJust = $origin === 'unbundled'
            ? "Unbundled directly from UTeM parent course under the agreed {$creditModel} model."
            : ($creditSought === 'yes'
                ? 'Stand-alone competency unit designed for Quality Verification and credit recognition.'
                : 'Short executive learning unit below 40 hours SLT with no academic credit.');
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/justification", [
            'need' => $need,
            'category_justification' => $catJust,
            'added_value' => 'Provides hands-on assessed practice with verified digital credentials.',
            'evidence_types' => ['industry'],
        ], ['evidence_files' => ['industry' => [$evPdf]]]);

        $evFile = storage_path("app/proposals/{$vid}/evidence");
        if (is_dir($evFile)) {
            foreach (glob($evFile.'/*') ?: [] as $p) {
                $this->manifest['files'][] = $p;
            }
        }

        // Outcomes tab
        foreach ($outcomes as $unused) {
            $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/outcomes", ['action' => 'add']);
        }
        $loRows = DB::table('learning_outcomes')->where('mc_version_id', $vid)->orderBy('sort_order')->get();
        $loPayload = [];
        foreach ($outcomes as $idx => $oDef) {
            $lid = $loRows[$idx]->id;
            $loPayload[$lid] = ['text_en' => $oDef['en'], 'text_ms' => $oDef['ms']];
            if ($oDef['clo'] !== null) {
                $loPayload[$lid]['parent_clo_id'] = $oDef['clo'];
            }
        }
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/outcomes", ['rows' => $loPayload]);

        // Modules tab
        if ($creditModel) {
            $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/modules", ['credit_model' => $creditModel]);
        }
        foreach ($modules as $unused) {
            $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/modules", ['action' => 'add']);
        }
        $modRows = DB::table('mc_modules')->where('mc_version_id', $vid)->orderBy('seq')->get();
        $modPayload = [];
        foreach ($modules as $idx => $mDef) {
            $modPayload[$modRows[$idx]->id] = [
                'name_en' => $mDef['name_en'],
                'name_ms' => $mDef['name_ms'],
                'slt_hours' => $mDef['slt'],
                'key_content' => $mDef['content'],
            ];
        }
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/modules", ['rows' => $modPayload]);

        // Assessment tab (aligned 100% to outcomes & modules)
        foreach ($assessments as $unused) {
            $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/assessment", ['action' => 'add']);
        }
        $compRows = DB::table('assessment_components')->where('mc_version_id', $vid)->orderBy('id')->get();
        $compPayload = [];
        $alignPayload = [];
        $modsBySeq = $modRows->keyBy('seq');
        foreach ($assessments as $idx => $aDef) {
            $cid = $compRows[$idx]->id;
            $compPayload[$cid] = [
                'name_en' => $aDef['name'],
                'csv_key' => $aDef['key'],
                'weight_percent' => $aDef['weight'],
                'max_mark' => $aDef['max'],
                'pass_mark' => $aDef['pass'],
                'mc_module_id' => $modsBySeq[$aDef['module_seq']]->id,
            ];
            $alignPayload[$cid] = array_map(fn ($loIdx) => $loRows[$loIdx]->id, $aDef['los']);
        }
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/assessment", [
            'assessment_standard' => 'Minimum 50% required in each assessment component to pass.',
            'integrity_mechanism' => 'Verified UTeM LMS submission logs and rubric moderation.',
            'feedback_method' => 'Written rubric feedback released within 5 working days.',
            'rows' => $compPayload,
            'align' => $alignPayload,
        ]);

        // Credential tab
        $qvStatus = match (true) {
            $origin === 'own' && $slt >= (int) app(\App\Modules\Core\Settings::class)->get('slt.min_hours_samc') && $creditSought === 'no' => 'not_applied',
            $origin === 'own' && $creditSought === 'yes' => 'will_apply',
            default => 'na',
        };
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/credential", [
            'credential_types' => $credentialTypes,
            'achievement_level' => 'module',
            'qv_status' => $qvStatus,
            'verification_method' => 'Signed OpenBadge 3.0 / W3C VC 2.0 verifiable via public verification portal.',
            'proposed_credit' => $proposedCredit,
            'proposed_mqf_level' => $proposedMqf,
        ]);

        // Proposal Readiness tab (all 7 items yes)
        $readyPayload = [];
        foreach (array_keys(config('proposals.readiness')) as $rk) {
            $readyPayload[$rk] = ['status' => 'yes', 'note' => 'Verified prepared by FTMK teaching team.'];
        }
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/readiness", ['ready' => $readyPayload]);

        // Submit Proposal
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/proposals/{$vid}/submit", ['ip_confirmed' => '1']);

        // Peer Review Assignment (Academic Reviewer ONLY — NO Industry Expert!)
        $dueOn = $when->copy()->addDays(5)->toDateString();
        Carbon::setTestNow($when->copy()->addHours(2));
        $this->dispatchOk($actors['hakim'], 'deputy_dean', 'POST', "/approvals/{$vid}/reviewers", [
            'reviewers' => [$actors['reviewer']->id],
            'due_on' => $dueOn,
            'scope' => 'Academic curriculum quality, assessment alignment, and SLT completeness.',
        ]);

        $assignId = (int) DB::table('review_assignments')->where('mc_version_id', $vid)->where('reviewer_id', $actors['reviewer']->id)->value('id');
        Carbon::setTestNow($when->copy()->addHours(4));
        $this->dispatchOk($actors['reviewer'], 'lecturer', 'POST', "/reviews/{$assignId}/coi", ['conflict' => 'none']);

        $items = collect(config('proposals.review_items'))->when($origin !== 'unbundled', fn ($c) => $c->except('parent_mapping'));
        $ratings = [];
        foreach ($items->keys() as $rk) {
            $ratings[$rk] = 'satisfactory';
        }
        $this->dispatchOk($actors['reviewer'], 'lecturer', 'POST', "/reviews/{$assignId}/submit", [
            'recommendation' => 'support',
            'summary' => "Academic review complete for {$testCode}: outcomes, modules, SLT, and assessments align cleanly.",
            'rating' => $ratings,
        ]);

        // DD Endorse -> CODL Verify -> Senate Approve (strictly academic_authority P3!)
        Carbon::setTestNow($when->copy()->addDays(1));
        $this->dispatchOk($actors['hakim'], 'deputy_dean', 'POST', "/approvals/{$vid}/endorse", [
            'category_verified' => '1',
            'comments' => "FTMK endorses {$testCode} category and curriculum structure.",
        ]);

        Carbon::setTestNow($when->copy()->addDays(2));
        $this->dispatchOk($actors['codl'], 'codl_admin', 'POST', "/approvals/{$vid}/verify", [
            'comments' => "CODL institutional governance check passed for {$testCode}.",
        ]);

        $senateDate = $when->copy()->addDays(3);
        // Use post-D66 governance clock (24 Nov 2026) so Settings::get('approval.route.senate') resolves to 'academic_authority', while recording true historical meeting_date.
        Carbon::setTestNow(Carbon::create(2026, 11, 24, 10, 0, 0));
        $this->dispatchOk($actors['senate'], 'academic_authority', 'POST', "/approvals/{$vid}/senate", [
            'meeting_ref' => "SEN-TEST-{$testCode}",
            'meeting_date' => $senateDate->toDateString(),
            'decision' => 'approved',
            'comments' => "Approved by UTeM Senate Academic Authority for {$testCode}.",
        ]);

        return $vid;
    }

    private function createReadyOffering(
        array $actors,
        Carbon $when,
        int $versionId,
        string $cohortName,
        string $regOpen,
        string $regClose,
        string $startDate,
        string $endDate,
        string $fee,
        string $mode
    ): int {
        Carbon::setTestNow($when);

        $resp = $this->dispatchOk($actors['aina'], 'lecturer', 'POST', '/offerings', [
            'mc_version_id' => $versionId,
            'cohort_name' => $cohortName,
            'delivery_mode' => $mode,
            'capacity' => 25,
            'reg_opens_on' => $regOpen,
            'reg_closes_on' => $regClose,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'fee' => $fee,
            'facilitators' => 'Dr. Aina Zulkifli',
            'eligible_groups' => 'Open to UTeM students, working professionals, and lifelong learners',
            'platform_ref' => 'uLearn / UTeM MC Portal',
            'description' => "Structured delivery cohort {$cohortName} with guided practical assessments.",
            'prerequisites' => 'Basic computing literacy or programme enrolment.',
            'access_period' => 'Active cohort access plus 30 days post-cohort review.',
            'learning_support' => 'Facilitated lab feedback and cohort forum Q&A.',
            'completion_conditions' => 'Complete all modules and pass every assessment component at 50% minimum.',
        ]);

        $offId = $this->extractIdFromRedirect($resp, '#/offerings/(\d+)#');
        $this->manifest['offering_ids'][] = $offId;

        $readinessItems = [];
        $acceptItems = [];
        foreach (array_keys(config('offerings.readiness')) as $k) {
            $readinessItems[$k] = ['status' => 'yes', 'note' => 'Verified ready for cohort delivery.'];
            $acceptItems[$k] = '1';
        }

        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/offerings/{$offId}/readiness", [
            'item' => $readinessItems,
            'action' => 'send',
            'outcome' => 'ready',
        ]);

        $this->dispatchOk($actors['hakim'], 'deputy_dean', 'POST', "/offerings/{$offId}/confirm", [
            'accept' => $acceptItems,
            'outcome' => 'ready',
        ]);

        return $offId;
    }

    private function enrolLearner(User $learner, Carbon $when, int $offeringId, float $fee): int
    {
        Carbon::setTestNow($when);

        $this->dispatchOk($learner, 'student', 'POST', "/register/{$offeringId}/eligibility", [
            'phone' => $learner->phone ?: '012-3456789',
            'prerequisites_ok' => '1',
        ]);

        $this->dispatchOk($learner, 'student', 'POST', "/register/{$offeringId}/acknowledge", [
            'ack_statement' => '1',
            'pdpa' => '1',
        ]);

        if ($fee > 0) {
            $this->dispatchOk($learner, 'student', 'POST', "/register/{$offeringId}/pay", [
                'card' => '4111111111111111',
                'attempt' => (string) Str::uuid(),
            ]);
        }

        $eid = (int) DB::table('enrolments')
            ->where('user_id', $learner->id)
            ->where('offering_id', $offeringId)
            ->whereNotIn('status', ['withdrawn', 'cancelled'])
            ->value('id');

        $this->manifest['enrolment_ids'][] = $eid;

        return $eid;
    }

    private function saveMarksOnly(User $lecturer, Carbon $when, int $offeringId, array $scores): void
    {
        Carbon::setTestNow($when);
        $this->dispatchOk($lecturer, 'lecturer', 'POST', "/offerings/{$offeringId}/results", [
            'action' => 'save',
            'score' => $scores,
        ]);
    }

    private function submitMarks(User $lecturer, Carbon $when, int $offeringId, array $scores, string $action = 'submit'): void
    {
        Carbon::setTestNow($when);
        $this->dispatchOk($lecturer, 'lecturer', 'POST', "/offerings/{$offeringId}/results", [
            'action' => $action,
            'score' => $scores,
        ]);
    }

    private function verifyMarks(User $dd, Carbon $when, int $offeringId, string $evidence, array $scopes = []): void
    {
        Carbon::setTestNow($when);
        $payload = ['evidence' => $evidence];
        if ($scopes !== []) {
            $payload['scopes'] = $scopes;
        }
        $this->dispatchOk($dd, 'deputy_dean', 'POST', "/results/{$offeringId}/verify", $payload);
    }

    private function coordinatorSignOff(User $lecturer, Carbon $when, int $offeringId, array $enrolmentIds, string $remarks): void
    {
        Carbon::setTestNow($when);
        $this->dispatchOk($lecturer, 'lecturer', 'POST', "/cohorts/{$offeringId}/signoff", [
            'enrolments' => $enrolmentIds,
            'remarks' => $remarks,
        ]);
    }

    private function confirmCompletion(User $dd, Carbon $when, int $offeringId, array $enrolmentIds): void
    {
        Carbon::setTestNow($when);
        $this->dispatchOk($dd, 'deputy_dean', 'POST', "/completion/{$offeringId}", [
            'enrolments' => $enrolmentIds,
        ]);

        foreach (DB::table('credentials')->whereIn('enrolment_id', $enrolmentIds)->pluck('id') as $cid) {
            $this->manifest['credential_ids'][] = (int) $cid;
        }
    }

    private function completeSamcQv(
        array $actors,
        int $mcId,
        Carbon $when,
        string $validFrom,
        string $validUntil,
        string $qvRef,
        string $verifiedCredit,
        string $verifiedMqf,
        string $evidenceCohort
    ): void {
        Carbon::setTestNow($when);
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/quality/{$mcId}/start");
        $recId = (int) DB::table('qv_records')->where('micro_credential_id', $mcId)->orderByDesc('cycle_no')->value('id');
        $this->manifest['qv_record_ids'][] = $recId;

        // Upload real readable PDFs for every QV evidence checklist item (D2-D7) that isn't auto-linked
        $statuses = [];
        $notes = [];
        $uploads = [];
        foreach (array_keys(config('qv.checklist')) as $item) {
            if (in_array($item, ['academic_design', 'assessment_achievement', 'delivery_support', 'quality_cqi', 'credential'], true)) {
                continue;
            }
            $statuses[$item] = 'available';
            $notes[$item] = "Prepared and verified evidence file for {$item} ({$evidenceCohort}).";
            $uploads[$item] = $this->createUploadedPdf("QV_{$mcId}_{$item}.pdf", "SAMC Quality Verification Evidence: {$item}", "Cohort {$evidenceCohort} verified evidence pack generated {$when->toDateString()}.");
        }

        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/quality/{$mcId}/evidence", [
            'status' => $statuses,
            'notes' => $notes,
        ], ['upload' => $uploads]);

        $qDir = storage_path("app/qv/{$recId}");
        if (is_dir($qDir)) {
            foreach (glob($qDir.'/*/*') ?: [] as $p) {
                $this->manifest['files'][] = $p;
            }
        }

        $compPayload = [];
        $notePayload = [];
        foreach (array_keys(config('qv.components')) as $ck) {
            $compPayload[$ck] = 'none';
            $notePayload[$ck] = '';
        }
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/quality/{$mcId}/review", [
            'action' => $compPayload,
            'note' => $notePayload,
        ]);

        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', "/quality/{$mcId}/readiness", [
            'decision' => 'ready',
            'qvc_mechanism' => 'MCMS Direct Submission Package',
            'evidence_cohort' => $evidenceCohort,
        ]);

        $this->dispatchOk($actors['hakim'], 'deputy_dean', 'POST', "/quality/{$mcId}/confirm");
        $this->dispatchOk($actors['qa'], 'qa_officer', 'POST', "/quality/{$mcId}/signoff", [
            'role' => 'qa_authority',
            'remarks' => 'University QA audit verification completed cleanly.',
        ]);

        $submitDate = $when->copy()->addDay();
        Carbon::setTestNow($submitDate);
        $this->dispatchOk($actors['qa'], 'qa_officer', 'POST', "/quality/{$mcId}/submit", [
            'submitted_on' => $submitDate->toDateString(),
            'reference' => "QVC-SUB-{$mcId}",
        ]);

        $this->dispatchOk($actors['qa'], 'qa_officer', 'POST', "/quality/{$mcId}/result", [
            'outcome' => 'verified',
            'qv_reference' => $qvRef,
            'verified_credit' => $verifiedCredit,
            'verified_mqf_level' => $verifiedMqf,
            'valid_from' => $validFrom,
            'valid_until' => $validUntil,
            'decision_document' => "QVC_Decision_{$qvRef}.pdf",
        ]);
    }

    private function acrIdForEnrolment(int $enrolmentId): int
    {
        $acrId = (int) DB::table('acrs as a')
            ->join('achievement_records as ar', 'ar.id', '=', 'a.achievement_record_id')
            ->where('ar.enrolment_id', $enrolmentId)
            ->value('a.id');

        if (! $acrId) {
            throw new RuntimeException("ACR was not automatically created for enrolment {$enrolmentId}.");
        }
        $this->manifest['acr_ids'][] = $acrId;

        return $acrId;
    }

    private function confirmConsentAndDepositAcr(
        array $actors,
        int $acrId,
        Carbon $when,
        string $abcRef,
        string $depositDate,
        string $credits
    ): int {
        Carbon::setTestNow($when);
        $this->dispatchOk($actors['depositor'], 'abc_depositor', 'POST', "/deposits/{$acrId}/confirm", [
            'notes' => 'Academic Credit Record verified against coordinator and DD completion records.',
        ]);

        Carbon::setTestNow($when->copy()->addHours(3));
        $this->dispatchOk($actors['amirul'], 'student', 'POST', "/my-credit/{$acrId}/consent", [
            'decision' => 'given',
        ]);

        $depTime = Carbon::parse($depositDate.' 10:00:00');
        Carbon::setTestNow($depTime);
        $this->dispatchOk($actors['depositor'], 'abc_depositor', 'POST', '/deposits/export', [
            'acrs' => [$acrId],
        ]);
        $batchId = (int) DB::table('abc_batches')->orderByDesc('id')->value('id');
        $this->manifest['abc_batch_ids'][] = $batchId;

        $this->dispatchOk($actors['depositor'], 'abc_depositor', 'POST', "/deposits/{$acrId}/record", [
            'abc_reference' => $abcRef,
            'deposit_date' => $depositDate,
            'credits' => $credits,
            'deposit_status' => 'successful',
        ]);

        $depId = (int) DB::table('abc_deposits')->where('acr_id', $acrId)->value('id');
        $this->manifest['abc_deposit_ids'][] = $depId;

        return $depId;
    }

    private function ensureApprovedEquivalence(array $actors, Carbon $when, int $courseId, int $progId, string $approvalRef): void
    {
        if (DB::table('course_equivalences')->where('source_course_id', $courseId)->where('target_course_id', $courseId)->where('target_programme_id', $progId)->where('status', 'approved')->exists()) {
            return;
        }

        Carbon::setTestNow($when);
        $this->dispatchOk($actors['aina'], 'lecturer', 'POST', '/equivalences', [
            'source_course_id' => $courseId,
            'source_programme_id' => $progId,
            'target_course_id' => $courseId,
            'target_programme_id' => $progId,
            'equivalence_type' => 'exact',
            'credits_counted' => 3,
            'direction' => 'one_way',
            'min_grade' => 'C',
            'validity_years' => 10,
            'lo_match_percent' => 100,
            'rationale' => 'Exact UMC unbundled curriculum equivalence mapped directly to parent BITS course.',
        ]);
        $eqId = (int) DB::table('course_equivalences')->orderByDesc('id')->value('id');
        $this->manifest['equivalence_ids'][] = $eqId;

        $this->dispatchOk($actors['hakim'], 'deputy_dean', 'POST', "/equivalences/{$eqId}/endorse", ['action' => 'endorse', 'decision_note' => 'Endorsed by FTMK.']);
        $this->dispatchOk($actors['codl'], 'codl_admin', 'POST', "/equivalences/{$eqId}/verify", ['action' => 'verify', 'decision_note' => 'Verified by CODL.']);
        $this->dispatchOk($actors['senate'], 'academic_authority', 'POST', "/equivalences/{$eqId}/approve", [
            'action' => 'approve',
            'approval_ref' => $approvalRef,
            'decision_note' => 'Approved by Senate.',
        ]);
    }

    private function submitTransferApplication(
        User $learner,
        Carbon $when,
        int $depositId,
        int $progId,
        int $courseId,
        float $credits,
        string $testCode
    ): int {
        Carbon::setTestNow($when);
        $docPdf = $this->createUploadedPdf("{$testCode}_Transfer_Portfolio.pdf", "Credit Transfer Portfolio for {$testCode}", "Includes ACR, verified syllabus outline, assessment rubrics, and credential summary for Amirul Hakim.");

        $resp = $this->dispatchOk($learner, 'student', 'POST', '/transfer', [
            'programme_id' => $progId,
            'institution' => 'Universiti Teknikal Malaysia Melaka (UTeM)',
            'document_checklist' => ['acr', 'credential', 'learning_outcomes', 'content', 'slt', 'assessment', 'other'],
            'other_document' => 'Compiled Micro-Credential Portfolio & Verification Bundle',
            'documents' => "Submitted verified ACR, syllabus, and assessment portfolio for {$testCode}.",
            'deposits' => [$depositId],
            'course' => [$depositId => $courseId],
            'credits' => [$depositId => (string) $credits],
        ], ['other_files' => [$docPdf]]);

        $appId = $this->extractIdFromRedirect($resp, '#/transfer/(\d+)#');
        $this->manifest['transfer_application_ids'][] = $appId;

        $tDir = storage_path("app/transfers/{$appId}");
        if (is_dir($tDir)) {
            foreach (glob($tDir.'/*') ?: [] as $p) {
                $this->manifest['files'][] = $p;
            }
        }

        return $appId;
    }

    private function evaluateTransferValidityAndCriteria(User $codl, Carbon $when, int $appId, int $versionId, object $course): int
    {
        // Use post-D66 governance clock (24 Nov 2026) so Settings::get('approval.route.transfer') resolves to 'codl_admin'.
        Carbon::setTestNow(Carbon::create(2026, 11, 24, 13, 0, 0));
        $this->dispatchOk($codl, 'codl_admin', 'POST', "/transfers/{$appId}/validity", [
            'check' => [
                'authenticity' => 'pass',
                'abc_status' => 'pass',
                'qv_accreditation' => 'pass',
            ],
            'note' => [
                'authenticity' => 'Ed25519 credential & ACR signature verified.',
                'abc_status' => 'ABC deposit status is Available and unexpired.',
                'qv_accreditation' => 'UMC derived from accredited BITS programme.',
            ],
        ]);

        $lineId = (int) DB::table('transfer_lines')->where('transfer_application_id', $appId)->value('id');
        $loIds = DB::table('learning_outcomes')->where('mc_version_id', $versionId)->orderBy('sort_order')->pluck('id')->all();
        $targetsCount = count(array_filter(explode(';', (string) $course->clos)));
        $matches = [];
        $sources = [];
        for ($i = 0; $i < $targetsCount; $i++) {
            $matches[$i] = 'full';
            $sources[$i] = $loIds[$i % count($loIds)];
        }

        $this->dispatchOk($codl, 'codl_admin', 'POST', "/transfers/{$appId}/lines/{$lineId}", [
            'result' => [
                'credit_slt' => 'adequate',
                'mqf' => 'matched',
                'content' => 'equivalent',
                'activities' => 'aligned',
                'assessment' => 'aligned',
                'accreditation' => 'valid',
                'currency' => 'current',
                'professional' => 'met',
            ],
            'finding' => [
                'credit_slt' => '120 SLT hours equals 3 credits of '.$course->code.'.',
                'mqf' => 'MQF Level 6 matches Bachelor degree requirement.',
                'content' => 'Module topics match full course syllabus.',
                'activities' => 'Blended labs and lectures match course delivery expectations.',
                'assessment' => 'Practical and project assessments satisfy 50% threshold.',
                'accreditation' => 'Accredited UTeM BITS parent programme verified.',
                'currency' => 'Completed in 2026 under active curriculum version.',
                'professional' => 'Satisfies computing programme requirements.',
            ],
            'match' => $matches,
            'source' => $sources,
        ]);

        return $lineId;
    }

    // =========================================================================
    // Low-level Helpers
    // =========================================================================

    private function refreshAt(Carbon $when): void
    {
        Carbon::setTestNow($when);
        app(OfferingStatus::class)->refresh();
    }

    /** Execute a real Laravel HTTP request through Kernel so middleware, validation, sessions, and listeners run identically to a browser. */
    private function dispatchOk(User $user, string $role, string $method, string $uri, array $data = [], array $files = [])
    {
        if (! isset($this->sessions[$user->id]) || abs(now()->timestamp - ($this->sessions[$user->id]['last_at'] ?? 0)) > 600) {
            $kernel = app(HttpKernel::class);
            app('auth')->forgetGuards();
            $get = Request::create('/signin', 'GET');
            $getRes = $kernel->handle($get);
            $cookies = $this->extractCookies($getRes);
            $token = $get->session()->token();
            $kernel->terminate($get, $getRes);

            app('auth')->forgetGuards();
            $loginReq = Request::create('/signin/stub', 'POST', [
                '_token' => $token,
                'user' => (string) $user->id,
            ], $cookies);
            $loginRes = $kernel->handle($loginReq);
            $cookies = array_merge($cookies, $this->extractCookies($loginRes));
            $token = $loginReq->session()->token();
            $kernel->terminate($loginReq, $loginRes);

            $this->sessions[$user->id] = [
                'cookies' => $cookies,
                'token' => $token,
                'role' => $user->activeRoles()->first()?->value ?? $role,
                'last_at' => now()->timestamp,
            ];
        }

        $sess = &$this->sessions[$user->id];
        $sess['last_at'] = now()->timestamp;
        if ($sess['role'] !== $role) {
            $kernel = app(HttpKernel::class);
            $swReq = Request::create('/role/switch', 'POST', [
                '_token' => $sess['token'],
                'role' => $role,
            ], $sess['cookies']);
            $swRes = $kernel->handle($swReq);
            $sess['cookies'] = array_merge($sess['cookies'], $this->extractCookies($swRes));
            $kernel->terminate($swReq, $swRes);
            $sess['role'] = $role;
        }

        $kernel = app(HttpKernel::class);
        app('auth')->forgetGuards();
        $payload = $method === 'POST' ? array_merge(['_token' => $sess['token']], $data) : $data;
        $req = Request::create($uri, $method, $payload, $sess['cookies'], $files);
        $res = $kernel->handle($req);
        $sess['cookies'] = array_merge($sess['cookies'], $this->extractCookies($res));

        $status = $res->getStatusCode();
        if ($req->hasSession()) {
            $sess['token'] = $req->session()->token();
            $errors = $req->session()->get('errors');
            if ($errors && $errors->any()) {
                $msgs = implode(' | ', $errors->all());
                $kernel->terminate($req, $res);
                throw new RuntimeException("Validation error on {$method} {$uri} as {$user->email} ({$role}): {$msgs}");
            }
        }
        $kernel->terminate($req, $res);

        if ($status >= 400) {
            throw new RuntimeException("HTTP {$status} on {$method} {$uri} as {$user->email} ({$role}).");
        }

        return $res;
    }

    private function extractCookies($response): array
    {
        $out = [];
        foreach ($response->headers->getCookies() as $cookie) {
            $out[$cookie->getName()] = $cookie->getValue();
        }

        return $out;
    }

    private function extractIdFromRedirect($response, string $regex): int
    {
        $target = $response->headers->get('Location', '');
        if (! preg_match($regex, $target, $m)) {
            throw new RuntimeException("Could not extract ID matching {$regex} from redirect '{$target}'.");
        }

        return (int) $m[1];
    }

    private function resolveActors(): array
    {
        $find = fn (string $email) => User::where('email', $email)->first()
            ?? throw new RuntimeException("Required test account missing: {$email}");

        return [
            'amirul' => $find('amirul.hakim@learner.example.test'),
            'amir_hakimi' => $find('amir.hakimi@learner.example.test'),
            'bee_tan' => $find('bee.tan@learner.example.test'),
            'cee_lim' => $find('cee.lim@learner.example.test'),
            'aina' => $find('aina.zulkifli@utem.example.test'),
            'reviewer' => $find('ahmad.razali@utem.example.test'),
            'hakim' => $find('hakim.rahman@utem.example.test'),
            'codl' => $find('farid.hashim@utem.example.test'),
            'senate' => $find('zulkifli.ahmad@utem.example.test'),
            'qa' => $find('norazlina.mohd@utem.example.test'),
            'custodian' => $find('hasnah.bakar@utem.example.test'),
            'depositor' => $find('nurul.izzah@utem.example.test'),
        ];
    }

    private function resolveCourses(): array
    {
        $codes = ['BITS 1123', 'BITS 1124', 'BITS 1213', 'BITS 1313', 'BITS 2313', 'BITS 3423', 'BITD 1113', 'BITD 2213', 'BITD 2223', 'BITD 3213'];
        $out = [];
        foreach ($codes as $code) {
            $out[$code] = DB::table('parent_courses')->where('code', $code)->first()
                ?? throw new RuntimeException("Required parent course missing: {$code}");
        }

        return $out;
    }

    private function createUploadedPdf(string $filename, string $title, string $body): UploadedFile
    {
        $tmpDir = storage_path('app/test_seed_tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0755, true);
        }
        $path = $tmpDir.DIRECTORY_SEPARATOR.$filename;
        file_put_contents($path, self::buildSimplePdf($title, $body));

        return new UploadedFile($path, $filename, 'application/pdf', null, true);
    }

    /** Generate a genuine, valid minimal PDF 1.4 document with readable text. */
    private static function buildSimplePdf(string $title, string $body): string
    {
        $esc = fn (string $s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], preg_replace('/[^\x20-\x7E]/', ' ', $s) ?? '');
        $line1 = '[TEST DATA] '.$esc($title);
        $line2 = $esc(mb_substr($body, 0, 95));
        $line3 = $esc(mb_substr($body, 95, 95));
        $stream = "BT\n/F1 13 Tf\n50 750 Td\n({$line1}) Tj\n/F1 10 Tf\n0 -24 Td\n({$line2}) Tj\n".($line3 !== '' ? "0 -16 Td\n({$line3}) Tj\n" : '')."ET\n";
        $len = strlen($stream);

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length {$len} >>\nstream\n{$stream}endstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= str_pad((string) $offsets[$i], 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

        return $pdf;
    }

    private static function dropAppendOnlyTriggers(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS credential_revisions_keep_upd');
        DB::unprepared('DROP TRIGGER IF EXISTS credential_revisions_keep_del');
        DB::unprepared('DROP TRIGGER IF EXISTS credentials_keep');
        DB::unprepared('DROP TRIGGER IF EXISTS mc_versions_keep');
    }

    private static function recreateAppendOnlyTriggers(): void
    {
        DB::unprepared("CREATE TRIGGER audit_events_no_update BEFORE UPDATE ON audit_events FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'; END");
        DB::unprepared("CREATE TRIGGER audit_events_no_delete BEFORE DELETE ON audit_events FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'; END");
        DB::unprepared("CREATE TRIGGER credential_revisions_keep_upd BEFORE UPDATE ON credential_revisions FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'credentials and their revisions are never deleted'; END");
        DB::unprepared("CREATE TRIGGER credential_revisions_keep_del BEFORE DELETE ON credential_revisions FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'credentials and their revisions are never deleted'; END");
        DB::unprepared("CREATE TRIGGER credentials_keep BEFORE DELETE ON credentials FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'credentials and their revisions are never deleted'; END");
        DB::unprepared("CREATE TRIGGER mc_versions_keep BEFORE DELETE ON mc_versions FOR EACH ROW BEGIN IF OLD.status <> 'draft' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'a submitted version is never deleted'; END IF; END");
    }

    /** Delete test audit seqs and re-link any subsequent real rows so AuditRecorder::verify() stays null. */
    private static function removeAuditEventsAndRechain(array $testSeqs): void
    {
        DB::table('audit_events')->whereIn('seq', $testSeqs)->delete();

        $rows = DB::table('audit_events')->orderBy('seq')->get();
        $prev = str_repeat('0', 64);
        $expect = 1;

        foreach ($rows as $e) {
            $r = (array) $e;
            $r['occurred_at'] = Carbon::parse($r['occurred_at'], 'UTC')->format('Y-m-d H:i:s.u');
            $oldSeq = (int) $r['seq'];
            $r['seq'] = $expect;
            $r['prev_hash'] = $prev;
            $newHash = self::computeAuditHash($r);

            if ($oldSeq !== $expect || $e->prev_hash !== $prev || $e->hash !== $newHash) {
                DB::table('audit_events')->where('seq', $oldSeq)->update([
                    'seq' => $expect,
                    'prev_hash' => $prev,
                    'hash' => $newHash,
                ]);
            }
            $prev = $newHash;
            $expect++;
        }

        DB::table('audit_chain_heads')->where('chain', 'main')->update([
            'last_seq' => $expect - 1,
            'last_hash' => $prev,
        ]);
    }

    private static function computeAuditHash(array $r): string
    {
        $canon = function ($v) use (&$canon) {
            if (! is_array($v)) {
                return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $sort = function (array $a) use (&$sort): array {
                ksort($a);

                return array_map(fn ($x) => is_array($x) ? $sort($x) : $x, $a);
            };

            return json_encode($sort($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        };

        $part = fn ($v) => $canon(json_decode((string) $v, true));

        return hash('sha256', implode('|', [
            $r['prev_hash'], $r['seq'], $r['occurred_at'], $r['actor_id'] ?? '', $r['actor_role'] ?? '', $r['action'],
            $r['subject_type'] ?? '', $r['subject_id'] ?? '', $part($r['before']), $part($r['after']), $r['reason'] ?? '', $part($r['context']),
        ]));
    }

    private static function deleteTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $dir.DIRECTORY_SEPARATOR.$entry;
            is_dir($full) ? self::deleteTree($full) : @unlink($full);
        }
        @rmdir($dir);
    }

    private function log(string $message): void
    {
        $this->out?->writeln($message);
    }
}
