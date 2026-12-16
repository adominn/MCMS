<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Modules\Core\Settings;
use Illuminate\Support\Facades\DB;

// MD-15 retention (FR-retention, FR-hold). Only non-academic logs can be disposed of here; academic records, credentials and the audit trail are never listed (dr-nodelete, OI-07).
final class Retention
{
    /** category => [table, date column, setting key, label] */
    public const CATEGORIES = [
        'notifications' => ['notifications', 'created_at', 'retention.notifications_years', 'Notification log'],
        'report_runs' => ['report_runs', 'ran_at', 'retention.report_runs_years', 'Report run log'],
        'integration_calls' => ['integration_calls', 'created_at', 'retention.integration_years', 'Integration call log'],
    ];

    public function __construct(private Settings $settings, private AuditRecorder $audit) {}

    /** Record Ownership Matrix covering all 12 institutional record classes. */
    public static function recordOwnershipMatrix(): array
    {
        return [
            [
                'no' => 1,
                'class_en' => 'MC Curriculum & Approval Documents (Proposal, Senate decisions, LO mapping)',
                'class_ms' => 'Dokumen Kurikulum & Kelulusan MC (Cadangan, kelulusan Senat, pemetaan LO)',
                'owner' => __('Faculty Authority (Deputy Dean) & Academic Authority (Senate)'),
                'creator' => __('Course Coordinator / Lecturer'),
                'retention' => __('Perpetual active lifecycle'),
                'access' => __('Internal institutional'),
            ],
            [
                'no' => 2,
                'class_en' => 'Offering Operational Readiness (Readiness checklists, facilities, LMS setup)',
                'class_ms' => 'Kesiapsiagaan Operasi Penawaran (Senarai semak kesediaan, fasiliti, LMS)',
                'owner' => __('Faculty Authority (Deputy Dean)'),
                'creator' => __('Course Coordinator, Faculty Authority & CODL'),
                'retention' => __('5 years post-cohort'),
                'access' => __('Faculty internal'),
            ],
            [
                'no' => 3,
                'class_en' => 'Cohort Enrolments & Learning Engagement (Learner list, profile, LMS activity logs)',
                'class_ms' => 'Rekod Kohort & Penglibatan Pembelajaran (Senarai peserta, profil, log aktiviti)',
                'owner' => __('Course Coordinator & Faculty Authority'),
                'creator' => __('Course Coordinator & UCreds LMS'),
                'retention' => __('5 years post-cohort'),
                'access' => __('Confidential / Faculty'),
            ],
            [
                'no' => 4,
                'class_en' => 'Assessment Instruments & Marked Scripts (Rubrics, question papers, marked scripts)',
                'class_ms' => 'Instrumen & Skrip / Bukti Penilaian (Rubrik, soalan, skrip bertanda, moderasi)',
                'owner' => __('Course Coordinator & Faculty Authority'),
                'creator' => __('Course Coordinator / Lecturer'),
                'retention' => __('3 years post-results'),
                'access' => __('Strictly confidential / Examinations'),
            ],
            [
                'no' => 5,
                'class_en' => 'Completion Verification Records (Verified results, completion confirmation, badges)',
                'class_ms' => 'Rekod Pengesahan Tamat (Keputusan disahkan, pengesahan tamat, lencana modul)',
                'owner' => __('Faculty Authority & Records Custodian'),
                'creator' => __('Course Coordinator & Faculty Authority'),
                'retention' => __('Perpetual archive'),
                'access' => __('Confidential / University'),
            ],
            [
                'no' => 6,
                'class_en' => 'Digital Credentials & Digital Badges (Signed VC/OB3 payloads, public verify hashes, revocation log)',
                'class_ms' => 'Kredensial Digital & Lencana (Kandungan VC/OB3 disahkan, pautan verifikasi, daftar pembatalan)',
                'owner' => __('Records & Credential Custodian'),
                'creator' => __('Records Custodian & MCMS (Ed25519)'),
                'retention' => __('Perpetual verification'),
                'access' => __('Public verification via code/hash'),
            ],
            [
                'no' => 7,
                'class_en' => 'Academic Credit Records (ACR) (Official credit statements, ACR templates, verifier sign-offs)',
                'class_ms' => 'Rekod Kredit Akademik / ACR (Penyata kredit rasmi, templat ACR, tandatangan pengesah)',
                'owner' => __('Records & Credential Custodian'),
                'creator' => __('Course Coordinator, Faculty Authority & Records Custodian'),
                'retention' => __('Perpetual institutional archive'),
                'access' => __('Official Academic Record'),
            ],
            [
                'no' => 8,
                'class_en' => 'Academic Bank of Credits (ABC) Deposits (Consented deposit batches, transaction receipts, redemption states)',
                'class_ms' => 'Deposit Bank Kredit / ABC (Kelompok deposit berizin, resit transaksi, status penebusan tunggal)',
                'owner' => __('Authorized ABC Depositor'),
                'creator' => __('Authorized ABC Depositor & National ABC Portal'),
                'retention' => __('Perpetual in ABC'),
                'access' => __('Restricted / Learner & Official Agencies'),
            ],
            [
                'no' => 9,
                'class_en' => 'Credit Transfer & Equivalence Decisions (Transfer applications, equivalence mapping, Senate approvals)',
                'class_ms' => 'Penentududukan & Pemindahan Kredit (Permohonan pemindahan, pemetaan kesetaraan, kelulusan Senat)',
                'owner' => __('CODL & Academic Authority (Senate)'),
                'creator' => __('Participant & CODL Evaluation Committee'),
                'retention' => __('Programme tenure + 5 years'),
                'access' => __('Restricted / Academic Office'),
            ],
            [
                'no' => 10,
                'class_en' => 'CQI Reports & Monitoring (Quality review dossiers, stakeholder feedback analysis, improvement action plans)',
                'class_ms' => 'Laporan CQI & Pemantauan (Dossier semakan kualiti, analisis maklum balas pemegang taruh, pelan tindakan)',
                'owner' => __('Faculty Authority & Quality Assurance Officer'),
                'creator' => __('Course Coordinator / Lecturer'),
                'retention' => __('5 years / 2 review cycles'),
                'access' => __('Internal institutional'),
            ],
            [
                'no' => 11,
                'class_en' => 'Quality Verification (QV) Packages (QV dossiers, evidence portfolios, QVC panel decisions)',
                'class_ms' => 'Pakej Verifikasi Kualiti / QV (Dossier QV, portfolio bukti, keputusan panel QVC)',
                'owner' => __('Faculty Authority & Quality Assurance Officer'),
                'creator' => __('Course Coordinator, Faculty Authority & Quality Assurance'),
                'retention' => __('QV validity (3 years) + 5 years archive'),
                'access' => __('Restricted / Quality Assurance'),
            ],
            [
                'no' => 12,
                'class_en' => 'System Audit Trail & Security Logs (Append-only audit_events, hash-chain verification, discrepancy corrections)',
                'class_ms' => 'Log Audit Sistem & Jejak Integriti (audit_events rantaian kriptografi, pembetulan percanggahan)',
                'owner' => __('CODL Administrator & Records Custodian'),
                'creator' => __('MCMS System (append-only log)'),
                'retention' => __('Perpetual, append-only immutable'),
                'access' => __('Confidential / Auditors & Administrators'),
            ],
        ];
    }

