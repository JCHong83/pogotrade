<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Set by the platform team: hidden from the directory and can't send messages.
            $table->timestamp('suspended_at')->nullable()->index();
            $table->text('suspension_reason')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('resolution')->nullable();
        });

        // One row per run of companies:import, for the admin dashboard.
        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->string('source', 64)->index();
            $table->string('file');
            $table->boolean('dry_run')->default(false);
            $table->boolean('translate')->default(false);
            $table->string('status', 16)->default('running');
            // {"created": 10, "updated": 2, "unchanged": 0, "skipped_claimed": 1, "invalid": 3}
            $table->jsonb('counts')->nullable();
            // The first invalid records: [{"line": 12, "errors": {...}}]
            $table->jsonb('errors')->nullable();
            $table->string('error_file')->nullable();
            $table->text('failure')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
        Schema::table('reports', fn (Blueprint $table) => $table->dropConstrainedForeignId('reviewed_by'));
        Schema::table('reports', fn (Blueprint $table) => $table->dropColumn(['reviewed_at', 'resolution']));
        Schema::table('companies', fn (Blueprint $table) => $table->dropConstrainedForeignId('verified_by'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['suspended_at', 'suspension_reason']));
    }
};
