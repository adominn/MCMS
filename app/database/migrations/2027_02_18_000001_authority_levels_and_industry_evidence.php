<?php

declare(strict_types=1);

use App\Modules\Identity\AuthorityLevel;
use App\Modules\Identity\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_authorities')) {
            Schema::create('user_authorities', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->string('authority_level', 40);
                $t->unsignedBigInteger('ptj_id')->nullable();
                $t->unsignedBigInteger('assigned_by')->nullable();
                $t->date('starts_at')->nullable();
                $t->date('ends_at')->nullable();
                $t->timestamp('revoked_at')->nullable();
                $t->string('reason', 255)->nullable();
                $t->timestamps();

                $t->index(['user_id', 'authority_level']);
            });
        }

        if (! Schema::hasTable('industry_evidence_documents')) {
            Schema::create('industry_evidence_documents', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('micro_credential_id')->index();
                $t->unsignedBigInteger('mc_version_id')->nullable()->index();
                $t->string('title', 180);
                $t->string('source_name', 180);
                $t->date('evidence_date');
                $t->string('file_path', 255);
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('uploaded_by');
                $t->timestamps();
            });
        }

        // Backfill user_authorities from active role_assignments.
        if (Schema::hasTable('role_assignments') && DB::table('user_authorities')->count() === 0) {
            $assignments = DB::table('role_assignments')
                ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', today()))
                ->get();

            foreach ($assignments as $a) {
                $role = Role::tryFrom((string) $a->role);
                if (! $role) {
                    continue;
                }
                foreach (AuthorityLevel::defaultsForRole($role) as $level) {
                    $exists = DB::table('user_authorities')
                        ->where('user_id', $a->user_id)
                        ->where('authority_level', $level->value)
                        ->where('ptj_id', $a->ptj_id)
                        ->exists();
                    if (! $exists) {
                        DB::table('user_authorities')->insert([
                            'user_id' => $a->user_id,
                            'authority_level' => $level->value,
                            'ptj_id' => $a->ptj_id,
                            'assigned_by' => $a->assigned_by ?? null,
                            'starts_at' => $a->valid_from,
                            'ends_at' => $a->valid_to,
                            'reason' => 'Initial migration from account role: '.$role->value,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }

        // Retire industry_expert role assignments cleanly (D-84).
        if (Schema::hasTable('role_assignments')) {
            DB::table('role_assignments')
                ->where('role', 'industry_expert')
                ->whereNull('valid_to')
                ->update(['valid_to' => today()->subDay()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('industry_evidence_documents');
        Schema::dropIfExists('user_authorities');
    }
};
