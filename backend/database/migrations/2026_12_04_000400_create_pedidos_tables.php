<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pedidos de mercadería: catálogo del Banco, pedidos (distribuciones) y sus renglones. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('nutritional_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('food_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('nutritional_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('brand')->nullable();
            $table->string('unit');
            $table->decimal('weight_per_unit_kg', 8, 3)->nullable();
            $table->decimal('stock_quantity', 12, 2)->default(0);
            $table->decimal('low_stock_threshold', 12, 2)->default(0);
            $table->boolean('is_orderable')->default(true);
            $table->string('image_url')->nullable();
            // Valores nutricionales cada 100 g (energy-kcal_100g, proteins_100g, ...)
            $table->json('nutriments')->nullable();
            $table->timestamps();
        });

        Schema::create('distributions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('number')->unique();
            // pendiente|en_revision|aprobada|programada|en_preparacion|lista_para_retiro|distribuida|rechazada|cancelada
            $table->string('status')->default('pendiente');
            $table->date('request_date');
            $table->date('requested_distribution_date');
            $table->date('scheduled_distribution_date')->nullable();
            $table->date('actual_distribution_date')->nullable();
            $table->string('time_slot')->nullable();
            $table->string('pickup_type')->default('pickup');
            $table->boolean('is_urgent')->default(false);
            $table->text('urgency_reason')->nullable();
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('received_by_name')->nullable();
            $table->string('receipt_number')->nullable();
            $table->boolean('requested_by_organization')->default(true);
            $table->timestamps();
        });

        Schema::create('distribution_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('distribution_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity_requested', 10, 2);
            $table->decimal('quantity_approved', 10, 2)->nullable();
            $table->decimal('quantity_delivered', 10, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distribution_items');
        Schema::dropIfExists('distributions');
        Schema::dropIfExists('products');
        Schema::dropIfExists('food_categories');
    }
};
