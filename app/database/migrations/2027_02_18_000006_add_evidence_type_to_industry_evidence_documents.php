<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('industry_evidence_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('industry_evidence_documents', 'evidence_type')) {
                $table->string('evidence_type', 40)->default('industry')->after('mc_version_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('industry_evidence_documents', function (Blueprint $table) {
            if (Schema::hasColumn('industry_evidence_documents', 'evidence_type')) {
                $table->dropColumn('evidence_type');
            }
        });
    }
};
