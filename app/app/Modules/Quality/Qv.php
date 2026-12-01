<?php

declare(strict_types=1);

namespace App\Modules\Quality;

use Illuminate\Support\Facades\DB;

// MD-10 rules: the Ready-to-submit conditions (FR-164), the automatic evidence links (FR-166), the open cycle.
final class Qv
{
    /** The cycle being worked on, or null. */
    public static function open(int $mc): ?object
    {
        return DB::table('qv_records')->where('micro_credential_id', $mc)->whereIn('status', ['preparing', 'ready', 'submitted'])->orderByDesc('cycle_no')->first();
    }

    /** The record that stands today: the newest verified one that has not lapsed (FR-172). */
    public static function standing(int $mc): ?object
    {
        return DB::table('qv_records')->where('micro_credential_id', $mc)->where('status', 'verified')->where('valid_until', '>=', today())->orderByDesc('valid_until')->first();
    }

    public static function latestVersion(int $mc): ?object
    {
        return DB::table('mc_versions')->where('micro_credential_id', $mc)->whereIn('status', ['approved', 'superseded'])->orderByDesc('version_no')->first();
    }

    /** @return list<array{ok: bool, text: string}> the basic conditions of Appendix D2 */
    public static function conditions(int $mc, \App\Modules\Core\Settings $settings): array
    {
        $m = DB::table('micro_credentials')->find($mc);
        $v = self::latestVersion($mc);
        $items = [];
        $add = function (bool $ok, string $t) use (&$items) { $items[] = ['ok' => $ok, 'text' => $t]; };

        $add($m->category === 'samc' && $m->category_status === 'confirmed', $m->category === 'samc' && $m->category_status === 'confirmed' ? 'A confirmed SAMC' : 'Not a confirmed SAMC');
        $add($m->origin === 'own', $m->origin === 'own' ? 'A stand-alone offering' : 'Not a stand-alone offering: its modules come from a credit course');
        $min = (int) $settings->get('slt.min_hours_samc');
        $slt = $v ? (int) DB::table('mc_modules')->where('mc_version_id', $v->id)->sum('slt_hours') : 0;
        $add($slt >= $min, "Learning time $slt hours (at least $min needed)");
        $reg = (int) $settings->get('qv.provider_registered') === 1;
        $add($reg, $reg ? 'The provider is registered and authorised' : 'The provider is not recorded as registered and authorised');
        $need = (int) $settings->get('qv.min_completed_cohorts');
        $have = self::completedCohorts($mc);
        $add($have >= $need, "Completed cohorts with verified evidence: $have (at least $need needed)");
        $just = $v && $v->proposed_credit !== null && $v->proposed_mqf_level !== null;
        $add($just, $just ? 'The proposed credit and MQF level are stated and marked as proposed until verified' : 'The proposed credit and MQF level are not both stated');

        return $items;
    }

    /** A cohort that ended, with at least one participant whose completion was confirmed on verified results (BR-03). */
    public static function completedCohorts(int $mc): int
    {
        $v = self::latestVersion($mc);
        if (! $v) {
            return 0;
        }

        return DB::table('offerings as o')
            ->where('o.mc_version_id', $v->id)
            ->where('o.end_date', '<', today())
            ->whereIn('o.status', ['ended', 'running'])
            ->whereExists(fn ($q) => $q->select(DB::raw(1))
                ->from('enrolments as e')
                ->join('achievement_records as a', 'a.enrolment_id', '=', 'e.id')
                ->join('assessment_results as r', 'r.enrolment_id', '=', 'e.id')
                ->whereColumn('e.offering_id', 'o.id')
                ->where('a.completion_status', 'complete')
                ->where('r.status', 'verified')
            )->count();
    }

