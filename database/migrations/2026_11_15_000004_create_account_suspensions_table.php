<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_suspensions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // The key type of the models that log in: "int", "uuid" or "ulid".
            // The admins who suspend and lift are such models too.
            match (config('authentication.morph_key_type', 'int')) {
                'int' => [$table->morphs('authenticatable'), $table->nullableMorphs('suspended_by'), $table->nullableMorphs('lifted_by')],
                'uuid' => [$table->uuidMorphs('authenticatable'), $table->nullableUuidMorphs('suspended_by'), $table->nullableUuidMorphs('lifted_by')],
                'ulid' => [$table->ulidMorphs('authenticatable'), $table->nullableUlidMorphs('suspended_by'), $table->nullableUlidMorphs('lifted_by')],
            };
            $table->text('reason')->nullable();
            $table->timestamp('ends_at')->nullable()->index();
            $table->timestamp('lifted_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_suspensions');
    }
};
