<?php

declare(strict_types=1);

namespace App\Modules\Curriculum;

use App\Modules\Core\Settings;
use Illuminate\Support\Facades\DB;

// FR-48 and the category rules of SRS Section 4: blocking errors stop submission, warnings need a written response.
final class ProposalChecker
{
    public function __construct(private Settings $settings) {}

    /** Normalize mc_versions.evidence_files JSON (supports grouped by_type + legacy flat array). @return array{by_type: array<string, list<string>>, other_label: ?string, legacy: list<string>} */
    public static function parseEvidenceFiles(?string $raw): array
    {
        $decoded = json_decode((string) ($raw ?? ''), true);
        if (! is_array($decoded)) {
            return ['by_type' => [], 'other_label' => null, 'legacy' => []];
        }
        if (array_is_list($decoded)) {
            $files = array_values(array_filter(array_map('strval', $decoded)));

            return ['by_type' => [], 'other_label' => null, 'legacy' => $files];
        }

        $validKeys = array_keys(config('proposals.evidence_types', []));
        $byType = [];
        foreach ($validKeys as $k) {
            if (! empty($decoded[$k]) && is_array($decoded[$k])) {
                $byType[$k] = array_values(array_filter(array_map('strval', $decoded[$k])));
            }
        }
        $legacy = (! empty($decoded['legacy']) && is_array($decoded['legacy']))
            ? array_values(array_filter(array_map('strval', $decoded['legacy'])))
            : [];
        $otherLabel = isset($decoded['other_label']) && trim((string) $decoded['other_label']) !== ''
            ? trim((string) $decoded['other_label'])
            : null;

        return ['by_type' => $byType, 'other_label' => $otherLabel, 'legacy' => $legacy];
    }