    /** Evidence that MCMS holds itself is linked, not typed (FR-166). @return array<string, string> item => what was linked */
    public static function links(int $mc): array
    {
        $m = DB::table('micro_credentials')->find($mc);
        $v = self::latestVersion($mc);
        if (! $m || ! $v) {
            return [];
        }
        $settings = app(\App\Modules\Core\Settings::class);
        $out = [];

        // D2: auto-link basic eligibility items that MCMS has already verified
        if ($m->category === 'samc' && $m->category_status === 'confirmed' && $m->origin === 'own') {
            $out['d2_1_standalone'] = 'Confirmed stand-alone SAMC (MCMS registry)';
        }
        $minSlt = (int) $settings->get('slt.min_hours_samc');
        $slt = (int) DB::table('mc_modules')->where('mc_version_id', $v->id)->sum('slt_hours');
        if ($slt >= $minSlt) {
            $out['d2_2_slt_min'] = "Module SLT total: {$slt} hours (min {$minSlt} hours)";
        }
        if ((int) $settings->get('qv.provider_registered') === 1) {
            $out['d2_3_registered_provider'] = 'Registered & authorised provider (UTeM institutional record)';
        }
        $needCohorts = (int) $settings->get('qv.min_completed_cohorts');
        $haveCohorts = self::completedCohorts($mc);
        if ($haveCohorts >= $needCohorts) {
            $out['d2_4_completed_cohort'] = "{$haveCohorts} completed cohort(s) with verified completion in MCMS";
            $out['d2_5_cohort_evidence'] = 'Verified cohort participation, assessment & attainment records in MCMS';
        }
        if ($v->proposed_credit !== null && $v->proposed_mqf_level !== null) {
            $out['d2_6_credit_justification'] = 'Proposed ' . mcms_num($v->proposed_credit) . " credit(s), MQF Level {$v->proposed_mqf_level} (marked proposed until QV)";
        }

        if (DB::table('learning_outcomes')->where('mc_version_id', $v->id)->exists() && DB::table('mc_modules')->where('mc_version_id', $v->id)->exists()) {
            $out['academic_design'] = "Learning outcomes, module structure and SLT calculation of version {$v->version_no}";
            $out['d3_2_outcomes'] = "Learning outcomes of version {$v->version_no}";
            $out['d3_4_structure'] = "Module structure of version {$v->version_no}";
            $out['d3_6_slt_calc'] = "SLT calculation of version {$v->version_no}";
        }
        $cohort = DB::table('offerings as o')->join('mc_versions as x', 'x.id', '=', 'o.mc_version_id')->where('x.micro_credential_id', $mc)->whereExists(fn ($q) => $q->select(DB::raw(1))->from('enrolments as e')->join('assessment_results as r', 'r.enrolment_id', '=', 'e.id')->whereColumn('e.offering_id', 'o.id')->where('r.status', 'verified'))->orderByDesc('o.id')->value('o.cohort_name');
        if ($cohort && DB::table('assessment_components')->where('mc_version_id', $v->id)->exists()) {
            $out['assessment_achievement'] = "Assessment plan of version {$v->version_no} and the verified results of cohort $cohort";
            $out['d4_1_assessment_plan'] = "Assessment plan of version {$v->version_no}";
            $out['d4_6_results'] = "Verified results of cohort $cohort";
        }
        if (json_decode($v->credential_types ?? '[]', true) && DB::table('credentials as c')->join('enrolments as e', 'e.id', '=', 'c.enrolment_id')->join('offerings as o', 'o.id', '=', 'e.offering_id')->join('mc_versions as x', 'x.id', '=', 'o.mc_version_id')->where('x.micro_credential_id', $mc)->exists()) {
            $out['credential'] = 'Credential design of the proposal and the credentials issued, with their signed verification';
            $out['d7_1_format'] = 'Digital credential design registered in system';
        }
        $cqi = DB::table('cqi_records as q')
            ->join('offerings as o', 'o.id', '=', 'q.offering_id')
            ->join('mc_versions as x', 'x.id', '=', 'o.mc_version_id')
            ->where('x.micro_credential_id', $mc)
            ->orderByDesc('q.id')
            ->first(['q.id', 'q.reference']);
        if ($cqi) {
            $out['d6_2_monitoring'] = "Cohort monitoring & quality review {$cqi->reference}";
            $out['d6_6_cqi_plan'] = "CQI action plan in {$cqi->reference}";
        }

        return $out;
    }

