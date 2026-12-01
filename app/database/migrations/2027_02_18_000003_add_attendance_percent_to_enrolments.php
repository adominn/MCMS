<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrolments', function (Blueprint $t) {
            if (! Schema::hasColumn('enrolments', 'attendance_percent')) {
                $t->decimal('attendance_percent', 5, 2)->nullable()->after('progress_percent');
            }
        });
    }

    public function down(): void
    {
        // Non-destructive rollback
    }
};
