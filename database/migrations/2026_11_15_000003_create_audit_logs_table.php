<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->timestamp('occurred_at')->index();
            $table->string('event')->index();
            // The key type of the models that log in: "int", "uuid" or "ulid".
            match (config('authentication.morph_key_type', 'int')) {
                'int' => $table->nullableMorphs('actor'),
                'uuid' => $table->nullableUuidMorphs('actor'),
                'ulid' => $table->nullableUlidMorphs('actor'),
            };
            match (config('authentication.morph_key_type', 'int')) {
                'int' => $table->nullableMorphs('subject'),
                'uuid' => $table->nullableUuidMorphs('subject'),
                'ulid' => $table->nullableUlidMorphs('subject'),
            };
            $table->string('guard')->nullable();
            $table->string('channel')->nullable();
            $table->json('auth_methods')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->char('credential_hash', 64)->nullable();
            $table->string('request_id')->nullable();
            $table->json('metadata')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
