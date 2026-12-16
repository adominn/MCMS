<?php

declare(strict_types=1);

namespace App\Modules\Curriculum;

use App\Support\CsvExporter;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Exports Table 4 SIM Mapping (Unbundling & SLT Breakdown) CSVs
 * for an individual Micro-Credential or an unbundled Parent Course.
 */
final class Table4SimExportService
{
    private const DELIVERY_ACTIVITY_TYPES = ['lecture', 'e_learning'];

    public function exportForMicroCredential(int $mcId, string $format = 'csv'): Response
    {
        $mc = DB::table('micro_credentials as m')
            ->leftJoin('ptjs as p', 'p.id', '=', 'm.ptj_id')
            ->where('m.id', $mcId)
            ->first(['m.*', 'p.code as ptj_code', 'p.name as ptj_name'])
            ?? abort(404);

        $v = DB::table('mc_versions')
            ->where('micro_credential_id', $mcId)
            ->orderByDesc('version_no')
            ->first()
            ?? abort(404);

        $parent = $v->parent_course_id
            ? DB::table('parent_courses as c')
                ->leftJoin('programmes as pr', 'pr.id', '=', 'c.programme_id')
                ->where('c.id', $v->parent_course_id)
                ->first(['c.*', 'pr.code as prog_code', 'pr.name as prog_name'])
            : null;

        $outcomes = DB::table('learning_outcomes')->where('mc_version_id', $v->id)->orderBy('sort_order')->get();
        $clos = $outcomes->filter(fn ($lo) => strtolower((string) ($lo->outcome_level ?? 'clo')) !== 'mlo')->values();
        $mlosByModule = $outcomes->filter(fn ($lo) => strtolower((string) ($lo->outcome_level ?? 'clo')) === 'mlo')->groupBy('mc_module_id');

        $modules = DB::table('mc_modules')->where('mc_version_id', $v->id)->orderBy('seq')->get();
        $modIds = $modules->pluck('id')->all();
        $actsByModule = $modIds
            ? DB::table('mc_module_activities')->whereIn('mc_module_id', $modIds)->orderBy('id')->get()->groupBy('mc_module_id')
            : collect();

        $comps = DB::table('assessment_components')->where('mc_version_id', $v->id)->orderBy('id')->get();
        $compsByModule = $comps->groupBy('mc_module_id');
        $clusters = config('proposals.mqf_clusters', []);

        $credits = $v->proposed_credit ?? round(((float) $v->planned_slt) / 40, 2);
        $codeLabel = $mc->code ?: ('MC-'.$mc->id);

        $exporter = CsvExporter::make()
            ->addTitle('Table 4 SIM Mapping & SLT Breakdown (Micro-Credential)')
            ->addMeta([
                'MC Code' => $codeLabel,
                'MC Title' => $v->name_en,
                'Version' => 'v'.$v->version_no.' ('.ucfirst((string) $v->status).')',
                'Category' => strtoupper((string) $mc->category),
                'Faculty / PTj' => $mc->ptj_code ? ($mc->ptj_code.' - '.$mc->ptj_name) : '-',
                'Parent Course' => $parent ? ($parent->code.' '.$parent->name) : '-',
                'Programme' => ($parent && $parent->prog_code) ? ($parent->prog_code.' - '.$parent->prog_name) : '-',
                'Credit Model' => config('proposals.credit_models')[$v->credit_model ?? ''] ?? ($v->credit_model ?: '-'),
                'Delivery Mode' => config('proposals.delivery_modes')[$v->delivery_mode ?? ''] ?? ($v->delivery_mode ?: '-'),
                'MQF Level' => $v->proposed_mqf_level ? 'MQF '.$v->proposed_mqf_level : '-',
                'Total Planned SLT (h)' => mcms_num((float) $v->planned_slt),
                'Credit Value' => mcms_num((float) $credits),
                'Generated On' => now()->format('d/m/Y H:i'),
            ])
            ->addBlankRow()
            ->addSectionHeading('SECTION 1: COURSE LEARNING OUTCOMES (CLOs)')
            ->addHeaders(['CLO Code', 'Outcome Statement', 'PLO', 'MQF 2.0 Skill Cluster', 'Teaching Method', 'Parent Course CLO']);

        if ($clos->isEmpty()) {
            $exporter->addRow(['-', 'No CLOs recorded yet.', '-', '-', '-', '-']);
        } else {
            foreach ($clos as $clo) {
                $clCode = (string) ($clo->mqf_cluster ?? '');
                $clName = $clCode !== '' && isset($clusters[$clCode]) ? $clCode.' - '.$clusters[$clCode] : ($clCode ?: '-');
                $exporter->addRow([
                    $clo->code ?: '-',
                    $clo->text_en ?: $clo->text_ms ?: '-',
                    $clo->plo_code ?: '-',
                    $clName,
                    $clo->teaching_method ?: '-',
                    $clo->parent_clo_code ?: ($clo->parent_clo_id ? 'CLO'.$clo->parent_clo_id : '-'),
                ]);
            }
        }

        $exporter
            ->addBlankRow()
            ->addSectionHeading('SECTION 2: MODULE SIM MAPPING & SLT BREAKDOWN')
            ->addHeaders([
                'Module',
                'Module Title',
                'Mapped CLO',
                'Module Learning Outcomes (MLOs)',
                'Topics, Delivery & Activities',
                'Assessment (Weight & Pass Mark)',
                'Delivery F2F (h)',
                'Delivery NF2F (h)',
                'Activities F2F (h)',
                'Activities NF2F (h)',
                'Assessment F2F (h)',
                'Assessment NF2F (h)',
                'Total SLT (h)',
            ]);

        $tot = ['df' => 0.0, 'dn' => 0.0, 'af' => 0.0, 'an' => 0.0, 'xf' => 0.0, 'xn' => 0.0, 'slt' => 0.0];
        foreach ($modules as $mod) {
            $mMlos = $mlosByModule->get($mod->id, collect());
            $mActs = $actsByModule->get($mod->id, collect());
            $mComps = $compsByModule->get($mod->id, collect());

            // Include unattached components on the final module if none mapped directly
            if ($mComps->isEmpty() && $mod->seq === $modules->max('seq')) {
                $mComps = $comps->filter(fn ($c) => empty($c->mc_module_id));
            }

            $mappedClos = $mMlos->pluck('parent_clo_code')->filter()->unique()->values()->implode(', ');
            if ($mappedClos === '') {
                $mappedClos = $clos->pluck('code')->filter()->unique()->values()->implode(', ') ?: '-';
            }

            $mloLines = $mMlos->values()->map(function ($m, $idx) {
                $code = $m->code ?: ('MLO'.($idx + 1));

                return $code.': '.($m->text_en ?: $m->text_ms);
            })->implode("\n");

            $topicParts = [];
            if (! empty($mod->key_content)) {
                $topicParts[] = 'TOPICS: '.$mod->key_content;
            }
            $deliveryActs = $mActs->filter(fn ($a) => in_array((string) $a->activity_type, self::DELIVERY_ACTIVITY_TYPES, true));
            $learningActs = $mActs->reject(fn ($a) => in_array((string) $a->activity_type, self::DELIVERY_ACTIVITY_TYPES, true));
            if ($deliveryActs->isNotEmpty()) {
                $topicParts[] = "DELIVERY:\n".$deliveryActs->values()->map(fn ($a, $i) => ($i + 1).'. '.$a->name_en.' ('.mcms_num((float) $a->slt_hours).'h)')->implode("\n");
            }
            if ($learningActs->isNotEmpty()) {
                $topicParts[] = "ACTIVITIES:\n".$learningActs->values()->map(fn ($a, $i) => ($i + 1).'. '.$a->name_en.' ('.mcms_num((float) $a->slt_hours).'h)')->implode("\n");
            }

            $assessText = $mComps->values()->map(function ($c, $i) {
                $aSlt = (float) ($c->slt_f2f_physical ?? 0) + (float) ($c->slt_f2f_online ?? 0) + (float) ($c->slt_nf2f ?? 0);

                return ($i + 1).'. '.$c->name_en.' (Weight: '.$c->weight_percent.'%, Pass >= '.$c->pass_mark.'%'.($aSlt > 0 ? ', SLT: '.mcms_num($aSlt).'h' : '').')';
            })->implode("\n") ?: '-';

            $slt = $this->computeModuleSlt($mod, $mActs, $mComps);
            $tot['df'] += $slt['del_f2f'];
            $tot['dn'] += $slt['del_nf2f'];
            $tot['af'] += $slt['act_f2f'];
            $tot['an'] += $slt['act_nf2f'];
            $tot['xf'] += $slt['ass_f2f'];
            $tot['xn'] += $slt['ass_nf2f'];
            $tot['slt'] += $slt['total'];

            $exporter->addRow([
                'Module '.$mod->seq,
                $mod->name_en ?: $mod->name_ms ?: ('Module '.$mod->seq),
                $mappedClos,
                $mloLines ?: '-',
                implode("\n", $topicParts) ?: '-',
                $assessText,
                mcms_num($slt['del_f2f']),
                mcms_num($slt['del_nf2f']),
                mcms_num($slt['act_f2f']),
                mcms_num($slt['act_nf2f']),
                mcms_num($slt['ass_f2f']),
                mcms_num($slt['ass_nf2f']),
                mcms_num($slt['total']),
            ]);
        }

        $exporter
            ->addBlankRow()
            ->addSummaryRow([
                'TOTAL SLT',
                count($modules).' module(s)',
                '',
                '',
                '',
                'Credit = '.mcms_num($tot['slt'] / 40, 2).' cr (SLT / 40)',
                mcms_num($tot['df']),
                mcms_num($tot['dn']),
                mcms_num($tot['af']),
                mcms_num($tot['an']),
                mcms_num($tot['xf']),
                mcms_num($tot['xn']),
                mcms_num($tot['slt']),
            ]);

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', $codeLabel);
        if (strtolower($format) === 'xlsx') {
            return $exporter->toXlsxResponse("table4-sim-mapping-{$safeCode}.xlsx", 'Table 4 SIM MC');
        }

        return $exporter->toResponse("table4-sim-mapping-{$safeCode}.csv");
    }

