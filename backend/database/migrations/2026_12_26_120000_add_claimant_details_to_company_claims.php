<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_claims', function (Blueprint $table) {
            // Nullable: claims sent before these fields existed, and details blanked by retention.
            $table->string('first_name')->nullable()->after('message');
            $table->string('last_name')->nullable()->after('first_name');

            // Optional work address the team can send a confirmation link to.
            $table->string('company_email')->nullable()->after('last_name');
            $table->timestamp('company_email_sent_at')->nullable()->after('company_email');
            $table->timestamp('company_email_verified_at')->nullable()->after('company_email_sent_at');

            // "documents" claims: registry extract and identity document, on a private disk.
            $table->string('vat_number', 32)->nullable()->after('company_email_verified_at');
            $table->string('registration_number', 64)->nullable()->after('vat_number');
            $table->string('registration_document')->nullable()->after('registration_number');
            $table->string('id_document')->nullable()->after('registration_document');
        });
    }

    public function down(): void
    {
        Schema::table('company_claims', function (Blueprint $table) {
            $table->dropColumn([
                'first_name', 'last_name', 'company_email', 'company_email_sent_at', 'company_email_verified_at',
                'vat_number', 'registration_number', 'registration_document', 'id_document',
            ]);
        });
    }
};
