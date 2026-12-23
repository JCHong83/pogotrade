<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One active thread (pending request or open conversation) per pair of
 * companies, in either direction. The contact form checks this first; the
 * index settles two requests sent at the same moment.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX conversations_one_active_per_pair
            ON conversations (LEAST(initiator_company_id, recipient_company_id), GREATEST(initiator_company_id, recipient_company_id))
            WHERE status IN ('pending', 'open')
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS conversations_one_active_per_pair');
    }
};
