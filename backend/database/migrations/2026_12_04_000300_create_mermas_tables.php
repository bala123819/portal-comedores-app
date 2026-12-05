<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rescate de mermas: donantes, mermas publicadas, postulaciones de las organizaciones,
 * asignaciones y quién retira.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutritional_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique(); // cereales|frutas_verduras|lacteos|proteinas|aceites
            $table->string('name');
            $table->unsignedInteger('daily_recommended_grams')->nullable();
            $table->string('color')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            // Parte del cupo mensual que corresponde a este grupo (panel nutricional)
            $table->decimal('quota_share', 4, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('donors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('donor_branches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('donor_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('province')->nullable();
            $table->string('phone')->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->timestamps();
        });

        Schema::create('mermas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('donor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('donor_branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('merma_number')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status')->default('activa'); // activa|asignada|en_proceso|completada|cancelada|vencida|perdida
            $table->string('priority')->default('normal'); // baja|normal|alta|critica
            $table->boolean('is_urgent')->default(false);
            $table->timestamp('publication_date')->nullable();
            $table->timestamp('deadline')->nullable();
            $table->date('pickup_date')->nullable();
            $table->time('pickup_time_start')->nullable();
            $table->time('pickup_time_end')->nullable();
            $table->boolean('requires_refrigerated_transport')->default(false);
            $table->boolean('requires_loading_help')->default(false);
            $table->boolean('returnable_containers')->default(false);
            $table->boolean('requires_gel_coolers')->default(false);
            $table->json('special_requirements')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('contact_email')->nullable();
            $table->decimal('estimated_value', 12, 2)->nullable();
            // Distancia de referencia a la organización, en km
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('merma_products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('merma_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('nutritional_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category')->nullable(); // no_perecedero|fresco|congelado|enlatado|bebida
            $table->decimal('quantity', 10, 2);
            $table->string('unit'); // kg|litros|unidades|paquetes|cajas|docenas
            $table->decimal('weight_per_unit_kg', 8, 3)->nullable();
            $table->string('barcode')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('condition')->nullable(); // excellent|good|fair|poor
            $table->decimal('quantity_assigned', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('merma_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('merma_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('pendiente'); // pendiente|aprobada|rechazada|cancelada
            $table->text('message')->nullable();
            $table->boolean('can_pickup_immediately')->default(false);
            $table->string('preferred_pickup_time')->nullable();
            $table->boolean('requires_transport_help')->default(false);
            $table->timestamps();
        });

        Schema::create('merma_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('merma_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('application_id')->nullable()->constrained('merma_applications')->nullOnDelete();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('asignada'); // asignada|confirmada|en_camino|completada|cancelada|no_show
            $table->date('scheduled_pickup_date')->nullable();
            $table->time('scheduled_pickup_time_start')->nullable();
            $table->time('scheduled_pickup_time_end')->nullable();
            $table->string('picked_up_by_name')->nullable();
            $table->string('picked_up_by_dni')->nullable();
            $table->text('completion_notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('assignment_products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('assignment_id')->constrained('merma_assignments')->cascadeOnDelete();
            $table->foreignUuid('merma_product_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity_assigned', 10, 2);
            $table->decimal('quantity_received', 10, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('assignment_pickers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('assignment_id')->constrained('merma_assignments')->cascadeOnDelete();
            $table->foreignUuid('organization_contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('dni');
            $table->string('declared_via')->default('web'); // web|whatsapp
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_pickers');
        Schema::dropIfExists('assignment_products');
        Schema::dropIfExists('merma_assignments');
        Schema::dropIfExists('merma_applications');
        Schema::dropIfExists('merma_products');
        Schema::dropIfExists('mermas');
        Schema::dropIfExists('donor_branches');
        Schema::dropIfExists('donors');
        Schema::dropIfExists('nutritional_groups');
    }
};
