<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Someone asking for an unclaimed (imported) listing to be taken down (GDPR Art. 21, PIPA Art. 37).
        Schema::create('removal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('company_name'); // kept after the company is removed
            $table->string('name');
            $table->string('email');
            $table->string('relationship', 16);
            $table->text('reason');
            $table->string('locale', 8);
            $table->string('status', 16)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // Removed listings: later imports must not bring them back.
        Schema::create('import_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('import_source', 64)->nullable();
            $table->string('import_ref')->nullable();
            $table->string('website_domain')->nullable()->index();
            $table->string('company_name');
            $table->string('reason', 32);
            $table->timestamps();
            $table->index(['import_source', 'import_ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_suppressions');
        Schema::dropIfExists('removal_requests');
    }
};
