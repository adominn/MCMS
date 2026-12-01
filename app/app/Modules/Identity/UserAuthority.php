<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAuthority extends Model
{
    protected $table = 'user_authorities';

    protected $fillable = [
        'user_id',
        'authority_level',
        'ptj_id',
        'assigned_by',
        'starts_at',
        'ends_at',
        'revoked_at',
        'reason',
    ];

    protected $casts = [
        'authority_level' => AuthorityLevel::class,
        'starts_at' => 'date',
        'ends_at' => 'date',
        'revoked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function isActive(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }
        $today = today();
        if ($this->starts_at && $this->starts_at->gt($today)) {
            return false;
        }
        if ($this->ends_at && $this->ends_at->lt($today)) {
            return false;
        }

        return true;
    }
}
