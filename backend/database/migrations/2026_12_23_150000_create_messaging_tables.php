<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Show email and phone on the public profile (always shown for unclaimed profiles).
            $table->boolean('show_contact')->default(true);
        });

        // A thread between two companies. It starts as a contact request (pending)
        // and becomes a conversation once the recipient accepts.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('initiator_company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('recipient_company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('initiator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('purpose', 32);
            $table->string('subject', 150);
            $table->string('status', 16)->default('pending')->index();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            // Read markers per side (message ids, which unlike timestamps never tie):
            // a side has unread messages when the last message is newer than its marker.
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->unsignedBigInteger('initiator_read_id')->nullable();
            $table->unsignedBigInteger('recipient_read_id')->nullable();
            $table->timestamps();

            $table->index(['initiator_company_id', 'status']);
            $table->index(['recipient_company_id', 'status']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body')->nullable();
            $table->timestamps();
        });

        Schema::create('message_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('name');
            $table->string('mime', 128);
            $table->unsignedInteger('size');
            $table->timestamps();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reporter_company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('reported_company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('reason', 16);
            $table->text('details')->nullable();
            $table->string('status', 16)->default('open')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
        Schema::dropIfExists('message_attachments');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('show_contact'));
    }
};
