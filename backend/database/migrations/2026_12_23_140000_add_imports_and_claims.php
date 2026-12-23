<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // "registered" (created by its own team) or "imported" (from public sources).
            $table->string('origin', 16)->default('registered')->index();
            // Where an imported record came from, for re-imports: unique per source.
            $table->string('import_source', 64)->nullable();
            $table->string('import_ref')->nullable();
            $table->text('source_url')->nullable();
            $table->timestamp('imported_at')->nullable();
            // Set once someone from the company owns the profile.
            $table->timestamp('claimed_at')->nullable()->index();
            // Normalized website host (no "www."), for matching duplicates and claims.
            $table->string('website_domain')->nullable()->index();
            $table->string('registration_number', 64)->nullable()->index();

            $table->unique(['import_source', 'import_ref']);
        });

        // Companies created so far were registered by their own team.
        DB::table('companies')->update(['claimed_at' => DB::raw('created_at')]);

        Schema::create('company_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // "email_domain" (approved instantly) or "review" (checked by the team).
            $table->string('method', 16);
            $table->string('status', 16)->default('pending')->index();
            $table->text('message')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_claims');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique(['import_source', 'import_ref']);
            $table->dropColumn([
                'origin', 'import_source', 'import_ref', 'source_url', 'imported_at',
                'claimed_at', 'website_domain', 'registration_number',
            ]);
        });
    }
};
