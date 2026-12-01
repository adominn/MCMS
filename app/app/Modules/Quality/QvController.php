<?php

declare(strict_types=1);

namespace App\Modules\Quality;

use App\Modules\Core\Settings;
use App\Modules\Core\Tasks;
use App\Modules\Records\AuditRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// MD-10 Quality Verification of a SAMC (FR-163 to FR-175). The lecturer prepares the evidence; the deputy dean confirms, submits and records the result.
final class QvController
{
    public function __construct(private Settings $settings, private AuditRecorder $audit, private QvAlerts $alerts) {}

    public function index(Request $request)
    {
        $rows = $this->visible($request)->map(function ($m) {
            $m->open = Qv::open($m->id);
            $m->standing = Qv::standing($m->id);
            $m->last = DB::table('qv_records')->where('micro_credential_id', $m->id)->orderByDesc('cycle_no')->first();
            $m->days = $m->standing ? (int) today()->diffInDays(\Carbon\Carbon::parse($m->standing->valid_until)) : null;
            $m->alert = $m->days !== null ? collect((array) $this->settings->get('alerts.qv_expiry_days'))->sort()->first(fn ($d) => $m->days <= $d) : null;

            return $m;
        });

        return view('quality.index', ['rows' => $rows, 'alertDays' => (array) $this->settings->get('alerts.qv_expiry_days'), 'maxYears' => $this->settings->get('qv.max_validity_years')]);
    }

    public function show(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        $rec = Qv::open($mc);
        if ($rec) {
            Qv::syncLinks($rec->id, $mc);
        }
        $conds = Qv::conditions($mc, $this->settings);
        $isOwner = $this->isOwner($request, $m);
        $canActQv = $request->user()->hasAnyRole('deputy_dean', 'ptj_authority', 'qa_officer') && ! $isOwner;

        $v = Qv::latestVersion($mc);
        $actualSlt = $v ? ((int) DB::table('mc_modules')->where('mc_version_id', $v->id)->sum('slt_hours') ?: ($v->planned_slt ?? null)) : null;

        return view('quality.show', [
            'm' => $m, 'v' => $v, 'rec' => $rec, 'conds' => $conds, 'met' => collect($conds)->every('ok'),
            'ptj' => DB::table('ptjs')->find($m->ptj_id),
            'owner' => DB::table('users')->find($m->owner_id),
            'actualSlt' => $actualSlt,
            'evidence' => $rec ? DB::table('qv_evidence')->where('qv_record_id', $rec->id)->get()->keyBy('item') : collect(),
            'linkUrls' => Qv::linkUrls($mc),
            'evidenceTabs' => $this->evidenceTabs(),
            'history' => DB::table('qv_records')->where('micro_credential_id', $mc)->orderByDesc('cycle_no')->get(),
            'standing' => Qv::standing($mc), 'isOwner' => $isOwner, 'canActQv' => $canActQv, 'maxYears' => $this->settings->get('qv.max_validity_years'),
        ]);
    }

