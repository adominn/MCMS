<?php

declare(strict_types=1);

namespace App\Modules\Curriculum;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IndustryEvidenceDocument extends Model
{
    protected $table = 'industry_evidence_documents';

    protected $fillable = [
        'micro_credential_id',
        'mc_version_id',
        'evidence_type',
        'title',
        'source_name',
        'evidence_date',
        'file_path',
        'notes',
        'uploaded_by',
    ];

    protected $casts = [
        'evidence_date' => 'date',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
