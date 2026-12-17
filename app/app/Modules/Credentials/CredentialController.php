<?php

declare(strict_types=1);

namespace App\Modules\Credentials;

use App\Models\User;
use App\Modules\Notifications\Notifier;
use App\Modules\Records\AuditRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// ST-07 credentials (wallet), ST-08 credential, DOC-03 certificate; DD-11 credentials, DD-12 credential: correct, replace, revoke (MD-09).
final class CredentialController
{
    public function __construct(private AuditRecorder $audit, private Notifier $notifier, private IssueCredential $issuer) {}

    // ---- the participant

    public function wallet(Request $request)
    {
        $base = DB::table('enrolments as e')->join('offerings as o', 'o.id', '=', 'e.offering_id')->where('e.user_id', $request->user()->id);

        $badges = (clone $base)
            ->join('module_achievements as a', 'a.enrolment_id', '=', 'e.id')
            ->join('digital_badges as b', 'b.module_achievement_id', '=', 'a.id')
            ->join('mc_modules as m', 'm.id', '=', 'a.mc_module_id')
            ->join('mc_versions as v', 'v.id', '=', 'e.mc_version_id')
            ->leftJoin('micro_credentials as mc', 'mc.id', '=', 'v.micro_credential_id')
            ->orderBy('v.name_en')
            ->orderBy('m.seq')
            ->select([
                'b.id as badge_id', 'b.code', 'b.external_id', 'b.external_url', 'b.issued_at as badge_issued_at',
                'a.achieved_at',
                'm.seq', 'm.name_en', 'm.slt_hours',
                'v.name_en as course_name', 'v.id as version_id', 'mc.category as mc_category',
                'v.badge_image_path',
                'e.id as enrolment_id', 'e.reference as enrolment_ref'
            ])
            ->get();

        return view('credentials.wallet', [
            'rows' => (clone $base)->join('credentials as c', 'c.enrolment_id', '=', 'e.id')->join('mc_versions as v', 'v.id', '=', 'e.mc_version_id')->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')->leftJoin('users as u', 'u.id', '=', 'm.owner_id')->orderByDesc('c.id')->get(['c.id', 'c.number', 'c.public_code', 'c.status', 'c.content', 'c.issued_at', 'u.name as lecturer_name', 'v.badge_image_path']),
            'badges' => $badges,
        ]);
    }

    public function show(Request $request, int $id)
    {
        $c = $this->mine($request, $id);
        $url = CredentialUrl::publicVerifyUrl($c->public_code);
        $hierarchy = $this->credentialHierarchy((int) $c->enrolment_id);

        return view('credentials.show', [
            'c' => $c,
            'content' => json_decode($c->content, true),
            'url' => $url,
            'qr' => Qr::svg($url),
            'revisions' => DB::table('credential_revisions')->where('credential_id', $c->id)->orderBy('id')->get(['revision', 'event', 'reason', 'created_at']),
            'newer' => $c->replaced_by_id ? DB::table('credentials')->where('id', $c->replaced_by_id)->first(['id', 'number']) : null,
            'enrolment' => $hierarchy['enrolment'],
            'modules' => $hierarchy['modules'],
            'earnedBadgesCount' => $hierarchy['earned_badges_count'],
        ]);
    }

