<?php

declare(strict_types=1);

namespace App\Modules\Curriculum;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for a Lecturer's Micro-Credential Hub (/micro-credentials & /micro-credentials/{mc}).
 */
final class LecturerMcHubService
{
    public const OPEN_VERSION_STATUSES = ['draft', 'submitted', 'in_review', 'returned', 'endorsed', 'codl_verified'];

    public const LIFECYCLE_LABELS = [
        'draft' => 'Draft',
        'returned' => 'Returned for amendment',
        'submitted' => 'Submitted',
        'in_review' => 'In academic review',
        'endorsed' => 'Endorsed by PTj',
        'codl_verified' => 'Verified by CODL',
        'approved' => 'Approved (No cohort yet)',
        'offering_active' => 'Active offering',
        'awaiting_import' => 'Awaiting UCred marks import',
        'not_approved' => 'Not approved',
    ];

    public function __construct(private ProposalChecker $checker) {}

    public function listForLecturer(int $userId): array
    {
        $mcs = DB::table('micro_credentials as m')
            ->join('mc_versions as v', function ($j) {
                $j->on('v.micro_credential_id', '=', 'm.id')
                    ->whereRaw('v.version_no = (select max(version_no) from mc_versions where micro_credential_id = m.id)');
            })
            ->leftJoin('ptjs as p', 'p.id', '=', 'm.ptj_id')
            ->where('m.owner_id', $userId)
            ->orderByDesc('v.updated_at')
            ->get([
                'm.id', 'm.code as mc_code', 'm.category', 'm.qv_planned',
                'p.code as ptj_code',
                'v.id as latest_version_id', 'v.version_no', 'v.name_en', 'v.name_ms',
                'v.status as version_status', 'v.planned_slt', 'v.proposed_credit',
                'v.is_practical_exempt', 'v.badge_image_path', 'v.updated_at',
            ]);

        $mcIds = $mcs->pluck('id')->all();
        $vIds = $mcs->pluck('latest_version_id')->all();

        $sltByVersion = $vIds ? DB::table('mc_modules')
            ->whereIn('mc_version_id', $vIds)
            ->select('mc_version_id', DB::raw('SUM(slt_hours) as slt'))
            ->groupBy('mc_version_id')
            ->pluck('slt', 'mc_version_id') : collect();

        $allVersions = $mcIds ? DB::table('mc_versions')
            ->whereIn('micro_credential_id', $mcIds)
            ->get(['id', 'micro_credential_id', 'status']) : collect();
        $versionToMc = $allVersions->pluck('micro_credential_id', 'id');

        $offerings = $allVersions->isNotEmpty() ? DB::table('offerings')
            ->whereIn('mc_version_id', $allVersions->pluck('id'))
            ->get(['id', 'mc_version_id', 'cohort_name', 'status', 'start_date', 'end_date']) : collect();

        $offeringIds = $offerings->pluck('id')->all();
        $enrolledCounts = $offeringIds ? DB::table('enrolments')
            ->whereIn('offering_id', $offeringIds)
            ->where('status', 'enrolled')
            ->select('offering_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('offering_id')
            ->pluck('cnt', 'offering_id') : collect();

        $latestQv = $mcIds ? DB::table('qv_records')
            ->whereIn('micro_credential_id', $mcIds)
            ->orderByDesc('cycle_no')
            ->get(['micro_credential_id', 'status'])
            ->groupBy('micro_credential_id')
            ->map->first() : collect();

        $today = today();

        $rows = $mcs->map(function ($m) use ($sltByVersion, $allVersions, $offerings, $versionToMc, $enrolledCounts, $latestQv, $today) {
            $slt = (int) ($sltByVersion[$m->latest_version_id] ?? $m->planned_slt ?? 0);
            $isCreditable = $m->category !== 'mce' && $slt >= 40;
            $credits = $isCreditable ? SltCalculator::computeCredit($slt, (bool) ($m->is_practical_exempt ?? false)) : 0;

            $mcOfferings = $offerings->filter(fn ($o) => (int) ($versionToMc[$o->mc_version_id] ?? 0) === (int) $m->id);
            $activeOfferings = $mcOfferings->whereIn('status', ['open', 'ready', 'running', 'ended']);
            $awaitingImportOfferings = $mcOfferings->filter(function ($o) use ($enrolledCounts, $today) {
                $stillEnrolled = (int) ($enrolledCounts[$o->id] ?? 0) > 0;
                $endedOrRunning = in_array($o->status, ['running', 'ended'], true);
                $pastEnd = $o->end_date && Carbon::parse($o->end_date)->lt($today);

                return $stillEnrolled && $endedOrRunning && ($o->status === 'ended' || $pastEnd);
            });

            $hasApproved = $allVersions->where('micro_credential_id', $m->id)->contains('status', 'approved');
            $lifecycle = match (true) {
                in_array($m->version_status, ['draft', 'returned', 'submitted', 'in_review', 'endorsed', 'codl_verified', 'not_approved'], true) => $m->version_status,
                $awaitingImportOfferings->isNotEmpty() => 'awaiting_import',
                $activeOfferings->isNotEmpty() => 'offering_active',
                $hasApproved => 'approved',
                default => (string) $m->version_status,
            };

            $actionLabel = null;
            $actionUrl = route('mcs.show', $m->id);
            if (in_array($m->version_status, ['draft', 'returned'], true)) {
                $actionLabel = $m->version_status === 'returned' ? __('Amend draft') : __('Edit draft');
                $actionUrl = route('proposals.show', $m->latest_version_id);
            } elseif ($awaitingImportOfferings->isNotEmpty()) {
                $actionLabel = __('Import UCred marks');
                $actionUrl = route('mcs.show', ['mc' => $m->id, 'tab' => 'ucreds']);
            } elseif ($hasApproved && $mcOfferings->isEmpty()) {
                $actionLabel = __('Create cohort');
                $actionUrl = route('offerings.new', ['version' => $m->latest_version_id]);
            }

            $qv = $latestQv[$m->id] ?? null;

            return (object) [
                'id' => (int) $m->id,
                'mc_code' => $m->mc_code,
                'category' => $m->category,
                'ptj_code' => $m->ptj_code,
                'latest_version_id' => (int) $m->latest_version_id,
                'version_no' => (int) $m->version_no,
                'name_en' => $m->name_en,
                'name_ms' => $m->name_ms,
                'version_status' => $m->version_status,
                'badge_image_path' => $m->badge_image_path,
                'slt' => $slt,
                'credits' => $credits,
                'is_creditable' => $isCreditable,
                'cohort_count' => $mcOfferings->count(),
                'awaiting_import_count' => $awaitingImportOfferings->count(),
                'needs_ucred_import' => $awaitingImportOfferings->isNotEmpty(),
                'qv_status' => $qv?->status,
                'lifecycle' => $lifecycle,
                'lifecycle_label' => self::LIFECYCLE_LABELS[$lifecycle] ?? ucfirst($lifecycle),
                'updated_at' => $m->updated_at ? Carbon::parse($m->updated_at) : null,
                'action_label' => $actionLabel,
                'action_url' => $actionUrl,
            ];
        });

        $kpis = [
            'total' => $rows->count(),
            'drafts' => $rows->whereIn('lifecycle', ['draft', 'returned'])->count(),
            'in_approval' => $rows->whereIn('lifecycle', ['submitted', 'in_review', 'endorsed', 'codl_verified'])->count(),
            'approved_running' => $rows->whereIn('lifecycle', ['approved', 'offering_active', 'awaiting_import'])->count(),
            'awaiting_import' => $rows->where('needs_ucred_import', true)->count(),
        ];

        $actionsNeeded = $rows->filter(fn ($r) => in_array($r->lifecycle, ['returned', 'awaiting_import'], true))->take(4)->values();

        return [
            'rows' => $rows,
            'kpis' => $kpis,
            'actionsNeeded' => $actionsNeeded,
        ];
    }

    public function detailForLecturer(int $userId, int $mcId): array
    {
        $m = DB::table('micro_credentials as m')
            ->leftJoin('ptjs as p', 'p.id', '=', 'm.ptj_id')
            ->where('m.id', $mcId)
            ->where('m.owner_id', $userId)
            ->first(['m.*', 'p.code as ptj_code', 'p.name as ptj_name']) ?? abort(404);

        $versions = DB::table('mc_versions')->where('micro_credential_id', $mcId)->orderByDesc('version_no')->get();
        $vIds = $versions->pluck('id')->all();
        $latest = $versions->first();
        $current = $versions->firstWhere('status', 'approved');
        $open = $versions->first(fn ($v) => in_array($v->status, self::OPEN_VERSION_STATUSES, true));
        $focusVersion = $current ?? $latest;

        $decisions = $vIds ? DB::table('approval_decisions as d')
            ->leftJoin('users as u', 'u.id', '=', 'd.decided_by')
            ->whereIn('d.mc_version_id', $vIds)
            ->orderBy('d.id')
            ->get(['d.*', 'u.name as decided_by_name'])
            ->groupBy('mc_version_id') : collect();

        $rules = $vIds ? DB::table('version_transition_rules')->whereIn('mc_version_id', $vIds)->get()->keyBy('mc_version_id') : collect();
        $changes = DB::table('change_requests')->where('micro_credential_id', $mcId)->orderByDesc('id')->get();

        $parentCourse = ($focusVersion && ! empty($focusVersion->parent_course_id))
            ? DB::table('parent_courses as c')
                ->leftJoin('programmes as p', 'p.id', '=', 'c.programme_id')
                ->where('c.id', $focusVersion->parent_course_id)
                ->first(['c.*', 'p.name as programme_name', 'p.accreditation_status'])
            : null;

        $reviewComments = $focusVersion ? DB::table('review_comments as rc')
            ->leftJoin('users as u', 'u.id', '=', 'rc.author_id')
            ->where('rc.mc_version_id', $focusVersion->id)
            ->orderByDesc('rc.id')
            ->get(['rc.*', 'u.name as author_name']) : collect();

        $modules = $focusVersion ? DB::table('mc_modules')->where('mc_version_id', $focusVersion->id)->orderBy('seq')->get() : collect();
        $outcomes = $focusVersion ? DB::table('learning_outcomes')->where('mc_version_id', $focusVersion->id)->orderBy('sort_order')->get() : collect();
        $components = $focusVersion ? DB::table('assessment_components')->where('mc_version_id', $focusVersion->id)->orderBy('id')->get() : collect();
        $checks = $focusVersion ? $this->checker->check((int) $focusVersion->id) : ['blocking' => [], 'warnings' => [], 'slt' => 0];

        $slt = (int) ($modules->sum('slt_hours') ?: ($focusVersion->planned_slt ?? 0));
        $isCreditable = $m->category !== 'mce' && $slt >= 40;
        $credits = $isCreditable ? SltCalculator::computeCredit($slt, (bool) ($focusVersion->is_practical_exempt ?? false)) : 0;

        $industryDocs = IndustryEvidenceDocument::where('micro_credential_id', $mcId)->orderByDesc('evidence_date')->get();

        // Also surface legacy proposal evidence_files attachments across versions so previously uploaded files appear here too
        $legacyEvidenceDocs = collect();
        foreach ($versions as $ver) {
            $evData = ProposalChecker::parseEvidenceFiles($ver->evidence_files ?? null);
            foreach ($evData['by_type'] as $evType => $files) {
                foreach ($files as $fname) {
                    $legacyEvidenceDocs->push((object) [
                        'mc_version_id' => $ver->id,
                        'version_no' => $ver->version_no,
                        'evidence_type' => $evType,
                        'title' => $fname,
                        'filename' => $fname,
                    ]);
                }
            }
            foreach ($evData['legacy'] as $fname) {
                $legacyEvidenceDocs->push((object) [
                    'mc_version_id' => $ver->id,
                    'version_no' => $ver->version_no,
                    'evidence_type' => 'other',
                    'title' => $fname,
                    'filename' => $fname,
                ]);
            }
        }

        $cohorts = $vIds ? DB::table('offerings as o')
            ->whereIn('o.mc_version_id', $vIds)
            ->orderByDesc('o.start_date')
            ->get() : collect();
        $cohortIds = $cohorts->pluck('id')->all();

        $enrolStats = $cohortIds ? DB::table('enrolments')
            ->whereIn('offering_id', $cohortIds)
            ->select(
                'offering_id',
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status = 'enrolled' THEN 1 ELSE 0 END) as enrolled"),
                DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed"),
                DB::raw("SUM(CASE WHEN status IN ('enrolled', 'completed', 'not_completed') THEN 1 ELSE 0 END) as gradable")
            )
            ->groupBy('offering_id')
            ->get()->keyBy('offering_id') : collect();

        $markedByOffering = $cohortIds ? DB::table('assessment_results as r')
            ->join('enrolments as e', 'e.id', '=', 'r.enrolment_id')
            ->whereIn('e.offering_id', $cohortIds)
            ->where('r.status', 'verified')
            ->select('e.offering_id', DB::raw('COUNT(DISTINCT r.enrolment_id) as marked'))
            ->groupBy('e.offering_id')
            ->pluck('marked', 'offering_id') : collect();

        $imports = $cohortIds ? DB::table('import_files as f')
            ->join('offerings as o', 'o.id', '=', 'f.offering_id')
            ->whereIn('f.offering_id', $cohortIds)
            ->orderByDesc('f.id')
            ->get(['f.*', 'o.cohort_name']) : collect();

        $latestImportByOffering = $imports->groupBy('offering_id')->map->first();

        $cqiByOffering = $cohortIds ? DB::table('cqi_records')
            ->whereIn('offering_id', $cohortIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('offering_id')
            ->map->first() : collect();

        $cohorts = $cohorts->map(function ($c) use ($enrolStats, $markedByOffering, $latestImportByOffering, $cqiByOffering) {
            $st = $enrolStats[$c->id] ?? null;
            $c->total_enrolments = (int) ($st->total ?? 0);
            $c->active_enrolments = (int) ($st->enrolled ?? 0);
            $c->completed_enrolments = (int) ($st->completed ?? 0);
            $c->gradable_enrolments = (int) ($st->gradable ?? 0);
            $c->marked_enrolments = (int) ($markedByOffering[$c->id] ?? 0);
            $c->pending_marks_count = max(0, $c->gradable_enrolments - $c->marked_enrolments);
            $c->latest_import = $latestImportByOffering[$c->id] ?? null;
            $c->cqi_record = $cqiByOffering[$c->id] ?? null;

            return $c;
        });

        $qvRecords = DB::table('qv_records')->where('micro_credential_id', $mcId)->orderByDesc('cycle_no')->get();

        $cqiRecords = $cohortIds ? DB::table('cqi_records as r')
            ->join('offerings as o', 'o.id', '=', 'r.offering_id')
            ->whereIn('r.offering_id', $cohortIds)
            ->orderByDesc('r.id')
            ->get(['r.*', 'o.cohort_name']) : collect();

        $cqiActions = $cqiRecords->isNotEmpty() ? DB::table('cqi_actions as a')
            ->join('cqi_records as r', 'r.id', '=', 'a.cqi_record_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.responsible_id')
            ->whereIn('a.cqi_record_id', $cqiRecords->pluck('id'))
            ->orderBy('a.due_on')
            ->get(['a.*', 'r.reference as cqi_reference', 'u.name as responsible_name']) : collect();

        $periodicReviews = DB::table('periodic_reviews')->where('micro_credential_id', $mcId)->orderBy('due_on')->get();
        $suspensions = DB::table('suspensions')->where('micro_credential_id', $mcId)->orderByDesc('id')->get();

        // Version diffs
        $diffs = [];
        foreach ($versions as $ver) {
            if ($ver->supersedes_id) {
                $old = $versions->firstWhere('id', $ver->supersedes_id) ?? DB::table('mc_versions')->find($ver->supersedes_id);
                if ($old) {
                    $d = [];
                    if ($ver->planned_slt != $old->planned_slt) {
                        $d[] = "SLT: {$old->planned_slt} → {$ver->planned_slt}";
                    }
                    if ($ver->proposed_credit != $old->proposed_credit) {
                        $d[] = 'Credit: '.($old->proposed_credit ?? 0).' → '.($ver->proposed_credit ?? 0);
                    }
                    if ($ver->proposed_mqf_level != $old->proposed_mqf_level) {
                        $d[] = 'MQF: Level '.($old->proposed_mqf_level ?? '-').' → Level '.($ver->proposed_mqf_level ?? '-');
                    }
                    $diffs[$ver->id] = $d;
                }
            }
        }

        $stepper = $this->stepperFor($latest?->status ?? 'draft', $current !== null, $cohorts->isNotEmpty(), $imports->where('status', 'accepted')->isNotEmpty() || $cohorts->sum('completed_enrolments') > 0, $cqiRecords->isNotEmpty() || $qvRecords->where('status', 'verified')->isNotEmpty());

        return [
            'm' => $m,
            'latest' => $latest,
            'current' => $current,
            'open' => $open,
            'focusVersion' => $focusVersion,
            'versions' => $versions,
            'decisions' => $decisions,
            'rules' => $rules,
            'rulesText' => config('proposals.transition_rules'),
            'changes' => $changes,
            'diffs' => $diffs,
            'parentCourse' => $parentCourse,
            'reviewComments' => $reviewComments,
            'modules' => $modules,
            'outcomes' => $outcomes,
            'components' => $components,
            'checks' => $checks,
            'slt' => $slt,
            'credits' => $credits,
            'isCreditable' => $isCreditable,
            'industryDocs' => $industryDocs,
            'legacyEvidenceDocs' => $legacyEvidenceDocs,
            'cohorts' => $cohorts,
            'imports' => $imports,
            'qvRecords' => $qvRecords,
            'cqiRecords' => $cqiRecords,
            'cqiActions' => $cqiActions,
            'periodicReviews' => $periodicReviews,
            'suspensions' => $suspensions,
            'stepper' => $stepper,
            'statusLabels' => \App\Modules\Approval\ApprovalController::STATUS + ['superseded' => 'Superseded'],
        ];
    }

    private function stepperFor(string $latestStatus, bool $hasApproved, bool $hasCohorts, bool $hasCompletedOrImported, bool $hasQuality): array
    {
        $stages = [
            ['key' => 'draft', 'label' => __('Draft & Design')],
            ['key' => 'review', 'label' => __('Academic Review')],
            ['key' => 'endorsed', 'label' => __('PTj Endorsed')],
            ['key' => 'approved', 'label' => __('Approved')],
            ['key' => 'offering', 'label' => __('Offering')],
            ['key' => 'ucreds', 'label' => __('UCred Marks')],
            ['key' => 'quality', 'label' => __('Quality & CQI')],
        ];

        $rank = match (true) {
            $hasQuality => 7,
            $hasCompletedOrImported => 6,
            $hasCohorts => 5,
            $hasApproved => 4,
            in_array($latestStatus, ['endorsed', 'codl_verified'], true) => 3,
            in_array($latestStatus, ['submitted', 'in_review'], true) => 2,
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
