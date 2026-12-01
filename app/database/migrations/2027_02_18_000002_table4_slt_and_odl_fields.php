<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mc_versions', function (Blueprint $t) {
            if (! Schema::hasColumn('mc_versions', 'is_practical_exempt')) {
                $t->boolean('is_practical_exempt')->default(false);
            }
            if (! Schema::hasColumn('mc_versions', 'f2f_physical_slt')) {
                $t->unsignedSmallInteger('f2f_physical_slt')->default(0);
            }
            if (! Schema::hasColumn('mc_versions', 'f2f_online_slt')) {
                $t->unsignedSmallInteger('f2f_online_slt')->default(0);
            }
            if (! Schema::hasColumn('mc_versions', 'nf2f_slt')) {
                $t->unsignedSmallInteger('nf2f_slt')->default(0);
            }
            if (! Schema::hasColumn('mc_versions', 'odl_share_percent')) {
                $t->decimal('odl_share_percent', 5, 2)->nullable();
            }
        });

        Schema::table('learning_outcomes', function (Blueprint $t) {
            if (! Schema::hasColumn('learning_outcomes', 'plo_code')) {
                $t->string('plo_code', 20)->nullable();
            }
            if (! Schema::hasColumn('learning_outcomes', 'mqf_cluster')) {
                $t->string('mqf_cluster', 20)->nullable();
            }
            if (! Schema::hasColumn('learning_outcomes', 'teaching_method')) {
                $t->string('teaching_method', 120)->nullable();
            }
        });

        Schema::table('mc_modules', function (Blueprint $t) {
            if (! Schema::hasColumn('mc_modules', 'f2f_physical_slt')) {
                $t->unsignedSmallInteger('f2f_physical_slt')->default(0);
            }
            if (! Schema::hasColumn('mc_modules', 'f2f_online_slt')) {
                $t->unsignedSmallInteger('f2f_online_slt')->default(0);
            }
            if (! Schema::hasColumn('mc_modules', 'nf2f_slt')) {
                $t->unsignedSmallInteger('nf2f_slt')->default(0);
            }
        });

        Schema::table('assessment_components', function (Blueprint $t) {
            if (! Schema::hasColumn('assessment_components', 'slt_f2f_physical')) {
                $t->unsignedSmallInteger('slt_f2f_physical')->default(0);
            }
            if (! Schema::hasColumn('assessment_components', 'slt_f2f_online')) {
                $t->unsignedSmallInteger('slt_f2f_online')->default(0);
            }
            if (! Schema::hasColumn('assessment_components', 'slt_nf2f')) {
                $t->unsignedSmallInteger('slt_nf2f')->default(0);
            }
            if (! Schema::hasColumn('assessment_components', 'is_final')) {
                $t->boolean('is_final')->default(false);
            }
        });
    }

    public function down(): void
    {
        // Non-destructive rollback
    }
};