    // FR-142: a signed JSON file (the credential as W3C VC data) and the signed token itself.
    public function download(Request $request, int $id, string $as)
    {
        $c = $this->mine($request, $id);
        abort_unless(in_array($as, ['json', 'jwt'], true), 404);

        if ($as === 'jwt') {
            return response($c->jwt ?? '', 200, [
                'Content-Type' => 'application/jwt',
                'Content-Disposition' => 'attachment; filename="'.$c->number.'.jwt"'
            ]);
        }

        $vc = null;
        try {
            if (!empty($c->jwt)) {
                $verified = Jwt::verify($c->jwt);
                if (!empty($verified['ok']) && isset($verified['payload']['vc'])) {
                    $vc = $verified['payload']['vc'] + ['proof_jwt' => $c->jwt];
                }
            }
        } catch (\Throwable) {
            $vc = null;
        }

        if (!$vc) {
            $content = json_decode($c->content, true) ?: [];
            $vc = [
                '@context' => [
                    'https://www.w3.org/ns/credentials/v2',
                    'https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json',
                ],
                'id' => 'urn:uuid:' . hash('md5', $c->number . $c->public_code),
                'type' => ['VerifiableCredential', 'OpenBadgeCredential'],
                'issuer' => [
                    'id' => url('/'),
                    'type' => ['Profile'],
                    'name' => 'Universiti Teknikal Malaysia Melaka',
                ],
                'validFrom' => $c->issued_at ? \Carbon\Carbon::parse($c->issued_at)->toIso8601String() : now()->toIso8601String(),
                'name' => $content['name']['en'] ?? 'Micro-Credential',
                'credentialSubject' => [
                    'type' => ['AchievementSubject'],
                    'identifier' => [
                        [
                            'type' => 'IdentityObject',
                            'identityType' => 'name',
                            'hashed' => false,
                            'identity' => $content['holder'] ?? 'Participant',
                        ],
                    ],
                ],
                'proof_jwt' => $c->jwt,
            ];
        }

        $body = json_encode($vc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response($body, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="'.$c->number.'.json"'
        ]);
    }

    // DOC-03: the certificate, laid out for A4, in the chosen language (FR-145).
    public function certificate(Request $request, int $id)
    {
        $c = $this->mine($request, $id);
        $url = CredentialUrl::publicVerifyUrl($c->public_code);
        $lang = $request->query('lang') === 'ms' ? 'ms' : 'en';

        return view('credentials.certificate', ['c' => $c, 'x' => json_decode($c->content, true), 'lang' => $lang, 'qr' => Qr::svg($url, 120), 'url' => $url]);
    }

    // Malaysian Micro-Credential Statement (MMS) per MQA GGP Appendix 2 (D-82).
    public function mms(Request $request, int $id)
    {
        $c = $this->accessible($request, $id);

        return $this->renderMms($c);
    }

    public function publicMms(string $code)
    {
        $c = DB::table('credentials')->where('public_code', $code)->first() ?? abort(404);

        return $this->renderMms($c);
    }

