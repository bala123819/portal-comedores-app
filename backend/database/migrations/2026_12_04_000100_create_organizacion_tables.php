<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant (Banco de Alimentos), zonas, organizaciones y su perfil:
 * logística, documentación, requisitos y padrón de contactos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('timezone')->default('America/Argentina/Buenos_Aires');
            $table->timestamps();
        });

        Schema::create('geographic_zones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->unsignedInteger('max_radius_km')->default(50);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('geographic_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('tax_id')->nullable();
            $table->string('organization_type')->default('comedor');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('total_beneficiaries')->nullable();
            $table->unsignedInteger('services_per_day')->nullable();
            $table->decimal('monthly_quota_kg', 10, 2)->default(0);
            $table->string('status')->default('aprobada');
            $table->string('pickup_preference')->default('pickup');
            $table->json('preferred_pickup_days')->nullable();
            $table->time('preferred_pickup_time_start')->nullable();
            $table->time('preferred_pickup_time_end')->nullable();
            $table->boolean('has_refrigeration')->default(false);
            $table->boolean('has_own_vehicle')->default(false);
            $table->decimal('vehicle_capacity_kg', 10, 2)->nullable();
            $table->unsignedInteger('compliance_score')->default(0);
            // Dirección: street, street_number, neighborhood, city, state, postal_code, latitude, longitude
            $table->json('address')->nullable();
            // Ficha social que releva el Banco (sólo lectura para la organización)
            $table->json('social_data')->nullable();
            $table->timestamps();
        });

        Schema::create('organization_logistics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('cold_capacity_m3', 8, 2)->nullable();
            $table->string('cold_capacity_type')->nullable(); // camara_frigorifica|freezer|heladera|ninguna
            $table->boolean('own_transport_capable')->default(false);
            $table->string('transport_vehicle_type')->nullable(); // camion|camioneta|moto|otro
            $table->text('transport_notes')->nullable();
            $table->string('operational_contact_name')->nullable();
            $table->string('operational_contact_phone')->nullable();
            $table->string('operational_contact_email')->nullable();
            $table->timestamps();
        });

        Schema::create('document_requirements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('document_type');
            $table->string('label');
            $table->boolean('is_required')->default(true);
            $table->boolean('has_expiration')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('scope')->default('global'); // global|type
            $table->string('organization_type')->nullable(); // si scope = type
            $table->timestamps();
        });

        Schema::create('organization_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('document_type');
            $table->string('document_name');
            $table->string('mime_type')->default('application/pdf');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('file_path')->nullable();
            $table->date('expires_at')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->timestamps();
        });

        Schema::create('organization_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('dni')->nullable();
            $table->boolean('is_primary')->default(false);
            // Autorizaciones para retirar: las otorga el Banco (scope_type, valid_from, valid_until)
            $table->json('authorizations')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'dni']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_contacts');
        Schema::dropIfExists('organization_documents');
        Schema::dropIfExists('document_requirements');
        Schema::dropIfExists('organization_logistics');
        Schema::dropIfExists('organizations');
        Schema::dropIfExists('geographic_zones');
        Schema::dropIfExists('tenants');
    }
};
