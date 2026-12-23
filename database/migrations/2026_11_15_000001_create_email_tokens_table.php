<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // The key type of the models that log in: "int", "uuid" or "ulid".
            match (config('authentication.morph_key_type', 'int')) {
                'int' => $table->morphs('authenticatable'),
                'uuid' => $table->uuidMorphs('authenticatable'),
                'ulid' => $table->ulidMorphs('authenticatable'),
            };
            $table->string('purpose', 32);
            $table->char('code_hash', 64)->nullable();
            $table->char('token_hash', 64)->nullable()->unique();
            // The HMAC of the secret of the device that asked for a magic link.
            $table->char('device_hash', 64)->nullable();
            $table->string('email')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('two_factor_changed_at')->nullable();
            $table->timestamps();

            $table->index(['authenticatable_type', 'authenticatable_id', 'purpose', 'consumed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_tokens');
    }
};