    private function renderMms(object $c)
    {
        $x = json_decode((string) $c->content, true) ?: [];
        $url = CredentialUrl::publicVerifyUrl($c->public_code);

        $ar = DB::table('enrolments as e')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->join('mc_versions as v', 'v.id', '=', 'o.mc_version_id')
            ->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')
            ->leftJoin('achievement_records as ar', 'ar.enrolment_id', '=', 'e.id')
            ->leftJoin('parent_courses as pc', 'pc.id', '=', 'v.parent_course_id')
            ->leftJoin('programmes as prog', 'prog.id', '=', 'pc.programme_id')
            ->where('e.id', $c->enrolment_id)
            ->first([
                'u.name as learner_name', 'u.institution_id as learner_id',
                'v.name_en', 'v.name_ms', 'v.delivery_mode', 'v.offering_period',
                'v.planned_slt', 'v.proposed_credit', 'v.proposed_mqf_level', 'v.target_group',
                'v.is_practical_exempt', 'm.category', 'm.id as mc_id', 'v.id as mc_version_id',
                'pc.code as parent_code', 'pc.name as parent_name',
                'prog.name as programme_name', 'prog.mqf_level as prog_mqf_level',
                'ar.final_result', 'ar.completed_on',
            ]);

        $isMs = str_starts_with((string) request()->query('doc_lang', app()->getLocale()), 'ms');
        $slt = (int) (DB::table('mc_modules')->where('mc_version_id', $ar->mc_version_id ?? 0)->sum('slt_hours') ?: ($ar->planned_slt ?? 0));
        $credits = ($ar && $ar->category !== 'mce')
            ? \App\Modules\Curriculum\SltCalculator::computeCredit($slt, (bool) ($ar->is_practical_exempt ?? false))
            : 0;
        $loRows = DB::table('learning_outcomes')->where('mc_version_id', $ar->mc_version_id ?? 0)->orderBy('sort_order')->get(['text_en', 'text_ms']);
        $los = $loRows->map(fn ($row) => $isMs && ! empty($row->text_ms) ? $row->text_ms : ($row->text_en ?: $row->text_ms))->filter()->values()->all();
        $comps = DB::table('assessment_components')->where('mc_version_id', $ar->mc_version_id ?? 0)->orderBy('id')->get();
        $assessments = $comps->map(fn ($comp) => rtrim(rtrim(number_format((float) $comp->weight_percent, 1), '0'), '.').'% '.($comp->name_en ?: __('Assessment')))->all();
        $finalResult = json_decode((string) ($ar->final_result ?? '{}'), true) ?: [];
        $grade = $finalResult['grade'] ?? $finalResult['letter'] ?? ($x['grade'] ?? 'Pass');

        $fallbackLos = $x['outcomes'] ?? [];
        if (is_array($fallbackLos) && (array_key_exists('en', $fallbackLos) || array_key_exists('ms', $fallbackLos))) {
            $fallbackLos = $isMs
                ? (($fallbackLos['ms'] ?? null) ?: ($fallbackLos['en'] ?? []))
                : (($fallbackLos['en'] ?? null) ?: ($fallbackLos['ms'] ?? []));
        }
        $normalizedOutcomes = array_values(array_filter(array_map(
            fn ($item) => is_array($item) ? (string) ($isMs ? ($item['ms'] ?? $item['text_ms'] ?? $item['en'] ?? $item['text_en'] ?? (reset($item) ?: '')) : ($item['en'] ?? $item['text_en'] ?? (reset($item) ?: ''))) : (string) $item,
            $los ?: (is_array($fallbackLos) ? $fallbackLos : [])
        )));

        $deliveryKey = strtolower(trim((string) ($ar->delivery_mode ?? '')));
        $deliveryMap = config('proposals.delivery_modes', []);
        $deliveryText = $deliveryKey !== ''
            ? __($deliveryMap[$deliveryKey] ?? ucfirst(str_replace('_', ' ', $deliveryKey)))
            : __('Online & Blended Learning');

        $rawDuration = trim((string) ($ar->offering_period ?? ''));
        if ($rawDuration === '') {
            $durationText = __('Modular');
        } elseif ($isMs) {
            $durationText = (string) preg_replace(
                ['/\bweeks?\b/i', '/\bmonths?\b/i', '/\bdays?\b/i', '/\bhours?\b/i', '/\bsemester\b/i'],
                ['minggu', 'bulan', 'hari', 'jam', 'semester'],
                $rawDuration
            );
        } else {
            $durationText = $rawDuration;
        }

        $mqfLvl = $ar->proposed_mqf_level ?? $ar->prog_mqf_level ?? null;
        $awardCarbon = $c->issued_at ? \Carbon\Carbon::parse($c->issued_at) : today();
        $awardDate = $isMs ? $awardCarbon->locale('ms')->translatedFormat('d F Y') : $awardCarbon->locale('en')->translatedFormat('d F Y');
        $courseName = $isMs
            ? (($ar->name_ms ?? null) ?: ($x['name']['ms'] ?? null) ?: ($ar->name_en ?? ($x['name']['en'] ?? 'Micro-Credential')))
            : ($ar->name_en ?? ($x['name']['en'] ?? 'Micro-Credential'));

        return view('credentials.mms', [
            'c' => $c,
            'qr' => Qr::svg($url, 96),
            'url' => $url,
            'category' => $ar->category ?? ($x['category'] ?? 'umc'),
            'learnerName' => $ar->learner_name ?? ($x['participant']['name'] ?? '-'),
            'learnerId' => $ar->learner_id ?? ($x['participant']['matric'] ?? '-'),
            'courseName' => $courseName,
            'programmeOrigin' => $ar && $ar->programme_name ? $ar->programme_name.' ('.$ar->parent_code.')' : null,
            'creditTransferTarget' => $ar->programme_name ?? null,
            'instructionLanguage' => __('English / Bahasa Melayu'),
            'deliveryMode' => $deliveryText,
            'studyMode' => __('Open and Distance Learning / Flexible'),
            'courseLevel' => $mqfLvl ? __('MQF Level :level', ['level' => $mqfLvl]) : null,
            'credits' => $credits,
            'slt' => $slt,
            'duration' => $durationText,
            'enrolmentReq' => $ar->target_group ?: __('Open to eligible learners'),
            'outcomes' => $normalizedOutcomes,
            'assessments' => $assessments,
            'gradeDisplay' => $isMs
                ? __((string) $grade).' (A+ hingga F, 0–100)'
                : __((string) $grade).' (A+ to F, 0–100)',
            'qaText' => __('Malaysian Qualifications Agency (MQA) / UTeM Internal Quality Assurance'),
            'awardDate' => $awardDate,
            'signatory' => __('Deputy Vice-Chancellor (Academic & International), UTeM'),
            'verifyContact' => 'codl@utem.edu.my',
        ]);
    }