    /** Structured 6-domain evidence tabs mapping both legacy summary keys and detailed items (D-64 plain language). */
    private function evidenceTabs(): array
    {
        $checklist = config('qv.checklist', []);
        $sections = config('qv.sections', []);
        $defs = [
            'eligibility' => [
                'section' => 'D2',
                'legacy' => null,
                'short_en' => 'Eligibility',
                'short_ms' => 'Kelayakan',
                'title_en' => 'Basic Eligibility for Quality Verification',
                'title_ms' => 'Kelayakan Asas Pengesahan Kualiti',
                'desc_en' => 'Verify basic SAMC eligibility conditions and supporting eligibility evidence.',
                'desc_ms' => 'Sahkan syarat kelayakan asas SAMC dan eviden kelayakan sokongan.',
            ],
            'academic_design' => [
                'section' => 'D3',
                'legacy' => 'academic_design',
                'short_en' => 'Academic Design',
                'short_ms' => 'Reka Bentuk',
                'title_en' => 'Academic Design Evidence',
                'title_ms' => 'Eviden Reka Bentuk Akademik',
                'desc_en' => 'Learning outcomes, content mapping, SLT calculation, and proposed credit/MQF justification.',
                'desc_ms' => 'Hasil pembelajaran, pemetaan kandungan, pengiraan SLT serta justifikasi kredit dan tahap MQF.',
            ],
            'assessment' => [
                'section' => 'D4',
                'legacy' => 'assessment_achievement',
                'short_en' => 'Assessment',
                'short_ms' => 'Pentaksiran',
                'title_en' => 'Assessment & Attainment Evidence',
                'title_ms' => 'Eviden Pentaksiran & Pencapaian',
                'desc_en' => 'Assessment plan, rubrics, sample learner work, cohort marks, attainment analysis, and integrity controls.',
                'desc_ms' => 'Pelan pentaksiran, rubrik, sampel hasil kerja, rekod markah kohort, analisis pencapaian dan integriti.',
            ],
            'delivery_support' => [
                'section' => 'D5',
                'legacy' => 'delivery_support',
                'short_en' => 'Delivery',
                'short_ms' => 'Penyampaian',
                'title_en' => 'Delivery & Participant Support Evidence',
                'title_ms' => 'Eviden Penyampaian & Sokongan Peserta',
                'desc_en' => 'Pre-registration details, learning materials, platform access, engagement, support, and feedback.',
                'desc_ms' => 'Maklumat prapendaftaran, bahan pembelajaran, akses platform, penglibatan, sokongan dan maklum balas.',
            ],
            'quality_cqi' => [
                'section' => 'D6',
                'legacy' => 'quality_cqi',
                'short_en' => 'Quality & CQI',
                'short_ms' => 'Kualiti & CQI',
                'title_en' => 'Quality Assurance & CQI Evidence',
                'title_ms' => 'Eviden Jaminan Kualiti & CQI',
                'desc_en' => 'Pre-offering reviews, monitoring records, CQI action plans, effectiveness evaluation, and version control.',
                'desc_ms' => 'Semakan prapenawaran, rekod pemantauan, pelan tindakan CQI, penilaian keberkesanan dan kawalan versi.',
            ],
            'digital_credential' => [
                'section' => 'D7',
                'legacy' => 'credential',
                'short_en' => 'Credential',
                'short_ms' => 'Kredensial',
                'title_en' => 'Digital Credential Evidence',
                'title_ms' => 'Eviden Kredensial Digital',
                'desc_en' => 'Credential format, metadata, verified credit/MQF display rules, authenticity verification, and audit trail.',
                'desc_ms' => 'Format kredensial, metadata, paparan kredit/MQF terverifikasi, mekanisme pengesahan dan jejak audit.',
            ],
        ];

        $out = [];
        foreach ($defs as $key => $meta) {
            $items = [];
            if ($meta['legacy'] && array_key_exists($meta['legacy'], $checklist)) {
                $items[$meta['legacy']] = $checklist[$meta['legacy']];
            }
            foreach (($sections[$meta['section']]['items'] ?? []) as $ik => $fullLabel) {
                if (array_key_exists($ik, $checklist)) {
                    $items[$ik] = $fullLabel;
                }
            }
            $out[$key] = $meta + ['items' => $items];
        }

        return $out;
    }

    /** Begin a cycle. Anyone who may see a confirmed SAMC here can keep evidence (FR-165), but only the lecturer who owns it opens one. */
    public function start(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        abort_unless($this->isOwner($request, $m), 403, 'Only the lecturer who owns this micro-credential can start Quality Verification.');
        if (Qv::open($mc)) {
            return back()->withErrors(['qv' => 'A Quality Verification cycle is already open.']);
        }
        $no = (int) DB::table('qv_records')->where('micro_credential_id', $mc)->max('cycle_no') + 1;
        $id = DB::table('qv_records')->insertGetId(['micro_credential_id' => $mc, 'cycle_no' => $no, 'created_at' => now(), 'updated_at' => now()]);
        Qv::syncLinks($id, $mc);
        $this->audit->record('qv.started', ['type' => 'QvRecord', 'id' => $id], after: ['cycle' => $no]);

        return back()->with('status', "Quality Verification cycle $no started. MCMS linked the evidence it already holds.");
    }

