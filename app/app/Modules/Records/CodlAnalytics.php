<?php

declare(strict_types=1);

namespace App\Modules\Records;

use Illuminate\Support\Facades\DB;

/**
 * CODL Analytics aggregation: approved MCs by faculty (PTj), by category (UMC/SAMC/MCE),
 * and contribution toward stackable degree pathways.
 */
final class CodlAnalytics
{
    public static function summary(): array
    {
        // Distinct micro-credentials that have at least one approved version
        $approvedMcs = DB::table('micro_credentials as m')
            ->join('ptjs as p', 'p.id', '=', 'm.ptj_id')
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('mc_versions as v')
                    ->whereColumn('v.micro_credential_id', 'm.id')
                    ->where('v.status', 'approved');
            })
            ->select('m.id', 'm.category', 'm.ptj_id', 'p.code as ptj_code', 'p.name as ptj_name')
            ->get();

        $totalApproved = $approvedMcs->count();
        $totalAll = DB::table('micro_credentials')->count();
        $activeCohorts = DB::table('offerings')->whereIn('status', ['ready', 'open', 'running'])->count();
        $pendingCodlOfferings = DB::table('offerings')
            ->where('readiness_state', 'endorsed')
            ->whereNotIn('status', ['cancelled', 'ended'])
            ->count();

        // Category breakdown (UMC / SAMC / MCE)
        $cohortByCat = DB::table('offerings as o')
            ->join('mc_versions as v', 'v.id', '=', 'o.mc_version_id')
            ->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')
            ->whereIn('o.status', ['ready', 'open', 'running'])
            ->selectRaw('m.category, count(*) as n')
            ->groupBy('m.category')
            ->pluck('n', 'category');

        $catMeta = [
            'umc' => ['label' => 'UMC', 'name' => 'Unbundled Micro-Credential', 'color' => '#0052ff'],
            'samc' => ['label' => 'SAMC', 'name' => 'Stand-Alone Micro-Credential', 'color' => '#007d79'],
            'mce' => ['label' => 'MCE', 'name' => 'Executive / Non-Credit MC', 'color' => '#6929c4'],
        ];
        $byCategory = [];
        foreach ($catMeta as $key => $meta) {
            $cnt = $approvedMcs->where('category', $key)->count();
            $byCategory[$key] = [
                'key' => $key,
                'label' => $meta['label'],
                'name' => $meta['name'],
                'color' => $meta['color'],
                'count' => $cnt,
                'percent' => $totalApproved > 0 ? round(($cnt / $totalApproved) * 100, 1) : 0.0,
                'active_cohorts' => (int) ($cohortByCat[$key] ?? 0),
            ];
        }

        // Faculty (PTj) breakdown sorted descending
        $byFaculty = $approvedMcs->groupBy('ptj_id')->map(function ($rows) {
            $first = $rows->first();

            return [
                'ptj_code' => (string) $first->ptj_code,
                'ptj_name' => (string) $first->ptj_name,
                'total' => $rows->count(),
                'umc' => $rows->where('category', 'umc')->count(),
                'samc' => $rows->where('category', 'samc')->count(),
                'mce' => $rows->where('category', 'mce')->count(),
            ];
        })->sortByDesc('total')->values()->all();

        $maxFacultyCount = ! empty($byFaculty) ? max(1, (int) $byFaculty[0]['total']) : 1;

        // Stackable Degree / Pathway contribution
        $latestPathways = DB::table('pathways as pw')
            ->join('programmes as pr', 'pr.id', '=', 'pw.programme_id')
            ->whereRaw('pw.version_no = (select max(p2.version_no) from pathways as p2 where p2.programme_id = pw.programme_id)')
            ->select('pw.id', 'pw.reference', 'pw.status', 'pr.code as programme_code', 'pr.name as programme_name', 'pr.total_credits')
            ->orderBy('pr.code')
            ->get();

        $itemsByPathway = DB::table('pathway_items')
            ->selectRaw('pathway_id, count(distinct micro_credential_id) as mc_count, sum(credits) as mapped_credits')
            ->groupBy('pathway_id')
            ->get()
            ->keyBy('pathway_id');

        $plansByPathway = DB::table('stackable_plans')
            ->selectRaw('pathway_id, count(*) as n')
            ->groupBy('pathway_id')
            ->pluck('n', 'pathway_id');

        $stackableDegrees = $latestPathways->map(function ($pw) use ($itemsByPathway, $plansByPathway) {
            $agg = $itemsByPathway->get($pw->id);
            $totalCredits = max(1, (int) ($pw->total_credits ?: 120));
            $maxTransfer = (int) floor($totalCredits * 0.70);
            $mappedCredits = round((float) ($agg->mapped_credits ?? 0), 1);
            $coveragePct = $maxTransfer > 0 ? min(100, (int) round(($mappedCredits / $maxTransfer) * 100)) : 0;

            return [
                'reference' => (string) $pw->reference,
                'status' => (string) $pw->status,
                'programme_code' => (string) $pw->programme_code,
                'programme_name' => (string) $pw->programme_name,
                'total_credits' => $totalCredits,
                'max_transfer_credits' => $maxTransfer,
                'mapped_mcs' => (int) ($agg->mc_count ?? 0),
                'mapped_credits' => $mappedCredits,
                'coverage_pct' => $coveragePct,
                'learners_planning' => (int) ($plansByPathway[$pw->id] ?? 0),
            ];
        })->sortByDesc('mapped_credits')->values()->all();

        return [
            'totals' => [
                'approved_mcs' => $totalApproved,
                'all_mcs' => $totalAll,
                'active_cohorts' => $activeCohorts,
                'pending_codl_offerings' => $pendingCodlOfferings,
                'faculties_active' => count($byFaculty),
                'stackable_pathways' => count($stackableDegrees),
            ],
            'by_category' => $byCategory,
            'by_faculty' => $byFaculty,
            'max_faculty_count' => $maxFacultyCount,
            'stackable_degrees' => $stackableDegrees,
        ];
    }
}
