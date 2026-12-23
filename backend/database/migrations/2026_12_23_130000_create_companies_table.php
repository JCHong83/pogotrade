<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            // The language the company writes in; other languages are translated from it.
            $table->string('source_locale', 5);
            // Translatable fields: {"en": "...", "ko": "..."}
            $table->jsonb('tagline')->nullable();
            $table->jsonb('description')->nullable();
            // {"ko": {"tagline": "machine", "description": "edited"}, ...}
            $table->jsonb('translation_status')->nullable();
            $table->char('country', 2)->index();
            $table->string('sector', 64)->index();
            $table->string('size', 16)->nullable();
            $table->unsignedSmallInteger('founded_year')->nullable();
            $table->string('website')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 64)->nullable();
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16)->default('member');
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('slug');
            $table->jsonb('name');
            $table->jsonb('description')->nullable();
            $table->jsonb('translation_status')->nullable();
            $table->string('sector', 64)->nullable()->index();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'slug']);
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Base path without size suffix: variants are "<path>-<size>.webp".
            $table->string('path');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('companies');
    }
};
