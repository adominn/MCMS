<?php

namespace App\Models;

use App\Modules\Identity\AuthorityLevel;
use App\Modules\Identity\Role;
use App\Modules\Identity\RoleAssignment;
use App\Modules\Identity\UserAuthority;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'last_login_at' => 'datetime'];
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    public function authorities(): HasMany
    {
        return $this->hasMany(UserAuthority::class);
    }

    /** Active functional authority levels held by this user (explicit or default from active roles). */
    public function activeAuthorityLevels(): \Illuminate\Support\Collection
    {
        $explicit = $this->authorities()
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', today()))
            ->get()
            ->pluck('authority_level')
            ->filter();

        $fromRoles = $this->activeRoles()
            ->flatMap(fn (Role $r) => AuthorityLevel::defaultsForRole($r));

        return $explicit->merge($fromRoles)->unique(fn (AuthorityLevel $a) => $a->value)->values();
    }

    public function hasAuthority(AuthorityLevel|string ...$levels): bool
    {
        $targets = array_map(fn ($l) => $l instanceof AuthorityLevel ? $l->value : (string) $l, $levels);

        return $this->activeAuthorityLevels()->contains(
            fn (AuthorityLevel $a) => in_array($a->value, $targets, true)
        );
    }

    /** Strict no-self-approval rule (D-79): nobody may approve, endorse, or verify their own work. */
    public function canApproveSubject(?int $creatorId): bool
    {
        return $creatorId === null || (int) $creatorId !== (int) $this->id;
    }

    // Roles in force today (a role has an optional start and end date).
    public function activeRoles()
    {
        return $this->roleAssignments()
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', today()))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', today()))
            ->get()->pluck('role')->unique();
    }

    // PTj ids the user may act in for a role; null means the whole University (FR-12).
    public function scopedPtjIds(string $role): ?array
    {
        // University-wide governance roles have university-wide scope (all PTjs)
        if ($this->hasAnyRole('codl_admin', 'qa_officer', 'academic_authority', 'records_custodian', 'abc_depositor', 'records_depositor')) {
            $specificPtj = $this->roleAssignments()->where('role', $role)->where('scope_type', 'ptj')
                ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', today()))
                ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', today()))
                ->pluck('ptj_id')->filter()->all();
            if (empty($specificPtj)) {
                return null;
            }

            return $specificPtj;
        }

        $targetRoles = [$role];
        if ($role === 'deputy_dean') {
            $targetRoles[] = 'ptj_authority';
        } elseif ($role === 'ptj_authority') {
            $targetRoles[] = 'deputy_dean';
        }

        $a = $this->roleAssignments()->whereIn('role', $targetRoles)
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', today()))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', today()))->get();

        return $a->contains(fn ($x) => in_array($x->scope_type, [null, 'university'], true)) ? null : $a->where('scope_type', 'ptj')->pluck('ptj_id')->filter()->all();
    }

    /** Active roles scoped to the session's active role when acting in a switched role context. @return \Illuminate\Support\Collection<int, Role> */
    public function effectiveRoles(): \Illuminate\Support\Collection
    {
        $activeRoles = $this->activeRoles();

        if (auth()->check() && (int) auth()->id() === (int) $this->id && session()->has('active_role')) {
            $sessionRole = (string) session('active_role');
            $matched = $activeRoles->first(fn (Role $r) => $r->value === $sessionRole);
            if ($matched) {
                return collect([$matched]);
            }
        }

        return $activeRoles;
    }

    public function hasAnyRole(string ...$roles): bool
    {
        $targetRoles = [];
        foreach ($roles as $r) {
            $targetRoles[] = $r;
            if ($r === 'deputy_dean') {
                $targetRoles[] = 'ptj_authority';
            } elseif ($r === 'ptj_authority') {
                $targetRoles[] = 'deputy_dean';
            }
        }

        return $this->effectiveRoles()->contains(function (Role $r) use ($targetRoles) {
            if (in_array($r->value, $targetRoles, true)) {
                return true;
            }
            if ($r->value === 'records_depositor' && (in_array('records_custodian', $targetRoles, true) || in_array('abc_depositor', $targetRoles, true))) {
                return true;
            }
            if ($r->value === 'deputy_dean' && in_array('ptj_authority', $targetRoles, true)) {
                return true;
            }
            if ($r->value === 'ptj_authority' && in_array('deputy_dean', $targetRoles, true)) {
                return true;
            }

            return false;
        });
    }

    public function hasRole(string $role): bool
    {
        return $this->hasAnyRole($role);
    }

    /** Currently active role for this session, falling back to the primary active role. */
    public function currentRole(): ?Role
    {
        $activeRoles = $this->activeRoles();
        $sessionRole = (string) session('active_role');

        if ($sessionRole !== '') {
            $matched = $activeRoles->first(fn (Role $r) => $r->value === $sessionRole);
            if ($matched) {
                return $matched;
            }
        }

        return $activeRoles->first();
    }

    /** Role-appropriate home URL for logos, error actions, and portal return links. */
    public function homeUrl(): string
    {
        return route($this->currentRole()?->homeRouteName() ?? 'tasks');
    }
}
