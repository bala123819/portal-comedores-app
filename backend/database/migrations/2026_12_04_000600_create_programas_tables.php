<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Programas del Banco, capacitaciones, jornadas de recolección y claves de idempotencia. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->text('description')->nullable();
            $table->string('program_type')->nullable(); // recurrente|por_demanda|evento|recoleccion
            $table->string('frequency')->nullable(); // semanal|quincenal|mensual|unico
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trainings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamp('scheduled_at');
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('location')->nullable();
            $table->string('facilitator_name')->nullable();
            $table->string('status')->default('programada');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('collection_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->date('session_date');
            $table->string('status')->default('programada'); // programada|confirmada|realizada|ausente
            $table->decimal('total_kg', 10, 2)->nullable();
            $table->unsignedInteger('volunteers_count')->nullable();
            $table->decimal('hours_total', 6, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Respuestas guardadas por Idempotency-Key: un reintento devuelve lo mismo sin repetir la acción
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->string('user_id')->nullable();
            $table->string('method', 10);
            $table->string('path');
            $table->unsignedSmallInteger('status');
            $table->longText('response');
            $table->timestamps();
            $table->unique(['key', 'user_id', 'method', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('collection_sessions');
        Schema::dropIfExists('trainings');
        Schema::dropIfExists('programs');
    }
};
