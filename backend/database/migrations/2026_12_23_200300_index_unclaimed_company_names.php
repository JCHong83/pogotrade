<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Find your company" (claims) searches unclaimed names with ILIKE '%…%'. A
 * trigram index serves that without scanning the whole imported directory.
 * pg_trgm ships with PostgreSQL and is allowed on the usual managed hosts.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX companies_unclaimed_name_trgm ON companies USING gin (name gin_trgm_ops) WHERE claimed_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS companies_unclaimed_name_trgm');
    }
};