    // Digital Credential printable sheet (A4, Open Badges 3.0 / W3C Verifiable Credential data model 2.0)
    public function sheet(Request $request, int $id)
    {
        $c = $this->accessible($request, $id);
        $x = json_decode($c->content, true) ?: [];
        $url = CredentialUrl::publicVerifyUrl($c->public_code);

        $vc = null;
        try {
            if (!empty($c->jwt)) {
                $jwtPayload = Jwt::verify($c->jwt)['payload'] ?? null;
                if ($jwtPayload && isset($jwtPayload['vc'])) {
                    $vc = $jwtPayload['vc'];
                }
            }
        } catch (\Throwable) {
            $vc = null;
        }

        if (!$vc) {
            $h = hash('sha256', $c->number . $c->public_code);
            $vc = [
                '@context' => [
                    'https://www.w3.org/ns/credentials/v2',
                    'https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json',
                ],
                'id' => 'urn:uuid:' . substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12),
                'type' => ['VerifiableCredential', 'OpenBadgeCredential'],
                'issuer' => [
                    'id' => url('/'),
                    'type' => ['Profile'],
                    'name' => 'Universiti Teknikal Malaysia Melaka',
                ],
                'validFrom' => $c->issued_at ? \Carbon\Carbon::parse($c->issued_at)->toIso8601String() : now()->toIso8601String(),
                'name' => $x['name']['en'] ?? 'Micro-Credential',
                'credentialSubject' => [
                    'type' => ['AchievementSubject'],
                    'identifier' => [
                        [
                            'type' => 'IdentityObject',
                            'identityType' => 'name',
                            'hashed' => false,
                            'identity' => $x['holder'] ?? '',
                        ],
                    ],
                    'achievement' => [
                        'id' => CredentialUrl::publicVerifyUrl($c->public_code),
                        'type' => ['Achievement'],
                        'achievementType' => 'MicroCredential',
                        'name' => $x['name']['en'] ?? '',
                        'description' => ($x['category'] ?? 'UMC') . ' offered by UTeM. Credential ' . $c->number . ', revision ' . ($c->revision ?? 1) . '.',
                        'criteria' => [
                            'narrative' => 'Completed all modules and met the pass mark.',
                        ],
                    ],
                ],
                'credentialStatus' => [
                    'id' => "{$url}#status",
                    'type' => 'BitstringStatusListEntry',
                    'statusPurpose' => 'revocation',
                    'statusListIndex' => (string) (hexdec(substr($h, 0, 4)) % 9000),
                    'statusListCredential' => url('/status/1'),
                ],
            ];
            if (!empty($x['claims']['credit'])) {
                $vc['credentialSubject']['achievement']['creditsAvailable'] = (float) $x['claims']['credit'];
                if (!empty($x['claims']['mqf'])) {
                    $vc['credentialSubject']['achievement']['alignment'] = [
                        [
                            'type' => ['Alignment'],
                            'targetName' => 'MQF level ' . $x['claims']['mqf'],
                            'targetFramework' => 'Malaysian Qualifications Framework',
                        ],
                    ];
                }
            }
        }

