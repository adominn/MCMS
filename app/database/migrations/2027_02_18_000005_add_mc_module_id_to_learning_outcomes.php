<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_outcomes', function (Blueprint $table) {
            if (! Schema::hasColumn('learning_outcomes', 'mc_module_id')) {
                $table->unsignedBigInteger('mc_module_id')->nullable()->after('mc_version_id')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('learning_outcomes', function (Blueprint $table) {
            if (Schema::hasColumn('learning_outcomes', 'mc_module_id')) {
                $table->dropIndex(['mc_module_id']);
                $table->dropColumn('mc_module_id');
            }
        });
    }
};