    public function evidence(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        abort_unless($this->isOwner($request, $m), 403);
        $rec = $this->editable($mc);

        $request->validate([
            'upload' => 'nullable|array',
            'upload.*' => 'nullable|file|mimes:pdf,png,jpg,jpeg,doc,docx|max:10240',
        ], [
            'upload.*.mimes' => 'Evidence files must be PDF, PNG, JPG, DOC, or DOCX.',
            'upload.*.max' => 'Each evidence file must not exceed 10 MB.',
        ]);

        foreach (array_keys(config('qv.checklist')) as $item) {
            $row = DB::table('qv_evidence')->where('qv_record_id', $rec->id)->where('item', $item)->first();
            $hasUpload = $request->hasFile("upload.$item");
            if ($row?->linked) {
                if (! $hasUpload && ! $request->has("notes.$item")) {
                    continue;
                }
                $updates = [];
                if ($hasUpload) {
                    $file = $request->file("upload.$item");
                    if ($file && $file->isValid()) {
                        $targetDir = storage_path("app/qv/{$rec->id}/{$item}");
                        if (! is_dir($targetDir)) {
                            mkdir($targetDir, 0755, true);
                        }
                        $orig = basename((string) $file->getClientOriginalName());
                        $safe = preg_replace('/[^A-Za-z0-9._ -]/', '_', $orig) ?: ('evidence_'.time().'.'.$file->getClientOriginalExtension());
                        $file->move($targetDir, $safe);
                        $updates['file_path'] = "qv/{$rec->id}/{$item}/{$safe}";
                    }
                }
                if ($request->has("notes.$item")) {
                    $updates['notes'] = trim((string) $request->input("notes.$item")) ?: null;
                }
                if ($updates !== []) {
                    DB::table('qv_evidence')->where('id', $row->id)->update($updates);
                }
                continue;
            }
            if (! $request->has("status.$item") && ! $hasUpload) {
                continue;
            }
            $st = $request->input("status.$item", $row->status ?? 'not_yet');
            abort_unless(in_array($st, ['available', 'not_yet', 'na'], true), 422);

            $fileRef = trim((string) $request->input("file.$item")) ?: ($row->file_ref ?? null);
            $filePath = $row->file_path ?? null;

            if ($hasUpload) {
                $file = $request->file("upload.$item");
                if ($file && $file->isValid()) {
                    $targetDir = storage_path("app/qv/{$rec->id}/{$item}");
                    if (! is_dir($targetDir)) {
                        mkdir($targetDir, 0755, true);
                    }
                    $orig = basename((string) $file->getClientOriginalName());
                    $safe = preg_replace('/[^A-Za-z0-9._ -]/', '_', $orig) ?: ('evidence_'.time().'.'.$file->getClientOriginalExtension());
                    $file->move($targetDir, $safe);
                    $filePath = "qv/{$rec->id}/{$item}/{$safe}";
                    $fileRef = $safe;
                    if ($st === 'not_yet') {
                        $st = 'available';
                    }
                }
            }

            DB::table('qv_evidence')->updateOrInsert(
                ['qv_record_id' => $rec->id, 'item' => $item],
                [
                    'status' => $st,
                    'file_ref' => $fileRef,
                    'file_path' => $filePath,
                    'notes' => trim((string) $request->input("notes.$item")) ?: null,
                ]
            );
        }
        $this->touchBack($rec);

        $redirect = back()->with('status', 'Evidence checklist saved.');
        if ($request->filled('active_tab')) {
            $redirect->with('qv_active_tab', (string) $request->input('active_tab'));
        }

        return $redirect;
    }