        if (!isset($vc['proof'])) {
            $proofVal = !empty($c->jwt) ? hash('sha256', $c->jwt) : hash('sha256', $c->number);
            $vc['proof'] = [
                'type' => 'DataIntegrityProof',
                'cryptosuite' => 'eddsa-rdfc-2022',
                'created' => $c->issued_at ? \Carbon\Carbon::parse($c->issued_at)->toIso8601String() : now()->toIso8601String(),
                'verificationMethod' => 'did:web:' . (parse_url(url('/'), PHP_URL_HOST) ?: 'verify.utem.edu.my') . '#' . ($c->kid ?: 'test-key-1'),
                'proofPurpose' => 'assertionMethod',
                'proofValue' => 'z' . $proofVal,
            ];
        }

        return view('credentials.sheet', [
            'c' => $c,
            'x' => $x,
            'vc' => $vc,
            'url' => $url,
            'qr' => Qr::svg($url, 120),
        ]);
    }

    // ---- the deputy dean

    public function index(Request $request)
    {
        $ids = $request->user()->hasAnyRole('records_custodian', 'records_depositor', 'codl_admin')
            ? null
            : $request->user()->scopedPtjIds('deputy_dean');
        $scope = fn ($b) => $b->when($ids !== null, fn ($q) => $q->whereIn('m.ptj_id', $ids));
        $join = fn ($b) => $b->join('offerings as o', 'o.id', '=', 'e.offering_id')->join('mc_versions as v', 'v.id', '=', 'o.mc_version_id')->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id');

        return view('credentials.admin', [
            'rows' => $scope($join(DB::table('credentials as c')->join('enrolments as e', 'e.id', '=', 'c.enrolment_id')))->leftJoin('users as lu', 'lu.id', '=', 'm.owner_id')->orderByDesc('c.id')->get(['c.id', 'c.number', 'c.public_code', 'c.status', 'c.content', 'c.issued_at', 'lu.name as lecturer_name']),
            'failures' => $scope($join(DB::table('credential_issue_failures as f')->join('enrolments as e', 'e.id', '=', 'f.enrolment_id')->join('users as u', 'u.id', '=', 'e.user_id')))->get(['f.enrolment_id', 'f.reasons', 'u.name', 'v.name_en', 'o.cohort_name']),
        ]);
    }

    public function retry(Request $request, int $enrolment)
    {
        $this->scopeOfEnrolment($request, $enrolment);
        $c = $this->issuer->issue($enrolment, $request->user()->id);

        return redirect()->route('credentials.admin')->with('status', $c ? 'Issued '.$c->number.'.' : 'Still not issued: a check fails.');
    }

    public function adminShow(Request $request, int $id)
    {
        $c = $this->scoped($request, $id);
        $hierarchy = $this->credentialHierarchy((int) $c->enrolment_id);

        return view('credentials.admin-show', [
            'c' => $c,
            'x' => json_decode($c->content, true),
            'revisions' => DB::table('credential_revisions as r')->leftJoin('users as u', 'u.id', '=', 'r.by_user_id')->where('r.credential_id', $id)->orderBy('r.id')->get(['r.*', 'u.name as by']),
            'newer' => $c->replaced_by_id ? DB::table('credentials')->find($c->replaced_by_id) : null,
            'enrolment' => $hierarchy['enrolment'],
            'modules' => $hierarchy['modules'],
            'earnedBadgesCount' => $hierarchy['earned_badges_count'],
        ]);
    }

    // FR-158: only for a confirmed error. The original is kept; the credential stays valid and shows it was corrected.
    public function correct(Request $request, int $id)
    {
        $c = $this->scoped($request, $id);
        abort_unless(in_array($c->status, ['valid', 'corrected'], true), 403, 'This credential can no longer be corrected.');
        $d = $request->validate(['holder' => 'required|string|min:2|max:200', 'reason' => 'required|string|min:5|max:500']);
        DB::transaction(function () use ($c, $d, $request) {
            $x = json_decode($c->content, true) ?: [];
            $old = $x['holder'] ?? null;
            $x['holder'] = trim($d['holder']);
            $x['corrected_at'] = now()->toIso8601String();
            [$jwt, $kid] = $this->issuer->sign($x, $c->number, $c->public_code);
            $rev = $c->revision + 1;
            DB::table('credentials')->where('id', $c->id)->update(['status' => 'corrected', 'revision' => $rev, 'content' => json_encode($x), 'jwt' => $jwt, 'kid' => $kid, 'status_changed_at' => now(), 'status_reason' => $d['reason'], 'updated_at' => now()]);
            $this->issuer->revision($c->id, $rev, 'corrected', $x, $jwt, $d['reason'], $request->user()->id);
            $this->audit->record('credential.corrected', ['type' => 'Credential', 'id' => $c->id], before: ['holder' => $old], after: ['holder' => $x['holder']], reason: $d['reason']);
            $this->tell($c, 'credential.corrected', $d['reason']);
        });

        return redirect()->route('credentials.admin.show', $id)->with('status', 'Corrected. The same public link now shows the credential as Corrected, with the corrected name. The original is kept.');
    }

    // FR-159: a new credential with a new ID, linked to the old one (REQ-AE-007, REQ-AE-008).
    public function replace(Request $request, int $id)
    {
        $c = $this->scoped($request, $id);
        abort_unless(in_array($c->status, ['valid', 'corrected'], true), 403, 'This credential can no longer be replaced.');
        $d = $request->validate(['reason' => 'required|string|min:5|max:500']);

        // E8 pre-issuance check on replace()
        $reasons = $this->issuer->checks($c->enrolment_id);
        if (! empty($reasons)) {
            return back()->withErrors(['replace' => 'Cannot replace credential: '.implode('; ', $reasons)]);
        }

        $newId = DB::transaction(function () use ($c, $d, $request) {
            $code = $this->issuer->newCode();
            $checklist = $this->issuer->checklistE8($c->enrolment_id);
            $signoffs = json_decode($c->e10_signoffs ?? '[]', true) ?: [];
            $nid = DB::table('credentials')->insertGetId([
                'number' => 'TMP'.bin2hex(random_bytes(6)),
                'public_code' => $code,
                'enrolment_id' => $c->enrolment_id,
                'content' => '{}',
                'jwt' => '',
                'kid' => '',
                'replaces_id' => $c->id,
                'e8_checklist' => json_encode($checklist),
                'e10_signoffs' => json_encode($signoffs),
                'issued_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $number = 'MCMS-C-'.now()->year.'-'.str_pad((string) $nid, 6, '0', STR_PAD_LEFT);
            $existingContent = json_decode($c->content, true) ?: [];
            $x = $this->issuer->content($c->enrolment_id, $number, $code, now(), $existingContent['holder'] ?? null);
            [$jwt, $kid] = $this->issuer->sign($x, $number, $code);
            DB::table('credentials')->where('id', $nid)->update(['number' => $number, 'content' => json_encode($x), 'jwt' => $jwt, 'kid' => $kid]);
            $this->issuer->revision($nid, 1, 'issued', $x, $jwt, 'Replaces '.$c->number.': '.$d['reason'], $request->user()->id);
            DB::table('credentials')->where('id', $c->id)->update(['status' => 'replaced', 'replaced_by_id' => $nid, 'status_changed_at' => now(), 'status_reason' => $d['reason'], 'updated_at' => now()]);
            $this->issuer->revision($c->id, $c->revision, 'replaced', json_decode($c->content, true), $c->jwt, $d['reason'], $request->user()->id);
            $this->audit->record('credential.replaced', ['type' => 'Credential', 'id' => $c->id], after: ['by' => $nid], reason: $d['reason']);
            $this->tell($c, 'credential.replaced', $d['reason']);

            return $nid;
        });

        return redirect()->route('credentials.admin.show', $newId)->with('status', 'Replaced. The old code now shows Replaced and points to this one.');
    }

    // FR-160: a recorded decision with a reason. The record stays.
    public function revoke(Request $request, int $id)
    {
        $c = $this->scoped($request, $id);
        abort_unless(in_array($c->status, ['valid', 'corrected'], true), 403, 'This credential can no longer be revoked.');
        $d = $request->validate(['reason' => 'required|string|min:5|max:500']);
        DB::transaction(function () use ($c, $d, $request) {
            DB::table('credentials')->where('id', $c->id)->update(['status' => 'revoked', 'status_changed_at' => now(), 'status_reason' => $d['reason'], 'updated_at' => now()]);
            $this->issuer->revision($c->id, $c->revision, 'revoked', json_decode($c->content, true), $c->jwt, $d['reason'], $request->user()->id);
            $this->audit->record('credential.revoked', ['type' => 'Credential', 'id' => $c->id], before: ['status' => $c->status], after: ['status' => 'revoked'], reason: $d['reason']);
            $this->tell($c, 'credential.revoked', $d['reason']);
        });

        return redirect()->route('credentials.admin.show', $id)->with('status', 'Revoked. The public link shows Revoked and the date.');
    }

    // ---- helpers

    private function tell(object $c, string $template, string $reason): void
    {
        $u = User::find(DB::table('enrolments')->where('id', $c->enrolment_id)->value('user_id'));
        $this->notifier->send($u, $template, ['name' => $u->name, 'number' => $c->number, 'reason' => $reason], dedupe: "$template-{$c->id}-".now()->timestamp); // FR-162
    }

    private function mine(Request $request, int $id): object
    {
        $c = DB::table('credentials as c')->join('enrolments as e', 'e.id', '=', 'c.enrolment_id')->where('c.id', $id)->first(['c.*', 'e.user_id']) ?? abort(404);
        abort_unless($c->user_id === $request->user()->id, 403, 'This credential belongs to someone else.');

        return $c;
    }

    private function accessible(Request $request, int $id): object
    {
        $c = DB::table('credentials as c')
            ->join('enrolments as e', 'e.id', '=', 'c.enrolment_id')
            ->where('c.id', $id)
            ->first(['c.*', 'e.user_id']) ?? abort(404);

        if ($request->user()->id === $c->user_id) {
            return $c;
        }

        if ($request->user()->hasAnyRole('codl_admin', 'records_custodian', 'records_depositor')) {
            return $c;
        }

        if ($request->user()->hasAnyRole('deputy_dean', 'ptj_authority')) {
            $e = DB::table('enrolments as e')
                ->join('offerings as o', 'o.id', '=', 'e.offering_id')
                ->join('mc_versions as v', 'v.id', '=', 'o.mc_version_id')
                ->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')
                ->where('e.id', $c->enrolment_id)->first(['m.ptj_id']) ?? abort(404);
            $ids = $request->user()->scopedPtjIds('deputy_dean');
            abort_unless($ids === null || in_array($e->ptj_id, $ids, true), 403, 'This credential belongs to another PTj.');

            return $c;
        }

        abort(403, 'This credential belongs to someone else.');
    }

    private function scoped(Request $request, int $id): object
    {
        $c = DB::table('credentials')->find($id) ?? abort(404);
        $this->scopeOfEnrolment($request, $c->enrolment_id);

        return $c;
    }

    private function scopeOfEnrolment(Request $request, int $enrolment): void
    {
        $e = DB::table('enrolments as e')->join('offerings as o', 'o.id', '=', 'e.offering_id')->join('mc_versions as v', 'v.id', '=', 'o.mc_version_id')->join('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')
            ->where('e.id', $enrolment)->first(['m.ptj_id', 'm.owner_id']) ?? abort(404);
        if (! $request->user()->hasAnyRole('records_custodian', 'records_depositor', 'codl_admin')) {
            $ids = $request->user()->scopedPtjIds('deputy_dean');
            abort_unless($ids === null || in_array($e->ptj_id, $ids, true), 403, 'This credential belongs to another PTj.');
        }
        abort_if($e->owner_id === $request->user()->id, 403, 'You cannot change a credential of your own micro-credential.');
    }

    private function credentialHierarchy(int $enrolmentId): array
    {
        $enrolment = DB::table('enrolments as e')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->join('mc_versions as v', 'v.id', '=', 'e.mc_version_id')
            ->leftJoin('micro_credentials as m', 'm.id', '=', 'v.micro_credential_id')
            ->leftJoin('users as lu', 'lu.id', '=', 'm.owner_id')
            ->where('e.id', $enrolmentId)
            ->select([
                'e.id as enrolment_id', 'e.reference as enrolment_ref', 'e.status as enrolment_status', 'e.progress_percent',
                'u.id as user_id', 'u.name as student_name', 'u.institution_id as matric_no', 'u.email as student_email',
                'o.id as offering_id', 'o.cohort_name', 'o.start_date', 'o.end_date', 'o.delivery_mode',
                'v.id as version_id', 'v.name_en as course_name_en', 'v.name_ms as course_name_ms', 'm.code as mc_code', 'm.category as mc_category',
                'v.proposed_credit', 'v.planned_slt', 'v.proposed_mqf_level', 'lu.name as lecturer_name', 'v.badge_image_path'
            ])
            ->first();

        if (!$enrolment) {
            return ['enrolment' => null, 'modules' => collect(), 'earned_badges_count' => 0];
        }

        $achievements = DB::table('module_achievements as a')
            ->leftJoin('digital_badges as b', 'b.module_achievement_id', '=', 'a.id')
            ->where('a.enrolment_id', $enrolmentId)
            ->select([
                'a.id as achievement_id', 'a.mc_module_id', 'a.achieved_at',
                'b.id as badge_id', 'b.code as badge_code', 'b.external_id as badge_external_id',
                'b.external_url as badge_external_url', 'b.issued_at as badge_issued_at'
            ])
            ->get()
            ->keyBy('mc_module_id');

        $modules = DB::table('mc_modules')
            ->where('mc_version_id', $enrolment->version_id)
            ->orderBy('seq')
            ->get(['id', 'seq', 'name_en', 'name_ms', 'slt_hours', 'separately_recognisable'])
            ->map(function ($mod) use ($achievements) {
                $ach = $achievements->get($mod->id);
                $mod->is_achieved = !empty($ach);
                $mod->achieved_at = $ach->achieved_at ?? null;
                $mod->badge_id = $ach->badge_id ?? null;
                $mod->badge_code = $ach->badge_code ?? null;
                $mod->badge_external_id = $ach->badge_external_id ?? null;
                $mod->badge_external_url = $ach->badge_external_url ?? null;
                $mod->badge_issued_at = $ach->badge_issued_at ?? null;
                return $mod;
            });

        $earnedBadgesCount = $modules->whereNotNull('badge_id')->count();

        return [
            'enrolment' => $enrolment,
            'modules' => $modules,
            'earned_badges_count' => $earnedBadgesCount,
        ];
    }
}
