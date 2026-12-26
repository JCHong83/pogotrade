<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // AI searches per company and calendar month, for the plan's allowance.
        Schema::create('ai_search_usage', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7); // YYYY-MM
            $table->unsignedInteger('searches')->default(0);
            $table->primary(['company_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_search_usage');
    }
};