    public function downloadEvidence(Request $request, int $mc, string $item)
    {
        $this->mc($request, $mc);
        $cycleNo = $request->integer('cycle');
        $rec = $cycleNo > 0
            ? DB::table('qv_records')->where('micro_credential_id', $mc)->where('cycle_no', $cycleNo)->first()
            : (Qv::open($mc) ?? DB::table('qv_records')->where('micro_credential_id', $mc)->orderByDesc('cycle_no')->first());
        abort_unless((bool) $rec, 404);

        $ev = DB::table('qv_evidence')->where('qv_record_id', $rec->id)->where('item', $item)->first();
        abort_unless($ev && ! empty($ev->file_path), 404);

        $full = storage_path('app/'.ltrim((string) $ev->file_path, '/\\'));
        abort_unless(is_file($full), 404);

        return response()->file($full);
    }

    /** Appendix D8: what changed since the last verification, and what each change needs (FR-167). */
    public function review(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        abort_unless($this->isOwner($request, $m), 403);
        $rec = $this->editable($mc);
        $out = [];
        foreach (array_keys(config('qv.components')) as $c) {
            $a = $request->input("action.$c", 'none');
            abort_unless(array_key_exists($a, config('qv.review_actions')), 422);
            $out[$c] = ['action' => $a, 'note' => trim((string) $request->input("note.$c"))];
            if ($a !== 'none' && $out[$c]['note'] === '') {
                $request->session()->flash('qv_active_tab', 'changes_submission');
                $request->session()->flash('qv_error_tabs', ['changes_submission']);
                throw ValidationException::withMessages(["note.$c" => 'Describe the change to '.mb_strtolower(config('qv.components')[$c]).'.']);
            }
        }
        DB::table('qv_records')->where('id', $rec->id)->update(['change_review' => json_encode($out), 'updated_at' => now()]);
        $this->touchBack($rec);

        return back()->with('status', 'Material change review saved.')->with('qv_active_tab', 'changes_submission');
    }

    /** The lecturer records the readiness decision (FR-168). It counts only once the deputy dean confirms it. */
    public function readiness(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        abort_unless($this->isOwner($request, $m), 403);
        $rec = $this->editable($mc);
        try {
            $d = $request->validate([
                'decision' => 'required|in:ready,ready_minor,not_ready',
                'missing' => 'nullable|string|max:2000',
                'target_date' => 'nullable|date|after:today',
                'required_actions' => 'nullable|string|max:2000',
                'qvc_mechanism' => 'nullable|string|max:100',
                'evidence_cohort' => 'nullable|string|max:100',
            ]);
        } catch (ValidationException $e) {
            $request->session()->flash('qv_active_tab', 'changes_submission');
            $request->session()->flash('qv_error_tabs', ['changes_submission']);
            throw $e;
        }
        if ($d['decision'] === 'not_ready' && trim((string) ($d['missing'] ?? '')) === '') {
            $request->session()->flash('qv_active_tab', 'changes_submission');
            $request->session()->flash('qv_error_tabs', ['changes_submission']);
            throw ValidationException::withMessages(['missing' => 'Name the critical evidence that is missing.']);
        }

        $signoffs = json_decode($rec->d10_signoffs ?? '[]', true) ?: [];
        $u = $request->user();
        $signoffs['coordinator'] = [
            'user_id' => $u->id,
            'name' => $u->name,
            'position' => $u->position ?? 'Penyelaras SAMC',
            'signed_at' => now()->toIso8601String(),
            'remarks' => 'Semakan kesediaan dalaman SAMC selesai',
        ];

        DB::table('qv_records')->where('id', $rec->id)->update([
            'readiness_decision' => $d['decision'],
            'readiness_missing' => $d['missing'] ?? null,
            'target_date' => $d['target_date'] ?? null,
            'd9_required_actions' => $d['required_actions'] ?? null,
            'qvc_mechanism' => $d['qvc_mechanism'] ?? null,
            'evidence_cohort' => $d['evidence_cohort'] ?? null,
            'readiness_by' => $u->id,
            'readiness_confirmed_by' => null,
            'readiness_confirmed_at' => null,
            'd10_signoffs' => json_encode($signoffs),
            'status' => 'preparing',
            'updated_at' => now(),
        ]);
        Tasks::open('deputy_dean', 'qv_confirm', $rec->id, 'Confirm the Quality Verification readiness decision: '.$m->name_en, "/quality/$mc", $m->ptj_id, area: 'qv_monitoring');
        $this->audit->record('qv.readiness_recorded', ['type' => 'QvRecord', 'id' => $rec->id], after: ['decision' => $d['decision']]); // EV-38

        return back()->with('status', 'Readiness decision recorded. The deputy dean must confirm it.')->with('qv_active_tab', 'changes_submission');
    }