    public function exportForParentCourse(int $parentCourseId, string $format = 'csv'): Response
    {
        $course = DB::table('parent_courses as c')
            ->leftJoin('programmes as p', 'p.id', '=', 'c.programme_id')
            ->leftJoin('ptjs as ptj', 'ptj.id', '=', 'p.ptj_id')
            ->where('c.id', $parentCourseId)
            ->first(['c.*', 'p.code as prog_code', 'p.name as prog_name', 'p.mqf_level as prog_mqf', 'ptj.code as ptj_code', 'ptj.name as ptj_name'])
            ?? abort(404);

        $latestVerSub = DB::table('mc_versions')
            ->selectRaw('micro_credential_id, MAX(version_no) as max_ver')
            ->groupBy('micro_credential_id');

        $umcVersions = DB::table('mc_versions as v')
            ->joinSub($latestVerSub, 'lv', fn ($j) => $j->on('lv.micro_credential_id', '=', 'v.micro_credential_id')->on('lv.max_ver', '=', 'v.version_no'))
            ->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')
            ->where('v.parent_course_id', $course->id)
            ->orderBy('m.code')
            ->orderBy('m.id')
            ->get(['v.*', 'm.code as mc_code', 'm.category as mc_category']);

        $parentClos = array_values(array_filter(array_map('trim', explode(';', (string) $course->clos))));

        $exporter = CsvExporter::make()
            ->addTitle('Table 4 SIM Unbundling Mapping (Parent Course)')
            ->addMeta([
                'Parent Course' => $course->code.' - '.$course->name,
                'Programme' => $course->prog_code ? ($course->prog_code.' - '.$course->prog_name) : '-',
                'Faculty / PTj' => $course->ptj_code ? ($course->ptj_code.' - '.$course->ptj_name) : '-',
                'MQF Level' => $course->prog_mqf ? 'MQF '.$course->prog_mqf : '-',
                'Course Credit Value' => mcms_num((float) $course->credit).' credit(s)',
                'Course Planned SLT (h)' => mcms_num((float) $course->slt_hours),
                'Unbundled Micro-Credentials' => $umcVersions->count(),
                'Generated On' => now()->format('d/m/Y H:i'),
            ])
            ->addBlankRow()
            ->addSectionHeading('SECTION 1: PARENT COURSE LEARNING OUTCOMES (CLOs)')
            ->addHeaders(['CLO Code', 'Course Learning Outcome Statement']);

        if (empty($parentClos)) {
            $exporter->addRow(['-', 'No parent CLOs recorded.']);
        } else {
            foreach ($parentClos as $idx => $txt) {
                $exporter->addRow(['CLO'.($idx + 1), $txt]);
            }
        }

        $exporter
            ->addBlankRow()
            ->addSectionHeading('SECTION 2: UNBUNDLED MICRO-CREDENTIALS (SIM MAPPING & SLT MATRIX)')
            ->addHeaders([
                'MC',
                'MC Code',
                'Micro-Credential Title',
                'Mapped CLO',
                'Module Learning Outcomes (MLOs)',
                'Topics',
                'Assessment (plus preparation)',
                'Delivery & Activities',
                'Delivery F2F (h)',
                'Delivery NF2F (h)',
                'Activities F2F (h)',
                'Activities NF2F (h)',
                'Assessment F2F (h)',
                'Assessment NF2F (h)',
                'Total SLT (h)',
                'Credits',
            ]);

        $tot = ['df' => 0.0, 'dn' => 0.0, 'af' => 0.0, 'an' => 0.0, 'xf' => 0.0, 'xn' => 0.0, 'slt' => 0.0, 'cr' => 0.0];

        foreach ($umcVersions as $idx => $v) {
            $outcomes = DB::table('learning_outcomes')->where('mc_version_id', $v->id)->orderBy('sort_order')->get();
            $clos = $outcomes->filter(fn ($lo) => strtolower((string) ($lo->outcome_level ?? 'clo')) !== 'mlo')->values();
            $mlos = $outcomes->filter(fn ($lo) => strtolower((string) ($lo->outcome_level ?? 'clo')) === 'mlo')->values();
            $modules = DB::table('mc_modules')->where('mc_version_id', $v->id)->orderBy('seq')->get();
            $modIds = $modules->pluck('id')->all();
            $actsByModule = $modIds
                ? DB::table('mc_module_activities')->whereIn('mc_module_id', $modIds)->orderBy('id')->get()->groupBy('mc_module_id')
                : collect();
            $comps = DB::table('assessment_components')->where('mc_version_id', $v->id)->orderBy('id')->get();
            $compsByModule = $comps->groupBy('mc_module_id');

            $mappedClos = $clos->map(fn ($c) => $c->parent_clo_code ?: $c->code)->filter()->unique()->values()->implode(', ');
            if ($mappedClos === '') {
                $mappedClos = $mlos->pluck('parent_clo_code')->filter()->unique()->values()->implode(', ') ?: '-';
            }

            $mloList = ($mlos->isNotEmpty() ? $mlos : $clos)->values()->map(fn ($o, $i) => ($i + 1).'. '.($o->text_en ?: $o->text_ms))->implode("\n");
            $topicsList = $modules->values()->map(function ($m) {
                $label = 'Topic '.$m->seq.': '.($m->name_en ?: $m->name_ms);

                return ! empty($m->key_content) ? $label.' - '.$m->key_content : $label;
            })->implode("\n");

            $assessText = $comps->values()->map(function ($c, $i) {
                $aSlt = (float) ($c->slt_f2f_physical ?? 0) + (float) ($c->slt_f2f_online ?? 0) + (float) ($c->slt_nf2f ?? 0);

                return ($i + 1).'. '.$c->name_en.' ('.$c->weight_percent.'%'.($aSlt > 0 ? ', '.mcms_num($aSlt).'h' : '').')';
            })->implode("\n") ?: '-';

            $allActs = $actsByModule->flatten(1);
            $delActs = $allActs->filter(fn ($a) => in_array((string) $a->activity_type, self::DELIVERY_ACTIVITY_TYPES, true));
            $lrnActs = $allActs->reject(fn ($a) => in_array((string) $a->activity_type, self::DELIVERY_ACTIVITY_TYPES, true));
            $actTextParts = [];
            if ($delActs->isNotEmpty()) {
                $actTextParts[] = "DELIVERY:\n".$delActs->values()->map(fn ($a, $i) => ($i + 1).'. '.$a->name_en.' ('.mcms_num((float) $a->slt_hours).'h)')->implode("\n");
            }
            if ($lrnActs->isNotEmpty()) {
                $actTextParts[] = "ACTIVITIES:\n".$lrnActs->values()->map(fn ($a, $i) => ($i + 1).'. '.$a->name_en.' ('.mcms_num((float) $a->slt_hours).'h)')->implode("\n");
            }

            $mcSlt = ['df' => 0.0, 'dn' => 0.0, 'af' => 0.0, 'an' => 0.0, 'xf' => 0.0, 'xn' => 0.0, 'slt' => 0.0];
            foreach ($modules as $mod) {
                $mComps = $compsByModule->get($mod->id, collect());
                if ($mComps->isEmpty() && $mod->seq === $modules->max('seq')) {
                    $mComps = $comps->filter(fn ($c) => empty($c->mc_module_id));
                }
                $s = $this->computeModuleSlt($mod, $actsByModule->get($mod->id, collect()), $mComps);
                $mcSlt['df'] += $s['del_f2f'];
                $mcSlt['dn'] += $s['del_nf2f'];
                $mcSlt['af'] += $s['act_f2f'];
                $mcSlt['an'] += $s['act_nf2f'];
                $mcSlt['xf'] += $s['ass_f2f'];
                $mcSlt['xn'] += $s['ass_nf2f'];
                $mcSlt['slt'] += $s['total'];
            }
            if ($mcSlt['slt'] <= 0 && (float) $v->planned_slt > 0) {
                $mcSlt['slt'] = (float) $v->planned_slt;
                $mcSlt['dn'] = (float) $v->planned_slt;
            }
            $mcCredits = (float) ($v->proposed_credit ?? round($mcSlt['slt'] / 40, 2));

            $tot['df'] += $mcSlt['df'];
            $tot['dn'] += $mcSlt['dn'];
            $tot['af'] += $mcSlt['af'];
            $tot['an'] += $mcSlt['an'];
            $tot['xf'] += $mcSlt['xf'];
            $tot['xn'] += $mcSlt['xn'];
            $tot['slt'] += $mcSlt['slt'];
            $tot['cr'] += $mcCredits;

            $exporter->addRow([
                'MC'.($idx + 1),
                $v->mc_code ?: ('MC-'.$v->micro_credential_id),
                $v->name_en,
                $mappedClos,
                $mloList ?: '-',
                $topicsList ?: '-',
                $assessText,
                implode("\n", $actTextParts) ?: '-',
                mcms_num($mcSlt['df']),
                mcms_num($mcSlt['dn']),
                mcms_num($mcSlt['af']),
                mcms_num($mcSlt['an']),
                mcms_num($mcSlt['xf']),
                mcms_num($mcSlt['xn']),
                mcms_num($mcSlt['slt']),
                mcms_num($mcCredits, 2),
            ]);
        }

        $exporter
            ->addBlankRow()
            ->addSummaryRow([
                'TOTAL',
                $umcVersions->count().' UMC(s)',
                $course->code.' '.$course->name,
                count($parentClos).' CLO(s)',
                '',
                '',
                '',
                '',
                mcms_num($tot['df']),
                mcms_num($tot['dn']),
                mcms_num($tot['af']),
                mcms_num($tot['an']),
                mcms_num($tot['xf']),
                mcms_num($tot['xn']),
                mcms_num($tot['slt']),
                mcms_num($tot['cr'], 2),
            ]);

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $course->code);
        if (strtolower($format) === 'xlsx') {
            return $exporter->toXlsxResponse("table4-sim-mapping-{$safeCode}.xlsx", 'Table 4 SIM Course');
        }

