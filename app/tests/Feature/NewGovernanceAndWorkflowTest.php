<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Curriculum\ProposalChecker;
use App\Modules\Curriculum\SltCalculator;
use App\Modules\Identity\AuthorityLevel;
use App\Modules\Identity\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['mcms.stub_idp' => true]);
    $this->seed(DatabaseSeeder::class);
    $this->aina = User::where('name', 'Dr. Aina Zulkifli')->first();
    $this->hakim = User::where('name', 'Hakim Rahman')->first();
    $this->amir = User::where('name', 'Amir Hakimi')->first();
    $this->farid = User::where('name', 'Farid Hashim')->first();
});

it('separates accounts from the 8 functional authority levels and enforces no self-approval', function () {
    expect(Role::assignableCases())->not->toContain(Role::IndustryExpert);
    expect(AuthorityLevel::cases())->toHaveCount(8);

    $lecturer = $this->aina;
    expect($lecturer->hasAuthority(AuthorityLevel::ProposalOwnership))->toBeTrue();
    expect($lecturer->canApproveSubject($lecturer->id))->toBeFalse();
    expect($lecturer->canApproveSubject($lecturer->id + 999))->toBeTrue();

    // CODL Admin can grant an additional authority level to a user
    $this->actingAs($this->farid)
        ->post(route('users.authorities.assign', $lecturer), [
            'authority_level' => AuthorityLevel::QualityVerification->value,
            'reason' => 'Appointed to internal quality verification panel',
        ])
        ->assertRedirect();

    expect($lecturer->fresh()->hasAuthority(AuthorityLevel::QualityVerification))->toBeTrue();
});

it('computes credits from SLT and enforces Table 4 ODL minimum check', function () {
    expect(SltCalculator::computeCredit(39))->toBe(0);
    expect(SltCalculator::computeCredit(40))->toBe(1);
    expect(SltCalculator::computeCredit(160))->toBe(4);
    expect(SltCalculator::computeCredit(160, isHalfEffective: true))->toBe(2);
    expect(SltCalculator::computeOdlSharePercent(40, 40, 20))->toBe(60.0);
    expect(SltCalculator::computeOdlSharePercent(10, 30, 60))->toBe(90.0);

    $v = completeUmc();
    $modId = DB::table('mc_modules')->where('mc_version_id', $v)->value('id');
    DB::table('mc_modules')->where('id', $modId)->update([
        'f2f_physical_slt' => 30,
        'f2f_online_slt' => 5,
        'nf2f_slt' => 5,
    ]);

    $check = app(ProposalChecker::class)->check($v);
    expect(collect($check['blocking'])->pluck('fr')->all())->toContain('T4-04');
});

it('allows lecturers to upload industry evidence with source and date on proposals', function () {
    $v = completeUmc();
    $file = UploadedFile::fake()->create('industry_letter.pdf', 100, 'application/pdf');

    $this->actingAs($this->aina)
        ->post(route('proposals.industry-evidence.store', $v), [
            'title' => 'Employer Needs Survey 2026',
            'source_name' => 'MDEC Talent Division',
            'evidence_date' => today()->subDays(5)->toDateString(),
            'notes' => 'Confirms strong demand for AI verification skills.',
            'file' => $file,
        ])
        ->assertRedirect();

    $doc = DB::table('industry_evidence_documents')->where('mc_version_id', $v)->first();
    expect($doc)->not->toBeNull();
    expect($doc->source_name)->toBe('MDEC Talent Division');
});

it('renders the Malaysian Micro-Credential Statement (MMS) with official Appendix 2 fields', function () {
    [$o, , $c] = issued();

    $this->actingAs($this->amir)
        ->get(route('credentials.mms', $c->id))
        ->assertOk()
        ->assertSee('MALAYSIAN MICRO-CREDENTIAL STATEMENT')
        ->assertSee($c->number)
        ->assertSee('Student learning time')
        ->assertSee('Course Learning Outcomes');

    $this->get(route('verify.mms', $c->public_code))
        ->assertOk()
        ->assertSee($c->number);
});