    /** The deputy dean confirms. "Ready to submit" needs the basic conditions too (FR-164), whatever was recorded. */
    public function confirm(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        $rec = $this->editable($mc);
        abort_unless($rec->readiness_decision, 422, 'No readiness decision to confirm.');
        abort_if($rec->readiness_by === $request->user()->id, 403, 'The person who recorded the decision cannot confirm it.');
        $conds = Qv::conditions($mc, $this->settings);
        $ready = in_array($rec->readiness_decision, ['ready', 'ready_minor'], true);
        if ($ready && ! collect($conds)->every('ok')) {
            return back()
                ->with('qv_active_tab', 'eligibility')
                ->with('qv_error_tabs', ['eligibility'])
                ->withErrors(['qv' => 'Not ready to submit: '.collect($conds)->where('ok', false)->pluck('text')->implode('; ').'.']);
        }

        $signoffs = json_decode($rec->d10_signoffs ?? '[]', true) ?: [];
        $u = $request->user();
        $signoffs['faculty_rep'] = [
            'user_id' => $u->id,
            'name' => $u->name,
            'position' => $u->position ?? 'Timbalan Dekan (Akademik)',
            'signed_at' => now()->toIso8601String(),
            'remarks' => $ready ? 'Disahkan sedia untuk penyerahan QV' : 'Disahkan belum sedia',
        ];

        DB::table('qv_records')->where('id', $rec->id)->update([
            'readiness_confirmed_by' => $u->id,
            'readiness_confirmed_at' => now(),
            'd10_signoffs' => json_encode($signoffs),
            'status' => $ready ? 'ready' : 'preparing',
            'updated_at' => now(),
        ]);
        Tasks::close('qv_confirm', $rec->id);
        $this->audit->record('qv.readiness_confirmed', ['type' => 'QvRecord', 'id' => $rec->id], after: ['decision' => $rec->readiness_decision, 'status' => $ready ? 'ready' : 'preparing']);

        return back()->with('status', $ready ? 'Confirmed. The micro-credential is ready to submit.' : 'Confirmed as not ready. It stays in preparation.')->with('qv_active_tab', 'changes_submission');
    }

