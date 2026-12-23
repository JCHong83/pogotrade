<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['companies', 'products'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                // Fingerprint of the source text each machine translation was made from:
                // {"de": {"description": "<sha1>"}}. Up-to-date translations aren't sent to DeepL again.
                $table->jsonb('translation_sources')->nullable()->after('translation_status');
            });
        }
    }

    public function down(): void
    {
        foreach (['companies', 'products'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('translation_sources'));
        }
    }
};
