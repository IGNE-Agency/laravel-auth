<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_codes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // The key type of the models that log in: "int", "uuid" or "ulid".
            match (config('authentication.morph_key_type', 'int')) {
                'int' => $table->morphs('authenticatable'),
                'uuid' => $table->uuidMorphs('authenticatable'),
                'ulid' => $table->ulidMorphs('authenticatable'),
            };
            $table->string('purpose', 16);
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_codes');
    }
};