    /** Direct clickable MCMS document/PDF URLs for auto-linked evidence items. @return array<string, array{url: string, label: string}> */
    public static function linkUrls(int $mc): array
    {
        $v = self::latestVersion($mc);
        if (! $v) {
            return [];
        }
        $urls = [];
        $proposalUrl = route('proposals.print', $v->id);
        foreach (['d2_1_standalone', 'd2_2_slt_min', 'd2_6_credit_justification', 'academic_design', 'd3_2_outcomes', 'd3_4_structure', 'd3_6_slt_calc', 'd4_1_assessment_plan'] as $k) {
            $urls[$k] = ['url' => $proposalUrl, 'label' => __('Open Proposal PDF')];
        }

        $cohortId = DB::table('offerings as o')
            ->join('mc_versions as x', 'x.id', '=', 'o.mc_version_id')
            ->where('x.micro_credential_id', $mc)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('enrolments as e')->join('assessment_results as r', 'r.enrolment_id', '=', 'e.id')->whereColumn('e.offering_id', 'o.id')->where('r.status', 'verified'))
            ->orderByDesc('o.id')
            ->value('o.id');
        if ($cohortId) {
            $cohortUrl = route('cohort.records', $cohortId);
            foreach (['d2_4_completed_cohort', 'd2_5_cohort_evidence', 'assessment_achievement', 'd4_6_results'] as $k) {
                $urls[$k] = ['url' => $cohortUrl, 'label' => __('Open Cohort Record')];
            }
        }

        $cqiId = DB::table('cqi_records as q')
            ->join('offerings as o', 'o.id', '=', 'q.offering_id')
            ->join('mc_versions as x', 'x.id', '=', 'o.mc_version_id')
            ->where('x.micro_credential_id', $mc)
            ->orderByDesc('q.id')
            ->value('q.id');
        if ($cqiId) {
            $cqiUrl = route('cqi.print', $cqiId);
            foreach (['d6_2_monitoring', 'd6_6_cqi_plan'] as $k) {
                $urls[$k] = ['url' => $cqiUrl, 'label' => __('Open CQI Report PDF')];
            }
        }

        $cred = DB::table('credentials as c')
            ->join('enrolments as e', 'e.id', '=', 'c.enrolment_id')
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->join('mc_versions as x', 'x.id', '=', 'o.mc_version_id')
            ->where('x.micro_credential_id', $mc)
            ->orderByDesc('c.id')
            ->first(['c.id', 'c.public_code']);
        if ($cred) {
            $credUrl = $cred->public_code ? route('verify.show', $cred->public_code) : route('mcs.show', $mc);
            foreach (['credential', 'd7_1_format'] as $k) {
                $urls[$k] = ['url' => $credUrl, 'label' => __('Open Credential Verification')];
            }
        }

        return $urls;
    }

    public static function syncLinks(int $recordId, int $mc): void
    {
        $links = self::links($mc);
        foreach (array_keys(config('qv.checklist')) as $item) {
            $cat = null;
            if (preg_match('/^(d\d+)_/', $item, $matches)) {
                $cat = strtoupper($matches[1]);
            }
            $row = DB::table('qv_evidence')->where('qv_record_id', $recordId)->where('item', $item)->first();
            if (isset($links[$item])) {
                DB::table('qv_evidence')->updateOrInsert(
                    ['qv_record_id' => $recordId, 'item' => $item],
                    ['category' => $cat, 'status' => 'available', 'file_ref' => $links[$item], 'linked' => true]
                );
            } elseif (! $row) {
                DB::table('qv_evidence')->insert([
                    'qv_record_id' => $recordId,
                    'item' => $item,
                    'category' => $cat,
                ]);
            } elseif ($row->linked) {
                DB::table('qv_evidence')->where('id', $row->id)->update(['linked' => false, 'status' => 'not_yet', 'file_ref' => null]); // the link no longer holds
            }
        }
    }
}