    /** DOC-11: the submission package as a page (Appendix D). */
    public function package(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        $cycleNo = $request->integer('cycle');
        $rec = $cycleNo > 0
            ? DB::table('qv_records')->where('micro_credential_id', $mc)->where('cycle_no', $cycleNo)->first()
            : (Qv::open($mc) ?? DB::table('qv_records')->where('micro_credential_id', $mc)->orderByDesc('cycle_no')->first());
        abort_unless((bool) $rec, 404, 'There is no package until a Quality Verification cycle is started.');

        $v = Qv::latestVersion($mc);
        $ptj = DB::table('ptjs')->find($m->ptj_id);
        $owner = DB::table('users')->find($m->owner_id);
        $confirmer = $rec->readiness_confirmed_by ? DB::table('users')->find($rec->readiness_confirmed_by) : null;
        $sections = config('qv.sections', []);
        $components = config('qv.material_components', config('qv.components', []));
        $reviewActions = config('qv.review_actions', []);
        $changeReview = json_decode($rec->change_review ?? '[]', true) ?: [];
        $d10Signoffs = json_decode($rec->d10_signoffs ?? '[]', true) ?: [];

        return view('quality.package', [
            'm' => $m,
            'v' => $v,
            'rec' => $rec,
            'ptj' => $ptj,
            'owner' => $owner,
            'confirmer' => $confirmer,
            'sections' => $sections,
            'components' => $components,
            'reviewActions' => $reviewActions,
            'changeReview' => $changeReview,
            'd10Signoffs' => $d10Signoffs,
            'evidence' => DB::table('qv_evidence')->where('qv_record_id', $rec->id)->get()->keyBy('item'),
            'linkUrls' => Qv::linkUrls($mc),
            'modules' => DB::table('mc_modules')->where('mc_version_id', $v->id)->orderBy('seq')->get(),
            'outcomes' => DB::table('learning_outcomes')->where('mc_version_id', $v->id)->orderBy('sort_order')->get(),
        ]);
    }

    /** Appendix D10: 3-role sign-off handler */
    public function signoff(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        $rec = $this->editable($mc);
        $d = $request->validate([
            'role' => 'required|in:coordinator,faculty_rep,qa_authority',
            'remarks' => 'nullable|string|max:1000',
        ]);
        $u = $request->user();
        if ($d['role'] === 'coordinator') {
            abort_unless($this->isOwner($request, $m), 403, 'Hanya penyelaras SAMC boleh menandatangani peranan ini.');
        } elseif ($d['role'] === 'faculty_rep') {
            abort_unless($u->hasAnyRole('deputy_dean', 'ptj_authority'), 403, 'Hanya wakil Fakulti / Timbalan Dekan boleh menandatangani peranan ini.');
        } elseif ($d['role'] === 'qa_authority') {
            abort_unless($u->hasAnyRole('qa_officer', 'codl_admin'), 403, 'Hanya pihak Jaminan Kualiti / Urus Setia boleh menandatangani peranan ini.');
        }

        $signoffs = json_decode($rec->d10_signoffs ?? '[]', true) ?: [];
        $signoffs[$d['role']] = [
            'user_id' => $u->id,
            'name' => $u->name,
            'position' => $u->position ?? match ($d['role']) {
                'coordinator' => 'Penyelaras SAMC',
                'faculty_rep' => 'Timbalan Dekan (Akademik)',
                'qa_authority' => 'Pegawai Jaminan Kualiti',
            },
            'signed_at' => now()->toIso8601String(),
            'remarks' => $d['remarks'] ?: match ($d['role']) {
                'coordinator' => 'Semakan kesediaan dalaman SAMC selesai',
                'faculty_rep' => 'Disahkan sedia untuk penyerahan QV',
                'qa_authority' => 'Pematuhan keperluan audit dan penyerahan QV universiti',
            },
        ];

        DB::table('qv_records')->where('id', $rec->id)->update([
            'd10_signoffs' => json_encode($signoffs),
            'updated_at' => now(),
        ]);

        $this->audit->record('qv.signed', ['type' => 'QvRecord', 'id' => $rec->id], after: ['role' => $d['role']]);

        return back()->with('status', 'Sign-off recorded.')->with('qv_active_tab', 'changes_submission');
    }

