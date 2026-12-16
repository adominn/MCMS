<?php

declare(strict_types=1);

namespace App\Modules\Enrolment;

use App\Modules\Achievement\Completion;
use App\Modules\Curriculum\SltCalculator;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for a learner's Micro-Credential hub (/my-learning).
 * Resolves unified lifecycle statuses, deposit states, KPI totals, and 7-tab detail payloads.
 */
final class LearnerMcHubService
{
    public const STATUS_LABELS = [
        'payment_pending' => 'Payment pending',
        'enrolled' => 'Enrolled',
        'in_progress' => 'In progress',
        'awaiting_marks' => 'Awaiting marks',
        'results_received' => 'Results received',
        'completed' => 'Completed',
        'credential_issued' => 'Credential & MMS issued',
        'credit_earned' => 'Credit earned (Consent pending)',
        'deposit_submitted' => 'Deposit submitted',
        'deposited' => 'Deposited in ABC',
        'withdrawn' => 'Withdrawn / Cancelled',
    ];

    public const DEPOSIT_LABELS = [
        'credit_earned' => 'Credit earned',
        'consent_pending' => 'Consent pending',
        'deposit_submitted' => 'Deposit submitted',
        'deposited' => 'Deposited',
        'non_credit' => 'Non-credit',
    ];