    /** @return array{blocking: list<array{fr:string,tab:string,msg:string}>, warnings: list<array{fr:string,tab:string,msg:string}>, slt:int} */
    public function check(int $versionId): array
    {
        $v = DB::table('mc_versions as v')->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')->where('v.id', $versionId)->first(['v.*', 'm.category', 'm.qv_planned']);
        $modules = DB::table('mc_modules')->where('mc_version_id', $versionId)->orderBy('seq')->get();
        $los = DB::table('learning_outcomes')->where('mc_version_id', $versionId)->orderBy('sort_order')->get();
        $comps = DB::table('assessment_components')->where('mc_version_id', $versionId)->get();
        $links = DB::table('assessment_component_outcomes')->whereIn('assessment_component_id', $comps->pluck('id'))->get();
        $total = (int) $modules->sum('slt_hours');
        if ($v->category === 'mce' && $total === 0 && ! empty($v->planned_slt)) {
            $total = (int) $v->planned_slt;
        }
        $b = [];
        $w = [];
        $block = function (string $fr, string $tab, string $msg) use (&$b) { $b[] = compact('fr', 'tab', 'msg'); };
        $warn = function (string $fr, string $tab, string $msg) use (&$w) { $w[] = compact('fr', 'tab', 'msg'); };

        if (! $v->name_en || ! $v->name_ms) {
            $block('FR-35', 'basics', __('Enter the title in both English and Bahasa Melayu.'));
        }
        if (! $v->delivery_mode || ! $v->delivery_language) {
            $block('FR-35', 'basics', __('Choose the delivery mode and enter the delivery language.'));
        }
        if (! $v->need) {
            $block('FR-36', 'justification', __('Describe the need or problem this micro-credential addresses.'));
        }
        $evTypes = json_decode((string) ($v->evidence_types ?? '[]'), true) ?: [];
        if (! empty($evTypes)) {
            $evData = self::parseEvidenceFiles($v->evidence_files ?? null);
            $structuredTypes = DB::table('industry_evidence_documents')
                ->where('mc_version_id', $versionId)
                ->pluck('evidence_type')
                ->filter()
                ->unique()
                ->all();
            foreach ($evTypes as $evKey) {
                if ($evKey === 'other' && empty($evData['other_label']) && ! in_array('other', $structuredTypes, true)) {
                    $block('FR-36', 'justification', __('Specify the "Other" evidence of need.'));
                }
                if (empty($evData['by_type'][$evKey]) && ! in_array($evKey, $structuredTypes, true)) {
                    $label = __(config("proposals.evidence_types.$evKey", (string) $evKey));
                    $block('FR-36', 'justification', __('Upload at least one supporting document for ":type" under Evidence of need.', ['type' => $label]));
                }
            }
        }
        if ($los->isEmpty()) {
            $block('FR-37', 'outcomes', __('Add at least one learning outcome.'));
        }
        if ($v->category !== 'mce' && $modules->isEmpty()) {
            $block('FR-52', 'modules', __('Add at least one module.'));
        }
        foreach ($modules as $m) {
            $actSum = (int) DB::table('mc_module_activities')->where('mc_module_id', $m->id)->sum('slt_hours');
            if ($actSum > 0 && $actSum > $m->slt_hours) {
                $block('FR-36', 'modules', __('Module :seq activities SLT (:act SLT) exceeds module planned SLT (:total SLT).', ['seq' => $m->seq, 'act' => $actSum, 'total' => $m->slt_hours]));
            }
        }
        if ($comps->isEmpty()) {
            $block('FR-39', 'assessment', __('Add at least one assessment component.'));
        } elseif (abs($comps->sum('weight_percent') - 100) > 0.001) {
            $block('FR-39', 'assessment', __('Assessment weightings total :total%; they must total 100%.', ['total' => rtrim(rtrim(number_format((float) $comps->sum('weight_percent'), 1), '0'), '.')]));
        }
        if ($comps->contains(fn ($c) => (float) $c->pass_mark > (float) $c->max_mark)) {
            $block('FR-39', 'assessment', __('A pass mark is above its maximum mark.'));
        }
        if (! $v->ip_confirmed) {
            $block('FR-47', 'submit', __('Confirm that third-party materials respect copyright and intellectual property rules.'));
        }

        $min = (int) $this->settings->get('slt.min_hours_samc');
        if ($v->category === 'samc' && $v->parent_course_id) {
            $block('FR-30', 'modules', __('A SAMC is a stand-alone micro-credential and must not be linked to a parent course.'));
        }
        if ($v->category === 'mce' && $v->parent_course_id) {
            $block('FR-29', 'modules', __('An MCE is a non-credit short learning course and must not be linked to a parent course.'));
        }

        match ($v->category) {
            'umc' => $this->umc($v, $modules, $total, $block, $los, $comps, $warn),
            'samc' => $total < $min ? $block('FR-30', 'modules', __('A SAMC needs at least :min SLT; the modules total :total SLT.', ['min' => $min, 'total' => $total])) : null,
            'mce' => $this->mce($v, $total, $min, $block),
        };

        // Table 4 Auto-Check 1: SLT totals match computed credit (SLT / 40, or SLT / 80 for practical/clinical).
        if ($v->category !== 'mce' && ($v->proposed_credit ?? null) !== null && (float) $v->proposed_credit > 0) {
            $isPractical = (bool) ($v->is_practical_exempt ?? false);
            $computedCredits = SltCalculator::computeCredit($total, $isPractical);
            $divisor = $isPractical ? SltCalculator::SLT_PER_CREDIT_PRACTICAL : SltCalculator::SLT_PER_CREDIT_STANDARD;
            if ($computedCredits !== (int) round((float) $v->proposed_credit) && $total > 0) {
                $warn('T4-01', 'credential', __('Total SLT (:slt) corresponds to :calc credit(s) at :div SLT per credit, which differs from :cur.', [
                    'slt' => $total,
                    'calc' => $computedCredits,
                    'div' => $divisor,
                    'cur' => $v->proposed_credit,
                ]));
            }
        }

        // Table 4 Auto-Check 4: Online + Independent Learning SLT meets the >= 80% ODL minimum (unless practical-exempt).
        $f2fPhysical = (int) $modules->sum('f2f_physical_slt') + (int) $comps->sum('slt_f2f_physical');
        $f2fOnline = (int) $modules->sum('f2f_online_slt') + (int) $comps->sum('slt_f2f_online');
        $nf2f = (int) $modules->sum('nf2f_slt') + (int) $comps->sum('slt_nf2f');
        if (($f2fPhysical + $f2fOnline + $nf2f) > 0 && empty($v->is_practical_exempt)) {
            $odlShare = SltCalculator::computeOdlSharePercent($f2fPhysical, $f2fOnline, $nf2f);
            if ($odlShare < SltCalculator::ODL_MIN_PERCENT) {
                $block('T4-04', 'modules', __('Online and Independent Learning SLT is :pct%, which is below the :min% ODL minimum.', [
                    'pct' => $odlShare,
                    'min' => SltCalculator::ODL_MIN_PERCENT,
                ]));
            }
        }

        $assessedMloParentClos = $los
            ->filter(fn ($l) => strtolower((string) ($l->outcome_level ?? 'clo')) === 'mlo' && $links->contains('learning_outcome_id', $l->id) && ! empty($l->parent_clo_code))
            ->pluck('parent_clo_code')
            ->map(fn ($c) => strtoupper((string) $c))
            ->unique()
            ->all();

        foreach ($los as $lo) {
            $isClo = strtolower((string) ($lo->outcome_level ?? 'clo')) !== 'mlo';
            $coveredByMlo = $isClo && in_array(strtoupper((string) $lo->code), $assessedMloParentClos, true);
            if (! $links->contains('learning_outcome_id', $lo->id) && ! $coveredByMlo) {
                $warn('FR-40', 'assessment', __('Outcome :code has no assessment.', ['code' => $lo->code]));
            }
        }
        foreach ($comps as $c) {
            if (! $links->contains('assessment_component_id', $c->id)) {
                $warn('FR-40', 'assessment', __('Assessment component ":name" is not linked to any outcome.', ['name' => $c->name_en ?: 'untitled']));
            }
        }
        if ($v->category === 'samc' && $v->credit_sought && ! $v->qv_planned) {
            $warn('FR-30', 'credential', __('You seek credit but Quality Verification is not planned.'));
        }
        $credTypes = json_decode((string) ($v->credential_types ?? '[]'), true) ?: [];
        $derivedLevel = ProposalController::derivedAchievementLevel((string) $v->category, $v->credit_model ?? null);
        if ($v->achievement_level === 'module') {
            if ($derivedLevel !== 'module') {
                $block('FR-42', 'credential', __('This micro-credential category and structure awards achievement at the whole micro-credential level.'));
            } elseif (! in_array('badge', $credTypes, true)) {
                $block('FR-42', 'credential', __('Module-level achievement requires Digital Badge to be selected; Certificates and Digital Credentials apply to the whole micro-credential.'));
            }
        }
        $readinessRows = DB::table('proposal_readiness')->where('mc_version_id', $versionId)->pluck('status', 'item');
        $notYet = $readinessRows->filter(fn ($st) => $st === 'not_yet')->count();
        // Learning platform defaults to UCreds unless explicitly marked not_yet
        $effectiveCount = $readinessRows->count() + ($readinessRows->has('platform') ? 0 : 1);
        $unset = max(0, count(config('proposals.readiness')) - $effectiveCount);
        if ($notYet + $unset > 0) {
            $warn('FR-43', 'readiness', __(':count readiness items are not yet ready.', ['count' => $notYet + $unset]));
        }

        return ['blocking' => $b, 'warnings' => $w, 'slt' => $total];
    }