    public function submit(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        $rec = DB::table('qv_records')->where('micro_credential_id', $mc)->where('status', 'ready')->first();
        if (! $rec) {
            return back()->withErrors(['qv' => 'Submission needs the status Ready to submit.']); // FR-170
        }
        $d = $request->validate(['submitted_on' => 'required|date|before_or_equal:today', 'reference' => 'required|string|max:60']);
        DB::table('qv_records')->where('id', $rec->id)->update(['status' => 'submitted', 'submitted_on' => $d['submitted_on'], 'submitted_ref' => $d['reference'], 'submitted_by' => $request->user()->id, 'updated_at' => now()]);
        $this->audit->record('qv.submitted', ['type' => 'QvRecord', 'id' => $rec->id], after: ['reference' => $d['reference'], 'on' => $d['submitted_on']]); // EV-39

        return back()->with('status', 'Submission recorded.');
    }

    /** FR-171: the result. Verified writes the one record that every claim is read from (FR-172). */
    public function result(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        abort_unless($m->category === 'samc', 422, 'Quality Verification applies strictly to Standalone Micro-Credentials (SAMC).');

        $rec = DB::table('qv_records')->where('micro_credential_id', $mc)->where('status', 'submitted')->first();
        if (! $rec) {
            return back()->withErrors(['qv' => 'A result can be recorded only after a submission.']);
        }
        $outcome = $request->validate([
            'outcome' => 'required|in:verified,not_verified',
        ])['outcome'];

        if ($outcome === 'not_verified') {
            $d = $request->validate(['note' => 'required|string|max:2000'], ['note.required' => 'Record why it was not verified.']);
            DB::table('qv_records')->where('id', $rec->id)->update(['status' => 'preparing', 'outcome_note' => $d['note'], 'readiness_confirmed_by' => null, 'readiness_confirmed_at' => null, 'decided_by' => $request->user()->id, 'updated_at' => now()]);
            $this->audit->record('qv.not_verified', ['type' => 'QvRecord', 'id' => $rec->id], reason: $d['note']); // EV-40

            return back()->with('status', 'Recorded as not verified. The record is back in preparation.');
        }

        $d = $request->validate([
            'qv_reference' => 'required|string|max:60',
            'verified_credit' => 'required|numeric|min:1|max:99',
            'verified_mqf_level' => 'required|integer|between:1,8',
            'valid_from' => 'required|date',
            'valid_until' => 'required|date|after:valid_from|after_or_equal:today',
            'conditions' => 'nullable|string|max:2000',
            'decision_document' => 'required|string|max:255',
        ]);

        $max = (int) $this->settings->get('qv.max_validity_years');
        $maxValidUntil = \Carbon\Carbon::parse($d['valid_from'])->addYearsNoOverflow($max)->toDateString();
        if (\Carbon\Carbon::parse($d['valid_until'])->toDateString() > $maxValidUntil) {
            $request->session()->flash('qv_active_tab', 'changes_submission');
            $request->session()->flash('qv_error_tabs', ['changes_submission']);
            throw ValidationException::withMessages(['valid_until' => "Quality Verification can be valid for at most $max years from its start (until $maxValidUntil). Check the dates."]); // BR-02
        }

        DB::transaction(function () use ($rec, $mc, $d, $request) {
            $old = DB::table('qv_records')->where('micro_credential_id', $mc)->where('status', 'verified')->get();
            foreach ($old as $o) {
                DB::table('qv_records')->where('id', $o->id)->update(['status' => 'superseded', 'updated_at' => now()]);
            }
            DB::table('qv_records')->where('id', $rec->id)->update([
                'status' => 'verified',
                'qv_reference' => $d['qv_reference'],
                'verified_credit' => $d['verified_credit'],
                'verified_mqf_level' => $d['verified_mqf_level'],
                'valid_from' => $d['valid_from'],
                'valid_until' => $d['valid_until'],
                'conditions' => $d['conditions'] ?? null,
                'decision_document' => $d['decision_document'],
                'reverification' => false,
                'decided_by' => $request->user()->id,
                'updated_at' => now(),
            ]);

            // The bridge Recognition reads. Only this action writes it, updating only current approved version
            $currentVerId = DB::table('mc_versions')
                ->where('micro_credential_id', $mc)
                ->where('status', 'approved')
                ->orderByDesc('version_no')
                ->value('id');

            if ($currentVerId) {
                DB::table('mc_versions')->where('id', $currentVerId)->update([
                    'qv_status' => 'verified',
                    'qv_valid_until' => $d['valid_until'],
                    'proposed_credit' => $d['verified_credit'],
                    'proposed_mqf_level' => $d['verified_mqf_level'],
                    'updated_at' => now(),
                ]);
            }

            Tasks::close('qv_lapse', $rec->id);
            $this->audit->record('qv.verified', ['type' => 'QvRecord', 'id' => $rec->id], after: ['reference' => $d['qv_reference'], 'credit' => $d['verified_credit'], 'mqf' => $d['verified_mqf_level'], 'until' => $d['valid_until']]); // EV-41
        });

        return back()->with('status', 'Result recorded. The catalogue and new credentials now show the verified credit and level.');
    }