        return $exporter->toResponse("table4-sim-mapping-{$safeCode}.csv");
    }

    /**
     * Compute Delivery / Activities / Assessment F2F & NF2F hours for a module cleanly.
     *
     * @return array{del_f2f:float,del_nf2f:float,act_f2f:float,act_nf2f:float,ass_f2f:float,ass_nf2f:float,total:float}
     */
    private function computeModuleSlt(object $mod, iterable $activities, iterable $components): array
    {
        $assF2f = 0.0;
        $assNf2f = 0.0;
        foreach ($components as $c) {
            $assF2f += (float) ($c->slt_f2f_physical ?? 0) + (float) ($c->slt_f2f_online ?? 0);
            $assNf2f += (float) ($c->slt_nf2f ?? 0);
        }

        $delTotal = 0.0;
        $actTotal = 0.0;
        foreach ($activities as $a) {
            $h = (float) ($a->slt_hours ?? 0);
            if (in_array((string) $a->activity_type, self::DELIVERY_ACTIVITY_TYPES, true)) {
                $delTotal += $h;
            } else {
                $actTotal += $h;
            }
        }

        $modF2f = (float) ($mod->f2f_physical_slt ?? 0) + (float) ($mod->f2f_online_slt ?? 0);
        $modTotal = (float) ($mod->slt_hours ?? 0);
        if ($delTotal + $actTotal <= 0 && $modTotal > ($assF2f + $assNf2f)) {
            // Fall back to module-level NF2F/F2F split when no individual activities were entered
            $rem = max(0.0, $modTotal - $assF2f - $assNf2f);
            $remF2f = min($rem, max(0.0, $modF2f - $assF2f));
            $delF2f = $remF2f;
            $delNf2f = max(0.0, $rem - $remF2f);
            $actF2f = 0.0;
            $actNf2f = 0.0;
        } else {
            // Allocate non-assessment F2F hours proportionally across Delivery vs Activities (0 for pure ODL/NF2F)
            $nonAssF2f = max(0.0, $modF2f - $assF2f);
            $delF2f = min($delTotal, $nonAssF2f);
            $actF2f = min($actTotal, max(0.0, $nonAssF2f - $delF2f));
            $delNf2f = max(0.0, $delTotal - $delF2f);
            $actNf2f = max(0.0, $actTotal - $actF2f);
        }

        $sumParts = $delF2f + $delNf2f + $actF2f + $actNf2f + $assF2f + $assNf2f;
        $total = $sumParts > 0 ? $sumParts : $modTotal;

        return [
            'del_f2f' => $delF2f,
            'del_nf2f' => $delNf2f,
            'act_f2f' => $actF2f,
            'act_nf2f' => $actNf2f,
            'ass_f2f' => $assF2f,
            'ass_nf2f' => $assNf2f,
            'total' => $total,
        ];
    }
}