    private function umc(object $v, $modules, int $total, \Closure $block, $los = null, $comps = null, ?\Closure $warn = null): void
    {
        $course = $v->parent_course_id ? DB::table('parent_courses as c')->leftJoin('programmes as p', 'p.id', '=', 'c.programme_id')->where('c.id', $v->parent_course_id)->first(['c.*', 'p.accreditation_status']) : null;
        if (! $course) {
            $block('FR-50', 'modules', __('Choose the parent course from the reference data.'));
        } elseif ($course->accreditation_status !== 'accredited') {
            $block('FR-51', 'modules', __('The parent programme is not recorded as accredited.'));
        }
        if ($course && ! empty($course->clos) && $los && $los->isNotEmpty()) {
            $cloList = array_filter(array_map('trim', explode(';', (string) $course->clos)));
            if (! empty($cloList)) {
                foreach ($los as $lo) {
                    if (empty($lo->parent_clo_id)) {
                        $block('FR-50', 'outcomes', __('Outcome :code must be mapped to a parent course learning outcome (CLO).', ['code' => $lo->code]));
                    }
                }
            }
        }
        if (! $v->credit_model) {
            $block('FR-52', 'modules', __('Choose one unbundling model.'));
        }
        if ($course && $modules->isNotEmpty() && $total !== (int) $course->slt_hours) {
            $block('FR-53', 'modules', __('The modules total :total SLT; they must equal the parent course (:parent SLT).', ['total' => $total, 'parent' => $course->slt_hours]));
        }
        $whole = (int) $this->settings->get('slt.min_hours_umc_whole');
        if ($modules->isNotEmpty() && $total < $whole) {
            $block('FR-54', 'modules', __('The whole UMC needs at least :min hours; the modules total :total hours.', ['min' => $whole, 'total' => $total]));
        }
        if ($v->credit_model === 'credit_based') {
            $per = max(1, (int) ($this->settings->get('slt.min_hours_module_credit_model') ?: 40));
            $expectedCount = $course ? max(1, (int) round((float) ($course->credit ?: intdiv((int) $course->slt_hours, $per)))) : 0;
            if ($expectedCount > 0 && $modules->isNotEmpty() && $modules->count() !== $expectedCount) {
                $block('FR-55', 'modules', __('A :credits-credit credit-based UMC requires exactly :count modules of :step SLT each (currently :actual).', [
                    'credits' => $expectedCount,
                    'count' => $expectedCount,
                    'step' => $per,
                    'actual' => $modules->count(),
                ]));
            }
            foreach ($modules as $m) {
                if ($m->slt_hours < $per) {
                    $block('FR-55', 'modules', __('Module :seq has :hours SLT; the credit-based model needs at least :min.', ['seq' => $m->seq, 'hours' => $m->slt_hours, 'min' => $per]));
                } elseif ($expectedCount > 0 && (int) $m->slt_hours !== $per) {
                    $block('FR-55', 'modules', __('Module :seq has :hours SLT; each credit-based module must be exactly :step SLT (1 credit per module).', ['seq' => $m->seq, 'hours' => $m->slt_hours, 'step' => $per]));
                } elseif ($m->slt_hours % $per !== 0) {
                    $block('FR-55', 'modules', __('Module :seq has :hours SLT; credit-based modules must be multiples of :step SLT.', ['seq' => $m->seq, 'hours' => $m->slt_hours, 'step' => $per]));
                }
            }
            if ($comps && $warn && $comps->whereNotNull('mc_module_id')->isNotEmpty()) {
                $assignedMods = $comps->pluck('mc_module_id')->filter()->all();
                foreach ($modules as $m) {
                    if (! in_array($m->id, $assignedMods, true)) {
                        $warn('FR-55', 'assessment', __('Module :seq in credit-based model has no linked assessment component.', ['seq' => $m->seq]));
                    }
                }
            }
        }
        if ($v->credit_model === 'topic_based') {
            if ($modules->isNotEmpty() && $modules->count() < 2) {
                $block('FR-52', 'modules', __('The unbundled structure requires at least 2 modules.'));
            }
        }
        if ($v->credit_model === 'separate_assessment') {
            $assessCount = $modules->where('is_assessment', true)->count();
            $learnCount = $modules->where('is_assessment', false)->count();

            if ($assessCount === 0) {
                $block('FR-56', 'modules', __('The separate learning and assessment model needs at least one assessment module.'));
            } elseif ($learnCount === 0) {
                $block('FR-56', 'modules', __('The separate learning and assessment model requires at least one learning module and one dedicated assessment module.'));
            } elseif ($assessCount > 1) {
                $block('FR-56', 'modules', __('The separate learning and assessment model requires exactly one integrated assessment module.'));
            }

            foreach ($modules->where('is_assessment', true) as $am) {
                if ($am->slt_hours <= 0) {
                    $block('FR-56', 'modules', __('The assessment module must have allocated learning time (SLT).'));
                }
            }
        }
    }

    private function mce(object $v, int $total, int $min, \Closure $block): void
    {
        if ($total <= 0) {
            $block('FR-29', 'basics', __('Enter the total planned learning time (SLT) for this MCE (under :min SLT).', ['min' => $min]));
        } elseif ($total >= $min) {
            $block('FR-29', 'basics', __('An MCE is below :min hours; total learning time is :total hours. Reclassify it as a SAMC.', ['min' => $min, 'total' => $total]));
        }
        if ($v->proposed_credit !== null || $v->proposed_mqf_level !== null) {
            $block('FR-29', 'credential', __('An MCE carries no credit or MQF level. Clear the proposed credit and MQF level.'));
        }
    }
}
