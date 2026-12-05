<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Padrón de familias que asiste cada organización. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('color')->nullable();
            $table->timestamps();
        });

        Schema::create('families', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('family_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source')->default('manual'); // manual|program_enrollment
            $table->boolean('is_direct')->default(false);
            $table->string('code')->unique();
            $table->string('name');
            $table->date('registration_date');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('status')->default('activa'); // activa|inactiva|suspendida
            $table->text('notes')->nullable();
            $table->text('special_needs_notes')->nullable();
            $table->string('housing_situation')->nullable();
            $table->string('employment_level')->nullable();
            $table->string('education_level')->nullable();
            // Cantidad de entregas registradas: si hay, la familia no se puede borrar
            $table->unsignedInteger('deliveries_count')->default(0);
            $table->timestamps();
        });

        Schema::create('family_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('family_id')->constrained()->cascadeOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('document_type')->nullable();
            $table->string('document_number')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender')->nullable();
            $table->string('relationship')->nullable();
            $table->boolean('is_head_of_household')->default(false);
            $table->boolean('is_pregnant')->default(false);
            $table->boolean('is_nursing_mother')->default(false);
            $table->boolean('is_diabetic')->default(false);
            $table->boolean('is_celiac')->default(false);
            $table->boolean('is_lactose_intolerant')->default(false);
            $table->boolean('has_disability')->default(false);
            $table->string('status')->default('activo');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_members');
        Schema::dropIfExists('families');
        Schema::dropIfExists('family_types');
    }
};