    /** FR-174: suspended or withdrawn by the QVC/MQA. The claims stop at once. */
    public function end(Request $request, int $mc)
    {
        $m = $this->mc($request, $mc);
        $d = $request->validate(['to' => 'required|in:suspended,withdrawn', 'reason' => 'required|string|max:2000']);
        $q = Qv::standing($mc) ?? abort(422, 'There is no Quality Verification in force.');
        DB::transaction(fn () => $this->alerts->end($q, $d['to'], $d['reason'], $request->user()->id));

        return back()->with('status', 'Recorded. The Quality Verification claims stopped. Credentials already earned stay.');
    }

    private function editable(int $mc): object
    {
        $rec = Qv::open($mc) ?? abort(422, 'Start a Quality Verification cycle first.');
        abort_if($rec->status === 'submitted', 422, 'The submission is with the QVC/MQA. Record its result first.');

        return $rec;
    }

    private function touchBack(object $rec): void
    {
        // A change after a confirmed readiness invalidates it: the evidence is no longer what was confirmed.
        if ($rec->status === 'ready') {
            DB::table('qv_records')->where('id', $rec->id)->update(['status' => 'preparing', 'readiness_confirmed_by' => null, 'readiness_confirmed_at' => null, 'updated_at' => now()]);
        }
    }

    private function isOwner(Request $request, object $m): bool
    {
        return $m->owner_id === $request->user()->id;
    }

    /** @return \Illuminate\Support\Collection<int, object> confirmed SAMCs the user may see */
    private function visible(Request $request)
    {
        $q = DB::table('micro_credentials as m')->leftJoin('users as u', 'u.id', '=', 'm.owner_id')->where('m.category', 'samc')->where('m.category_status', 'confirmed')->whereExists(fn ($w) => $w->select(DB::raw(1))->from('mc_versions as v')->whereColumn('v.micro_credential_id', 'm.id')->whereIn('v.status', ['approved', 'superseded']));
        $u = $request->user();
        if ($u->hasAnyRole('codl_admin', 'qa_officer', 'academic_authority')) {
            // University-wide access
        } elseif ($u->hasAnyRole('deputy_dean') && ! $u->hasAnyRole('lecturer')) {
            $ids = $u->scopedPtjIds('deputy_dean');
            $ids === null ?: $q->whereIn('m.ptj_id', $ids);
        } else {
            $q->where('m.owner_id', $u->id);
        }

        return $q->get(['m.*', 'u.name as lecturer_name'])->each(fn ($m) => $m->name_en = (string) DB::table('mc_versions')->where('micro_credential_id', $m->id)->orderByDesc('version_no')->value('name_en'));
    }

    private function mc(Request $request, int $id): object
    {
        $m = $this->visible($request)->firstWhere('id', $id);
        abort_unless($m, 404, 'This is not a Quality Verification micro-credential you can see.'); // FR-163

        return $m;
    }
}
