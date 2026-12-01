<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qv_evidence', function (Blueprint $t) {
            $t->string('file_path', 255)->nullable()->after('file_ref');
        });
    }

    public function down(): void
    {
        Schema::table('qv_evidence', function (Blueprint $t) {
            $t->dropColumn('file_path');
        });
    }
};
