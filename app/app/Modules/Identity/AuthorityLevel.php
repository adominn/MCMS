<?php

declare(strict_types=1);

namespace App\Modules\Identity;

/**
 * The 8 functional governance authority levels (D-79).
 * Named strictly by what a user may approve or perform, with no Appendix or P1-P8 labels.
 */
enum AuthorityLevel: string
{
    case ProposalOwnership = 'proposal_ownership';
    case PtjEndorsement = 'ptj_endorsement';
    case AcademicApproval = 'academic_approval';
    case QualityVerification = 'quality_verification';
    case PlatformGovernance = 'platform_governance';
    case CredentialIssuance = 'credential_issuance';
    case AbcDeposit = 'abc_deposit';
    case LearnerOwnership = 'learner_ownership';

    public function label(?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();
        $isMs = str_starts_with($locale, 'ms');

        return match ($this) {
            self::ProposalOwnership => $isMs ? 'Pemilikan Cadangan Akademik' : 'Academic Proposal Ownership',
            self::PtjEndorsement => $isMs ? 'Pengesahan Fakulti / PTj' : 'Faculty / PTj Endorsement',
            self::AcademicApproval => $isMs ? 'Kelulusan Pihak Berkuasa Akademik' : 'Academic Authority Approval',
            self::QualityVerification => $isMs ? 'Pengesahan Jaminan Kualiti' : 'Quality Verification Sign-Off',
            self::PlatformGovernance => $isMs ? 'Tadbir Urus Platform & Rujukan' : 'Platform & Reference Governance',
            self::CredentialIssuance => $isMs ? 'Pengeluaran Kredensial & MMS' : 'Credential & MMS Issuance',
            self::AbcDeposit => $isMs ? 'Kebenaran Deposit ABC Luaran' : 'External ABC Deposit Authorization',
            self::LearnerOwnership => $isMs ? 'Persetujuan & Pemilikan Kredit Pelajar' : 'Learner Consent & Credit Ownership',
        };
    }

    public function description(?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();
        $isMs = str_starts_with($locale, 'ms');

        return match ($this) {
            self::ProposalOwnership => $isMs
                ? 'Mencipta/menghantar cadangan MC, memuat naik bukti industri, dan mengimport markah UCred.'
                : 'Create and submit MC proposals, upload industry evidence, and import UCred marks.',
            self::PtjEndorsement => $isMs
                ? 'Menyokong cadangan MC, kategori, dan kesediaan penawaran di peringkat fakulti/PTj.'
                : 'Endorse MC proposals, category classifications, and offering readiness at PTj level.',
            self::AcademicApproval => $isMs
                ? 'Memberi kelulusan akademik muktamad (Senat) bagi MC baharu, perubahan, pemindahan kredit, dan laluan.'
                : 'Grant final academic approval for new MCs, material changes, credit transfers, and pathways.',
            self::QualityVerification => $isMs
                ? 'Melaksanakan audit pensampelan jaminan kualiti dan menandatangani tindakan CQI.'
                : 'Conduct quality verification sampling audits and sign off CQI actions.',
            self::PlatformGovernance => $isMs
                ? 'Mengurus akaun pengguna, tahap kuasa, dan data rujukan sistem.'
                : 'Manage user accounts, authority level assignments, and system reference data.',
            self::CredentialIssuance => $isMs
                ? 'Mengeluar, membetul, mengganti, dan membatalkan kredensial digital serta MMS.'
                : 'Issue, correct, replace, and revoke digital credentials and MMS statements.',
            self::AbcDeposit => $isMs
                ? 'Mengeksport kumpulan ACR berpersetujuan ke ABC luaran dan merekodkan resit ABC.'
                : 'Export consented ACR batches to the external ABC and record external ABC receipts.',
            self::LearnerOwnership => $isMs
                ? 'Menyemak ACR peribadi dan memberi, menangguhkan, atau menolak persetujuan deposit ABC.'
                : 'Inspect personal ACRs and grant, postpone, or decline external ABC deposit consent.',
        };
    }

    /** Default authority levels mapped from an account role. @return list<self> */
    public static function defaultsForRole(Role $role): array
    {
        return match ($role) {
            Role::Lecturer => [self::ProposalOwnership],
            Role::Reviewer => [],
            Role::DeputyDean, Role::PtjAuthority => [self::PtjEndorsement],
            Role::AcademicAuthority => [self::AcademicApproval],
            Role::QaOfficer => [self::QualityVerification],
            Role::CodlAdmin => [self::PlatformGovernance],
            Role::RecordsCustodian => [self::CredentialIssuance],
            Role::AbcDepositor => [self::AbcDeposit],
            Role::RecordsDepositor => [self::CredentialIssuance, self::AbcDeposit],
            Role::Student => [self::LearnerOwnership],
            Role::IndustryExpert => [],
        };
    }
}
