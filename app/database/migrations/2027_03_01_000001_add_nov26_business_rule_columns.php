<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cqi_records', 'c9_content_change_percent')) {
            Schema::table('cqi_records', function (Blueprint $t) {
                $t->unsignedTinyInteger('c9_content_change_percent')->nullable()->after('c9_is_material_change');
            });
        }

        if (! Schema::hasColumn('offerings', 'codl_approval_state')) {
            Schema::table('offerings', function (Blueprint $t) {
                $t->string('codl_approval_state', 30)->nullable()->after('readiness_state');
            });

            DB::table('offerings')
                ->whereIn('readiness_state', ['ready', 'ready_conditions'])
                ->update(['codl_approval_state' => 'approved']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cqi_records', 'c9_content_change_percent')) {
            Schema::table('cqi_records', function (Blueprint $t) {
                $t->dropColumn('c9_content_change_percent');
            });
        }

        if (Schema::hasColumn('offerings', 'codl_approval_state')) {
            Schema::table('offerings', function (Blueprint $t) {
                $t->dropColumn('codl_approval_state');
            });
        }
    }
};