    /**
     * Load all enrolments for a learner (including withdrawn/cancelled by default)
     * with unified lifecycle status, deposit state, SLT/credit, and action metadata.
     */
    public function listForUser(int $userId): array
    {
        $enrolments = DB::table('enrolments as e')
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->join('mc_versions as v', 'v.id', '=', 'e.mc_version_id')
            ->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')
            ->leftJoin('users as lu', 'lu.id', '=', 'm.owner_id')
            ->where('e.user_id', $userId)
            ->orderByDesc('e.id')
            ->get([
                'e.id', 'e.reference', 'e.status as enrolment_status', 'e.fee_amount',
                'e.created_at as registered_at', 'e.progress_percent', 'e.modules_completed',
                'o.id as offering_id', 'o.cohort_name', 'o.start_date', 'o.end_date', 'o.delivery_mode',
                'v.id as mc_version_id', 'v.name_en', 'v.name_ms', 'v.planned_slt', 'v.proposed_credit',
                'v.is_practical_exempt', 'v.badge_image_path',
                'm.id as mc_id', 'm.code as mc_code', 'm.category',
                'lu.name as lecturer_name',
            ]);

        $eids = $enrolments->pluck('id')->all();
        $vids = $enrolments->pluck('mc_version_id')->unique()->all();

        $sltByVersion = $vids ? DB::table('mc_modules')
            ->whereIn('mc_version_id', $vids)
            ->select('mc_version_id', DB::raw('SUM(slt_hours) as slt'))
            ->groupBy('mc_version_id')
            ->pluck('slt', 'mc_version_id') : collect();

        $achievements = $eids ? DB::table('achievement_records')->whereIn('enrolment_id', $eids)->get()->keyBy('enrolment_id') : collect();
        $credentials = $eids ? DB::table('credentials')->whereIn('enrolment_id', $eids)->orderByDesc('id')->get()->groupBy('enrolment_id')->map->first() : collect();
        $acrs = $eids ? DB::table('acrs as a')
            ->join('achievement_records as ar', 'ar.id', '=', 'a.achievement_record_id')
            ->whereIn('ar.enrolment_id', $eids)
            ->select('a.*', 'ar.enrolment_id')
            ->get()->keyBy('enrolment_id') : collect();

        $resultCounts = $eids ? DB::table('assessment_results')
            ->whereIn('enrolment_id', $eids)
            ->select('enrolment_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('enrolment_id')
            ->pluck('cnt', 'enrolment_id') : collect();

        $openCases = $eids ? DB::table('integrity_cases')
            ->whereIn('enrolment_id', $eids)
            ->where('status', 'open')
            ->pluck('enrolment_id')->flip() : collect();

        $feedbackSubmitted = $eids ? DB::table('feedback_responses')
            ->whereIn('enrolment_id', $eids)
            ->pluck('enrolment_id')->flip() : collect();

        $today = today();

        $rows = $enrolments->map(function ($row) use ($sltByVersion, $achievements, $credentials, $acrs, $resultCounts, $openCases, $feedbackSubmitted, $today) {
            $slt = (int) ($sltByVersion[$row->mc_version_id] ?? $row->planned_slt ?? 0);
            $isCreditable = $row->category !== 'mce' && $slt >= 40;
            $credits = $isCreditable
                ? SltCalculator::computeCredit($slt, (bool) ($row->is_practical_exempt ?? false))
                : 0;

            $ar = $achievements[$row->id] ?? null;
            $cred = $credentials[$row->id] ?? null;
            $acr = $acrs[$row->id] ?? null;
            $hasMarks = ((int) ($resultCounts[$row->id] ?? 0)) > 0;
            $hasOpenCase = $openCases->has($row->id);
            $hasFeedback = $feedbackSubmitted->has($row->id);

            $startDate = $row->start_date ? Carbon::parse($row->start_date) : null;
            $endDate = $row->end_date ? Carbon::parse($row->end_date) : null;

            // Single unified lifecycle status (fixes vanishing ended cohorts & 19 vs 18 mismatch)
            $lifecycle = $this->resolveLifecycle(
                (string) $row->enrolment_status,
                $startDate,
                $endDate,
                $today,
                $hasMarks,
                $hasOpenCase,
                $ar,
                $cred,
                $acr
            );

            // Unified deposit state for shared toolbar filter (D-83)
            $depositState = $this->resolveDepositState($isCreditable, $acr);

            // Contextual primary action for learner
            $actionLabel = null;
            $actionUrl = route('my-learning.show', $row->id);
            if ($lifecycle === 'payment_pending') {
                $actionLabel = __('Pay fee');
                $actionUrl = route('register', $row->offering_id);
            } elseif ($lifecycle === 'credit_earned' && $acr) {
                $actionLabel = __('Give consent');
                $actionUrl = route('my-learning.show', ['enrolment' => $row->id, 'tab' => 'credit']);
            } elseif ($cred && in_array($lifecycle, ['credential_issued', 'deposit_submitted', 'deposited'], true) && ! $hasFeedback) {
                $actionLabel = __('Give feedback');
                $actionUrl = route('my-learning.show', ['enrolment' => $row->id, 'tab' => 'feedback']);
            }

            return (object) [
                'id' => (int) $row->id,
                'reference' => $row->reference,
                'offering_id' => (int) $row->offering_id,
                'mc_version_id' => (int) $row->mc_version_id,
                'mc_code' => $row->mc_code,
                'name_en' => $row->name_en,
                'name_ms' => $row->name_ms,
                'cohort_name' => $row->cohort_name,
                'category' => $row->category,
                'lecturer_name' => $row->lecturer_name,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'slt' => $slt,
                'credits' => $acr ? (float) $acr->credits : (float) $credits,
                'is_creditable' => $isCreditable,
                'enrolment_status' => $row->enrolment_status,
                'lifecycle' => $lifecycle,
                'lifecycle_label' => self::STATUS_LABELS[$lifecycle] ?? ucfirst($lifecycle),
                'deposit_state' => $depositState,
                'deposit_label' => self::DEPOSIT_LABELS[$depositState] ?? ucfirst($depositState),
                'is_undeposited_credit' => $acr !== null && $acr->status !== 'deposited' && (float) $acr->credits > 0,
                'credential_id' => $cred?->id,
                'credential_number' => $cred?->number,
                'acr_id' => $acr?->id,
                'acr_reference' => $acr?->reference,
                'has_feedback' => $hasFeedback,
                'fee_amount' => (float) ($row->fee_amount ?? 0),
                'action_label' => $actionLabel,
                'action_url' => $actionUrl,
            ];
        });

        // Single-source KPI totals computed directly from $rows
        $kpis = [
            'total' => $rows->count(),
            'active' => $rows->whereIn('lifecycle', ['payment_pending', 'enrolled', 'in_progress', 'awaiting_marks', 'results_received'])->count(),
            'completed' => $rows->whereIn('lifecycle', ['completed', 'credential_issued', 'credit_earned', 'deposit_submitted', 'deposited'])->count(),
            'credits_earned' => (float) $rows->filter(fn ($r) => $r->acr_id !== null)->sum('credits'),
            'undeposited_credits' => (float) $rows->where('is_undeposited_credit', true)->sum('credits'),
            'deposited_credits' => (float) $rows->where('deposit_state', 'deposited')->sum('credits'),
        ];

        $actionsNeeded = $rows->filter(fn ($r) => in_array($r->lifecycle, ['payment_pending', 'credit_earned'], true))->take(4)->values();

        return [
            'rows' => $rows,
            'kpis' => $kpis,
            'actionsNeeded' => $actionsNeeded,
        ];
    }

    /** Load full 7-tab detail payload for one learner enrolment. */
    public function detailForUser(int $userId, int $enrolmentId): array
    {
        $summary = $this->listForUser($userId);
        $item = $summary['rows']->firstWhere('id', $enrolmentId) ?? abort(404);

        $enrolment = DB::table('enrolments as e')
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->join('mc_versions as v', 'v.id', '=', 'e.mc_version_id')
            ->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')
            ->leftJoin('users as lu', 'lu.id', '=', 'm.owner_id')
            ->where('e.id', $enrolmentId)
            ->where('e.user_id', $userId)
            ->first([
                'e.*', 'o.cohort_name', 'o.start_date', 'o.end_date', 'o.delivery_mode',
                'v.name_en', 'v.name_ms', 'v.planned_slt', 'v.proposed_mqf_level', 'v.badge_image_path',
                'm.code as mc_code', 'm.category', 'lu.name as lecturer_name',
            ]) ?? abort(404);

        $payments = DB::table('payments')->where('enrolment_id', $enrolmentId)->orderByDesc('id')->get();

        $components = DB::table('assessment_components as c')
            ->leftJoin('assessment_results as r', fn ($j) => $j->on('r.assessment_component_id', '=', 'c.id')->where('r.enrolment_id', '=', $enrolmentId)->where('r.status', '=', 'verified'))
            ->where('c.mc_version_id', $enrolment->mc_version_id)
            ->orderBy('c.id')
            ->get(['c.id', 'c.name_en', 'c.weight_percent', 'c.max_mark', 'c.pass_mark', 'r.score', 'r.status as result_status', 'r.source', 'r.verified_at']);

        $achievement = DB::table('achievement_records')->where('enrolment_id', $enrolmentId)->first();
        $completionCheck = Completion::check($enrolmentId);
        $openCases = DB::table('integrity_cases')->where('enrolment_id', $enrolmentId)->where('status', 'open')->get();

        $credential = DB::table('credentials')->where('enrolment_id', $enrolmentId)->orderByDesc('id')->first();
        $acr = $achievement ? DB::table('acrs')->where('achievement_record_id', $achievement->id)->first() : null;

        $transfers = $acr ? DB::table('transfer_lines as tl')
            ->join('transfer_applications as ta', 'ta.id', '=', 'tl.transfer_application_id')
            ->leftJoin('programmes as p', 'p.id', '=', 'ta.programme_id')
            ->where('tl.acr_id', $acr->id)
            ->orderByDesc('ta.id')
            ->get(['ta.id', 'ta.reference', 'ta.status', 'ta.created_at', 'p.name as programme_name', 'tl.credits_requested as credits']) : collect();

        $feedback = DB::table('feedback_responses')
            ->where('enrolment_id', $enrolmentId)
            ->first();

        $modules = DB::table('mc_modules as mm')
            ->leftJoin('module_achievements as ma', fn ($j) => $j->on('ma.mc_module_id', '=', 'mm.id')->where('ma.enrolment_id', '=', $enrolmentId))
            ->leftJoin('digital_badges as db', 'db.module_achievement_id', '=', 'ma.id')
            ->where('mm.mc_version_id', $enrolment->mc_version_id)
            ->orderBy('mm.seq')
            ->get([
                'mm.id', 'mm.seq', 'mm.name_en', 'mm.name_ms', 'mm.slt_hours',
                'ma.id as achieved_id', 'db.id as badge_id', 'db.external_id as badge_external_id',
                'db.external_url as badge_external_url', 'db.issued_at as badge_issued_at',
            ]);

        $outcomes = DB::table('learning_outcomes')
            ->where('mc_version_id', $enrolment->mc_version_id)
            ->orderBy('sort_order')
            ->get(['code', 'text_en', 'text_ms', 'plo_code', 'mqf_cluster']);

        $finalResult = $achievement ? (json_decode((string) ($achievement->final_result ?? '{}'), true) ?: []) : [];
        $acrChecks = $acr ? DB::table('acr_checks')->where('acr_id', $acr->id)->orderBy('id')->get() : collect();
        $abcDeposit = $acr ? DB::table('abc_deposits')->where('acr_id', $acr->id)->orderByDesc('id')->first() : null;

        $offeringObj = DB::table('offerings')->find($enrolment->offering_id);
        $withdrawalDeadline = $offeringObj ? app(Enrolments::class)->withdrawalDeadline($offeringObj) : null;
        $canWithdraw = $enrolment->status === 'enrolled' && $withdrawalDeadline && today()->lte($withdrawalDeadline);

        $verifyUrl = $credential ? \App\Modules\Credentials\CredentialUrl::publicVerifyUrl($credential->public_code) : null;
        $qrSvg = $verifyUrl ? \App\Modules\Credentials\Qr::svg($verifyUrl, 104) : null;

        return [
            'item' => $item,
            'enrolment' => $enrolment,
            'payments' => $payments,
            'components' => $components,
            'achievement' => $achievement,
            'finalResult' => $finalResult,
            'completionCheck' => $completionCheck,
            'openCases' => $openCases,
            'credential' => $credential,
            'verifyUrl' => $verifyUrl,
            'qrSvg' => $qrSvg,
            'acr' => $acr,
            'acrChecks' => $acrChecks,
            'abcDeposit' => $abcDeposit,
            'canWithdraw' => $canWithdraw,
            'withdrawalDeadline' => $withdrawalDeadline,
            'transfers' => $transfers,
            'feedback' => $feedback,
            'modules' => $modules,
            'outcomes' => $outcomes,
            'stepper' => $this->stepperFor($item->lifecycle, $item->is_creditable),
        ];
    }

    private function resolveLifecycle(
        string $enrolmentStatus,
        ?Carbon $startDate,
        ?Carbon $endDate,
        Carbon $today,
        bool $hasMarks,
        bool $hasOpenCase,
        ?object $ar,
        ?object $cred,
        ?object $acr
    ): string {
        if (in_array($enrolmentStatus, ['withdrawn', 'cancelled'], true)) {
            return 'withdrawn';
        }
        if ($enrolmentStatus === 'pending_payment') {
            return 'payment_pending';
        }
        if ($acr) {
            if ($acr->status === 'deposited') {
                return 'deposited';
            }
            if ($acr->status === 'consent_given') {
                return 'deposit_submitted';
            }

            return 'credit_earned';
        }
        if ($cred) {
            return 'credential_issued';
        }
        if (($ar && $ar->completion_status === 'complete') || $enrolmentStatus === 'completed') {
            return 'completed';
        }
        if ($hasMarks || $hasOpenCase || $enrolmentStatus === 'not_completed') {
            return 'results_received';
        }
        if ($endDate && $endDate->lt($today)) {
            return 'awaiting_marks';
        }
        if ($startDate && $startDate->lte($today)) {
            return 'in_progress';
        }

        return 'enrolled';
    }

    private function resolveDepositState(bool $isCreditable, ?object $acr): string
    {
        if (! $isCreditable) {
            return 'non_credit';
        }
        if (! $acr) {
            return 'credit_earned';
        }

        return match ($acr->status) {
            'deposited' => 'deposited',
            'consent_given' => 'deposit_submitted',
            'verified', 'consent_postponed', 'consent_declined', 'prepared' => 'consent_pending',
            default => 'credit_earned',
        };
    }

    private function stepperFor(string $lifecycle, bool $isCreditable): array
    {
        $stages = [
            ['key' => 'enrolled', 'label' => __('Enrolled')],
            ['key' => 'in_progress', 'label' => __('In Progress')],
            ['key' => 'results', 'label' => __('Marks Imported')],
            ['key' => 'mms', 'label' => __('Credential & MMS')],
        ];
        if ($isCreditable) {
            $stages[] = ['key' => 'acr', 'label' => __('ACR & Consent')];
            $stages[] = ['key' => 'abc', 'label' => __('External ABC')];
        }

        $rank = match ($lifecycle) {
            'payment_pending', 'withdrawn' => 0,
            'enrolled' => 1,
            'in_progress', 'awaiting_marks' => 2,
            'results_received', 'completed' => 3,
            'credential_issued' => 4,
            'credit_earned', 'deposit_submitted' => 5,
            'deposited' => 6,
            default => 1,
        };

        return collect($stages)->values()->map(function ($s, $idx) use ($rank) {
            $stepNo = $idx + 1;

            return $s + [
                'state' => $stepNo < $rank ? 'done' : ($stepNo === $rank ? 'current' : 'todo'),
            ];
        })->all();
    }
}
