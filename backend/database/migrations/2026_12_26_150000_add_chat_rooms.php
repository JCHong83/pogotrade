<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chat rooms: a conversation between two companies holds titled rooms, each
 * with its own messages and read markers. Existing threads get one room named
 * after their subject. Messages can carry machine translations (Pro, both sides).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('translation_enabled')->default(false);
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->timestamp('last_message_at')->nullable();
            // Read markers per side, as message ids (see Conversation).
            $table->unsignedBigInteger('initiator_read_id')->nullable();
            $table->unsignedBigInteger('recipient_read_id')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'last_message_at']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('chat_room_id')->nullable()->after('conversation_id')->constrained()->cascadeOnDelete();
            // Language DeepL detected, once the message was translated.
            $table->string('source_locale', 8)->nullable()->after('body');
            $table->index(['chat_room_id', 'id']);
        });

        Schema::create('message_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 8);
            $table->text('body');
            $table->timestamps();

            $table->unique(['message_id', 'locale']);
        });

        // Characters machine-translated per company and month, against the plan's limit.
        Schema::create('chat_translation_usage', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7); // YYYY-MM
            $table->unsignedBigInteger('characters')->default(0);
            $table->primary(['company_id', 'month']);
        });

        // One room per existing thread, named after its subject, with its read markers.
        foreach (DB::table('conversations')->orderBy('id')->cursor() as $c) {
            $roomId = DB::table('chat_rooms')->insertGetId([
                'conversation_id' => $c->id,
                'title' => mb_substr($c->subject, 0, 100),
                'created_by' => $c->initiator_user_id,
                'last_message_id' => $c->last_message_id,
                'last_message_at' => $c->last_message_at,
                'initiator_read_id' => $c->initiator_read_id,
                'recipient_read_id' => $c->recipient_read_id,
                'created_at' => $c->created_at,
                'updated_at' => $c->updated_at,
            ]);
            DB::table('messages')->where('conversation_id', $c->id)->update(['chat_room_id' => $roomId]);
        }

        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('chat_room_id')->nullable(false)->change();
        });

        // Read state lives on the rooms now.
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['initiator_read_id', 'recipient_read_id']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->unsignedBigInteger('initiator_read_id')->nullable();
            $table->unsignedBigInteger('recipient_read_id')->nullable();
        });
        Schema::dropIfExists('chat_translation_usage');
        Schema::dropIfExists('message_translations');
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['chat_room_id', 'id']);
            $table->dropConstrainedForeignId('chat_room_id');
            $table->dropColumn('source_locale');
        });
        Schema::dropIfExists('chat_rooms');
    }
};
