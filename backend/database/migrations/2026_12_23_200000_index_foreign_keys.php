<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL doesn't index foreign keys by itself. Without these, looking up a
 * user's companies (every signed-in request), a thread's messages, and every
 * cascading or nulling delete (users, companies, conversations) scans the
 * whole table.
 */
return new class extends Migration
{
    /** @var array<string, list<string|list<string>>> table => columns (a list is one composite index) */
    private const INDEXES = [
        'company_user' => ['user_id'],
        'companies' => ['verified_by'],
        'product_images' => [['product_id', 'position']],
        'company_claims' => ['company_id', 'user_id', 'reviewed_by'],
        'conversations' => ['initiator_user_id', 'responded_by'],
        // Messages of a thread in order; also the thread's latest message.
        'messages' => [['conversation_id', 'id'], 'company_id', 'user_id'],
        'message_attachments' => ['message_id'],
        'reports' => ['conversation_id', 'reported_company_id', 'reporter_company_id', 'reporter_user_id', 'reviewed_by'],
        'company_invitations' => ['invited_by'],
        'removal_requests' => ['company_id', 'reviewed_by'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $columns) {
                    $blueprint->index($columns);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $columns) {
                    $blueprint->dropIndex((array) $columns); // a string would be read as the index name
                }
            });
        }
    }
};
