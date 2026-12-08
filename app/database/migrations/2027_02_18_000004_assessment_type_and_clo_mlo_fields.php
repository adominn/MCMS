<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_components', function (Blueprint $table) {
            if (! Schema::hasColumn('assessment_components', 'assessment_type')) {
                $table->string('assessment_type', 40)->nullable()->after('name_en');
            }
        });

        Schema::table('learning_outcomes', function (Blueprint $table) {
            if (! Schema::hasColumn('learning_outcomes', 'outcome_level')) {
                $table->string('outcome_level', 10)->default('clo')->after('code');
            }
            if (! Schema::hasColumn('learning_outcomes', 'parent_clo_code')) {
                $table->string('parent_clo_code', 30)->nullable()->after('parent_clo_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('assessment_components', function (Blueprint $table) {
            if (Schema::hasColumn('assessment_components', 'assessment_type')) {
                $table->dropColumn('assessment_type');
            }
        });

        Schema::table('learning_outcomes', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['outcome_level', 'parent_clo_code'],
                fn (string $c) => Schema::hasColumn('learning_outcomes', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