    /** JB-19: what has passed its period and is not held. @return list<array{category: string, label: string, years: int, cutoff: string, count: int, held: bool}> */
    public function candidates(): array
    {
        $out = [];
        foreach (self::CATEGORIES as $k => [$table, $col, $key, $label]) {
            $years = (int) $this->settings->get($key);
            $cutoff = today()->subYears($years)->toDateString();
            $out[] = ['category' => $k, 'label' => $label, 'years' => $years, 'cutoff' => $cutoff, 'count' => DB::table($table)->where($col, '<', $cutoff)->count(), 'held' => $this->held($k)];
        }

        return $out;
    }

    public function held(string $category): bool
    {
        return DB::table('retention_holds')->where('category', $category)->whereNull('lifted_at')->exists();
    }

    /** Disposal is approved, logged, and refused while a hold is on or before the period has passed. The disposal record is the only way a row leaves. */
    public function dispose(string $category, int $approverId): object
    {
        [$table, $col, $key] = self::CATEGORIES[$category] ?? abort(404);
        abort_if($this->held($category), 422, 'A hold is on this category, so nothing can be disposed of.');
        $years = (int) $this->settings->get($key);
        $cutoff = today()->subYears($years)->toDateString();

        return DB::transaction(function () use ($table, $col, $category, $cutoff, $years, $approverId) {
            $n = DB::table($table)->where($col, '<', $cutoff)->delete();
            $id = DB::table('disposal_records')->insertGetId(['category' => $category, 'cutoff' => $cutoff, 'row_count' => $n, 'retention_years' => $years, 'approved_by' => $approverId, 'approved_at' => now()]);
            $this->audit->record('disposal.approved', ['type' => 'DisposalRecord', 'id' => $id], after: ['category' => $category, 'rows' => $n, 'cutoff' => $cutoff], actorId: $approverId); // EV-61

            return DB::table('disposal_records')->find($id);
        });
    }
}
