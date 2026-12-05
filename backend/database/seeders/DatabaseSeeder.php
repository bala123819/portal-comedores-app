<?php

namespace Database\Seeders;

use App\Models\AppNotification;
use App\Models\CollectionSession;
use App\Models\DocumentRequirement;
use App\Models\Donor;
use App\Models\DonorBranch;
use App\Models\FamilyType;
use App\Models\FoodCategory;
use App\Models\GeographicZone;
use App\Models\Interaction;
use App\Models\Merma;
use App\Models\NutritionalGroup;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Program;
use App\Models\Tenant;
use App\Models\User;
use App\Support\SimplePdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Datos de demostración: un Banco, un comedor con su usuario coordinador y ejemplos de cada
 * módulo. Todos los nombres, DNI y teléfonos son ficticios.
 *
 * Usuario de prueba: referente@ejemplo.test (contraseña de prueba en DEMO_PASSWORD).
 */
class DatabaseSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'comedor-demo-2026';

    public function run(): void
    {
        $tenant = Tenant::create(['name' => 'Banco de Alimentos (demo)', 'timezone' => 'America/Argentina/Buenos_Aires']);
        $zone = GeographicZone::create(['tenant_id' => $tenant->id, 'code' => 'NQN-OESTE', 'name' => 'Neuquén Oeste', 'max_radius_km' => 50]);

        // ─── Organización y usuario ─────────────────────────────────────────
        $org = Organization::create([
            'tenant_id' => $tenant->id,
            'geographic_zone_id' => $zone->id,
            'name' => 'Comedor Los Girasoles',
            'legal_name' => 'Asociación Civil Los Girasoles',
            'tax_id' => '30-00000000-0',
            'organization_type' => 'comedor',
            'email' => 'contacto@girasoles.test',
            'phone' => '+54 299 555 0101',
            'description' => 'Almuerzo de lunes a viernes para 40 chicos y merienda los sábados.',
            'total_beneficiaries' => 6,
            'services_per_day' => 1,
            'monthly_quota_kg' => 198,
            'pickup_preference' => 'pickup',
            'preferred_pickup_days' => ['martes', 'jueves'],
            'preferred_pickup_time_start' => '09:00:00',
            'preferred_pickup_time_end' => '12:00:00',
            'has_refrigeration' => true,
            'address' => [
                'street' => 'Calle 12', 'street_number' => '345', 'neighborhood' => 'Barrio San Martín',
                'city' => 'Neuquén', 'state' => 'Neuquén', 'postal_code' => '8300',
            ],
            'social_data' => ['fields' => [
                'fantasy_name' => 'Los Girasoles',
                'interviewed_by' => 'Equipo social del Banco',
                'founding_year' => 2009,
                'has_legal_status' => true,
                'legal_status_type' => 'Asociación civil',
                'delivers_viandas' => true,
                'viandas_notes' => 'Los viernes, para llevar',
                'generates_own_income' => false,
                'income_methods' => [],
                'water_source' => 'red_publica',
                'has_bathroom' => true,
                'cooking_sources' => ['gas_envasado'],
                'property_ownership' => 'comodato',
                'storage_methods' => ['estante', 'heladera', 'freezer'],
            ]],
        ]);

        $user = User::create([
            'tenant_id' => $tenant->id,
            'organization_id' => $org->id,
            'name' => 'Marta Gómez',
            'first_name' => 'Marta',
            'last_name' => 'Gómez',
            'email' => 'referente@ejemplo.test',
            'password' => self::DEMO_PASSWORD,
            'phone' => '+54 299 555 0101',
            'roles' => ['organization_coordinator'],
            'permissions' => ['mermas.edit_own'],
        ]);

        $org->logistics()->create([
            'cold_capacity_m3' => 0.6,
            'cold_capacity_type' => 'heladera',
            'own_transport_capable' => false,
            'transport_notes' => 'Retiramos en el auto de una voluntaria.',
            'operational_contact_name' => 'Marta Gómez',
            'operational_contact_phone' => '+54 299 555 0101',
        ]);

        // ─── Documentación ──────────────────────────────────────────────────
        Storage::disk('local')->put('documents/estatuto-demo.pdf', SimplePdf::fromLines(['Estatuto (documento de prueba)']));
        $org->documents()->create(['document_type' => 'estatuto', 'document_name' => 'Estatuto 2024', 'file_size' => 248312, 'file_path' => 'documents/estatuto-demo.pdf', 'expires_at' => '2027-12-31', 'is_verified' => true]);
        $org->documents()->create(['document_type' => 'habilitacion', 'document_name' => 'Habilitación municipal', 'file_size' => 91204, 'expires_at' => '2026-06-30', 'is_verified' => false]);
        foreach ([
            ['personeria_juridica', 'Personería Jurídica', true, false, 1, 'global'],
            ['cuit', 'Constancia CUIT/CUIL', true, false, 2, 'global'],
            ['estatuto', 'Estatuto', false, true, 5, 'global'],
            ['habilitacion', 'Habilitación Municipal', true, true, 10, 'type'],
        ] as [$type, $label, $required, $expires, $order, $scope]) {
            DocumentRequirement::create([
                'tenant_id' => $tenant->id, 'document_type' => $type, 'label' => $label, 'is_required' => $required,
                'has_expiration' => $expires, 'sort_order' => $order, 'scope' => $scope,
                'organization_type' => $scope === 'type' ? 'comedor' : null,
            ]);
        }

        // ─── Contactos ──────────────────────────────────────────────────────
        $org->contacts()->create(['name' => 'Marta Gómez', 'position' => 'Referente', 'phone' => '221 555-0101', 'email' => 'marta@girasoles.test', 'dni' => '22111222', 'is_primary' => true, 'authorizations' => []]);
        $carlos = $org->contacts()->create(['name' => 'Carlos Pérez', 'position' => 'Voluntario', 'phone' => '221 555-0102', 'dni' => '28123456', 'authorizations' => [['scope_type' => 'all', 'valid_from' => null, 'valid_until' => null]]]);
        $org->contacts()->create(['name' => 'Lucía Fernández', 'position' => 'Cocinera', 'authorizations' => []]);

        // ─── Grupos nutricionales y catálogo ────────────────────────────────
        $groups = collect([
            ['cereales', 'Cereales y legumbres', 300, '#F9A91F', 1, 0.30],
            ['frutas_verduras', 'Frutas y verduras', 400, '#34B277', 2, 0.35],
            ['lacteos', 'Lácteos', 500, '#2B8CEE', 3, 0.12],
            ['proteinas', 'Carnes y huevos', 130, '#D74242', 4, 0.15],
            ['aceites', 'Aceites y grasas', 30, '#2A6F4F', 5, 0.08],
        ])->mapWithKeys(fn ($g) => [$g[0] => NutritionalGroup::create([
            'code' => $g[0], 'name' => $g[1], 'daily_recommended_grams' => $g[2], 'color' => $g[3], 'display_order' => $g[4], 'quota_share' => $g[5],
        ])]);

        $cats = collect([
            'aceites' => ['Aceites vegetales', 'aceites'],
            'cereales' => ['Cereales', 'cereales'],
            'lacteos' => ['Lácteos', 'lacteos'],
            'legumbres' => ['Legumbres', 'cereales'],
            'frutas_verduras' => ['Frutas y verduras', 'frutas_verduras'],
        ])->map(fn ($c) => FoodCategory::create(['name' => $c[0], 'nutritional_group_id' => $groups[$c[1]]->id]));

        $product = fn (string $name, string $unit, float $kg, ?string $cat, ?string $group, float $stock, array $nutriments = []) => Product::create([
            'tenant_id' => $tenant->id, 'name' => $name, 'unit' => $unit, 'weight_per_unit_kg' => $kg,
            'food_category_id' => $cat ? $cats[$cat]->id : null, 'nutritional_group_id' => $group ? $groups[$group]->id : null,
            'stock_quantity' => $stock, 'low_stock_threshold' => 30, 'nutriments' => $nutriments ?: null,
        ]);
        $aceite = $product('Aceite de girasol 900 ml', 'unidades', 0.83, 'aceites', null, 200, ['energy-kcal_100g' => 884, 'fat_100g' => 100]);
        $arroz = $product('Arroz largo fino 1 kg', 'paquetes', 1, 'cereales', null, 500, ['energy-kcal_100g' => 360, 'proteins_100g' => 7, 'carbohydrates_100g' => 79]);
        $atun = $product('Atún en lata 170 g', 'unidades', 0.17, null, 'proteinas', 20, ['energy-kcal_100g' => 116, 'proteins_100g' => 26]);
        $fideos = $product('Fideos guiseros 500 g', 'paquetes', 0.5, 'cereales', null, 400);
        $leche = $product('Leche entera 1 L', 'litros', 1.03, 'lacteos', 'lacteos', 300, ['energy-kcal_100g' => 61, 'proteins_100g' => 3.2]);
        $lentejas = $product('Lentejas 400 g', 'paquetes', 0.4, 'legumbres', null, 150);
        $pure = $product('Puré de tomate 520 g', 'unidades', 0.52, 'frutas_verduras', null, 25);

        // ─── Pedidos de mercadería ──────────────────────────────────────────
        $dist = function (string $number, string $status, int $requestedAgo, int $pickupIn, array $items, array $extra = []) use ($org) {
            $d = $org->distributions()->create([
                'number' => $number, 'status' => $status,
                'request_date' => now()->subDays($requestedAgo)->toDateString(),
                'requested_distribution_date' => now()->addDays($pickupIn)->toDateString(),
            ] + $extra);
            foreach ($items as [$p, $req, $appr, $deliv]) {
                $d->items()->create(['product_id' => $p->id, 'quantity_requested' => $req, 'quantity_approved' => $appr, 'quantity_delivered' => $deliv]);
            }
            $d->forceFill(['created_at' => now()->subDays($requestedAgo)])->save();

            return $d;
        };
        $delivered = fn (int $daysAgo, string $receivedBy) => [
            'scheduled_distribution_date' => now()->subDays($daysAgo)->toDateString(),
            'actual_distribution_date' => now()->subDays($daysAgo)->toDateString(),
            'received_by_name' => $receivedBy,
        ];
        $dist('DIST-2026-00036', 'distribuida', 70, -66, [[$fideos, 20, 20, 20], [$atun, 24, 24, 24]], $delivered(66, 'Marta Gómez') + ['receipt_number' => 'REC-DIST-2026-00036']);
        $dist('DIST-2026-00041', 'distribuida', 40, -37, [[$arroz, 12, 12, 12], [$leche, 10, 10, 10], [$aceite, 4, 4, 4], [$lentejas, 10, 10, 10]], $delivered(37, 'Carlos Pérez') + ['receipt_number' => 'REC-DIST-2026-00041', 'time_slot' => 'mañana']);
        $dist('DIST-2026-00045', 'rechazada', 15, -13, [[$aceite, 50, null, null]], ['rejection_reason' => 'No tenemos stock de aceite este mes']);
        $dist('DIST-2026-00047', 'distribuida', 10, -8, [[$leche, 12, 12, 12], [$arroz, 10, 10, 10], [$atun, 12, 12, 12]], $delivered(8, 'Marta Gómez') + ['receipt_number' => 'REC-DIST-2026-00047', 'notes' => 'Entrega de ejemplo']);
        $dist('DIST-2026-00052', 'lista_para_retiro', 3, 1, [[$fideos, 8, 6, null], [$lentejas, 8, 8, null]], ['scheduled_distribution_date' => now()->addDay()->toDateString(), 'receipt_number' => 'REC-DIST-2026-00052', 'time_slot' => 'tarde', 'notes' => 'Se sumaron familias nuevas']);
        $dist('DIST-2026-00053', 'pendiente', 0, 2, [[$arroz, 4, null, null], [$leche, 6, null, null]], ['time_slot' => 'mañana', 'notes' => 'Pedido semanal']);

        // ─── Familias ───────────────────────────────────────────────────────
        $types = collect([
            ['familia_funcional', 'Composición Familiar', null, '#4CAF50'],
            ['madre_sola_con_hijos', 'Madre sola con hijos', 'Hogar monoparental liderado por madre', '#E91E63'],
            ['adultos_mayores', 'Adultos mayores (65+)', null, '#795548'],
            ['persona_sola', 'Persona sola', null, '#607D8B'],
        ])->mapWithKeys(fn ($t) => [$t[0] => FamilyType::create(['tenant_id' => $tenant->id, 'code' => $t[0], 'name' => $t[1], 'description' => $t[2], 'color' => $t[3]])]);

        $family = function (string $code, string $name, string $type, int $regAgo, array $members, array $extra = []) use ($org, $types) {
            $f = $org->families()->create([
                'code' => $code, 'name' => $name, 'family_type_id' => $types[$type]->id,
                'registration_date' => now()->subDays($regAgo)->toDateString(),
            ] + $extra);
            foreach ($members as $m) {
                $f->members()->create($m + ['document_type' => isset($m['document_number']) ? 'dni' : null]);
            }
        };
        $family('FAM-2026-0029', 'Familia Rodríguez', 'familia_funcional', 120, [
            ['first_name' => 'Ana', 'last_name' => 'Rodríguez', 'document_number' => '30111222', 'birth_date' => '1988-03-12', 'gender' => 'femenino', 'relationship' => 'jefe_hogar', 'is_head_of_household' => true],
            ['first_name' => 'Tomás', 'last_name' => 'Rodríguez', 'birth_date' => '2016-07-02', 'gender' => 'masculino', 'relationship' => 'hijo', 'is_celiac' => true],
            ['first_name' => 'Sofía', 'last_name' => 'Rodríguez', 'birth_date' => '2025-01-20', 'gender' => 'femenino', 'relationship' => 'hijo'],
        ], ['phone' => '+54 299 555 0301', 'housing_situation' => 'alquilado', 'deliveries_count' => 4]);
        $family('FAM-2026-0030', 'Familia Benítez', 'madre_sola_con_hijos', 60, [
            ['first_name' => 'Carla', 'last_name' => 'Benítez', 'birth_date' => '1990-11-22', 'gender' => 'femenino', 'relationship' => 'jefe_hogar', 'is_head_of_household' => true, 'is_pregnant' => true],
            ['first_name' => 'Lucas', 'last_name' => 'Benítez', 'birth_date' => '2010-05-10', 'gender' => 'masculino', 'relationship' => 'hijo'],
        ], ['housing_situation' => 'propietario', 'deliveries_count' => 2]);
        $family('FAM-2026-0031', 'Jorge Paz', 'adultos_mayores', 30, [
            ['first_name' => 'Jorge', 'last_name' => 'Paz', 'birth_date' => '1955-01-30', 'gender' => 'masculino', 'relationship' => 'jefe_hogar', 'is_head_of_household' => true, 'is_diabetic' => true],
        ], ['housing_situation' => 'prestado']);
        $family('FAM-2026-0032', 'Familia Suárez', 'persona_sola', 200, [
            ['first_name' => 'Raúl', 'last_name' => 'Suárez', 'document_number' => '25333444', 'birth_date' => '1975-05-05', 'gender' => 'masculino', 'relationship' => 'jefe_hogar', 'is_head_of_household' => true],
        ], ['status' => 'suspendida', 'housing_situation' => 'tomado']);
        $family('FAM-2026-0033', 'Familia Méndez (programa)', 'persona_sola', 60, [
            ['first_name' => 'Elena', 'last_name' => 'Méndez', 'document_number' => '28777888', 'birth_date' => '1980-11-11', 'gender' => 'femenino', 'relationship' => 'jefe_hogar', 'is_head_of_household' => true],
        ], ['source' => 'program_enrollment']);

        // ─── Mermas ─────────────────────────────────────────────────────────
        $super = Donor::create(['tenant_id' => $tenant->id, 'name' => 'Supermercados del Sur']);
        $lacteos = Donor::create(['tenant_id' => $tenant->id, 'name' => 'Lácteos La Pampa']);
        $norte = Donor::create(['tenant_id' => $tenant->id, 'name' => 'Distribuidora Norte']);
        $branch = fn (Donor $d, string $name, string $address, string $city) => $d->hasMany(DonorBranch::class)
            ->create(['name' => $name, 'address' => $address, 'city' => $city, 'province' => 'Neuquén']);
        $centro = $branch($super, 'Sucursal Centro', 'Av. Argentina 1200', 'Neuquén');
        $planta = $branch($lacteos, 'Planta Centenario', 'Ruta 7 km 12', 'Centenario');
        $deposito = $branch($norte, 'Depósito Parque Industrial', 'Calle 5 Nº 300', 'Neuquén');
        $plottier = $branch($super, 'Sucursal Plottier', 'Av. San Martín 400', 'Plottier');

        $merma = function (string $number, string $title, Donor $donor, $branch, array $attrs, array $products) use ($tenant, $groups) {
            $m = Merma::create(['tenant_id' => $tenant->id, 'merma_number' => $number, 'title' => $title, 'donor_id' => $donor->id, 'donor_branch_id' => $branch->id] + $attrs);
            foreach ($products as $p) {
                $group = $p['group'] ?? null;
                unset($p['group']);
                $m->products()->create($p + ['nutritional_group_id' => $group ? $groups[$group]->id : null]);
            }

            return $m;
        };
        $merma('M-2026-0412', 'Frutas y verduras del día', $super, $centro, [
            'description' => 'Excedente de verdulería. Buen estado, consumir en 2 días.', 'priority' => 'alta', 'is_urgent' => true,
            'publication_date' => now()->startOfDay()->addHours(8), 'deadline' => now()->addDay()->setTime(18, 0),
            'pickup_date' => now()->addDay()->toDateString(), 'pickup_time_start' => '09:00', 'pickup_time_end' => '12:00',
            'requires_loading_help' => true, 'returnable_containers' => true, 'special_requirements' => ['Llevar cajones'],
            'contact_name' => 'Encargado de depósito', 'contact_phone' => '299 555-0200', 'distance_km' => 3.4,
        ], [
            ['name' => 'Manzanas', 'quantity' => 30, 'unit' => 'kg', 'category' => 'fresco', 'group' => 'frutas_verduras', 'condition' => 'good', 'expiry_date' => now()->addDays(3)->toDateString()],
            ['name' => 'Zanahorias', 'quantity' => 25, 'unit' => 'kg', 'category' => 'fresco', 'group' => 'frutas_verduras', 'condition' => 'good', 'expiry_date' => now()->addDays(5)->toDateString()],
            ['name' => 'Papas', 'quantity' => 30, 'unit' => 'kg', 'category' => 'fresco', 'group' => 'frutas_verduras', 'condition' => 'fair', 'expiry_date' => now()->addDays(10)->toDateString()],
        ]);
        $merma('M-2026-0413', 'Lácteos próximos a vencer', $lacteos, $planta, [
            'description' => 'Yogures y leche larga vida.', 'priority' => 'critica', 'is_urgent' => true,
            'publication_date' => now()->startOfDay()->addHours(7), 'deadline' => now()->setTime(20, 0),
            'pickup_date' => now()->toDateString(), 'pickup_time_start' => '14:00', 'pickup_time_end' => '18:00',
            'requires_refrigerated_transport' => true, 'requires_gel_coolers' => true, 'distance_km' => 6.1,
        ], [
            ['name' => 'Leche larga vida', 'quantity' => 24, 'unit' => 'litros', 'category' => 'no_perecedero', 'group' => 'lacteos', 'weight_per_unit_kg' => 1.03, 'expiry_date' => now()->addDays(4)->toDateString()],
            ['name' => 'Yogur bebible', 'quantity' => 40, 'unit' => 'unidades', 'category' => 'fresco', 'group' => 'lacteos', 'weight_per_unit_kg' => 0.2, 'expiry_date' => now()->addDay()->toDateString()],
        ]);
        $almacen = $merma('M-2026-0414', 'Almacén: arroz y fideos', $norte, $deposito, [
            'priority' => 'normal', 'publication_date' => now()->subDay(),
            'pickup_date' => now()->addDays(3)->toDateString(), 'pickup_time_start' => '10:00', 'pickup_time_end' => '16:00', 'distance_km' => 8.9,
        ], [
            ['name' => 'Arroz largo fino', 'quantity' => 40, 'unit' => 'paquetes', 'category' => 'no_perecedero', 'group' => 'cereales', 'weight_per_unit_kg' => 1],
            ['name' => 'Fideos secos', 'quantity' => 60, 'unit' => 'paquetes', 'category' => 'no_perecedero', 'group' => 'cereales', 'weight_per_unit_kg' => 0.5],
            ['name' => 'Lentejas', 'quantity' => 20, 'unit' => 'kg', 'category' => 'no_perecedero', 'group' => 'proteinas'],
        ]);
        $pollo = $merma('M-2026-0409', 'Pollo congelado', $super, $plottier, [
            'status' => 'asignada', 'priority' => 'alta', 'publication_date' => now()->subDays(2), 'deadline' => now()->addDays(2)->setTime(12, 0),
            'pickup_date' => now()->addDays(2)->toDateString(), 'pickup_time_start' => '08:00', 'pickup_time_end' => '10:00',
            'requires_refrigerated_transport' => true,
        ], [
            ['name' => 'Pata muslo de pollo', 'quantity' => 50, 'unit' => 'kg', 'category' => 'congelado', 'group' => 'proteinas', 'expiry_date' => now()->addDays(30)->toDateString(), 'quantity_assigned' => 50],
        ]);
        $tomates = $merma('M-2026-0398', 'Tomates y cebollas', $super, $centro, [
            'status' => 'completada', 'publication_date' => now()->subDays(8), 'pickup_date' => now()->subDays(6)->toDateString(),
        ], [
            ['name' => 'Tomates', 'quantity' => 30, 'unit' => 'kg', 'category' => 'fresco', 'quantity_assigned' => 30],
        ]);

        $approved = $org->applications()->create(['merma_id' => $pollo->id, 'status' => 'aprobada', 'message' => 'Tenemos freezer para conservarlo.']);
        $org->applications()->create(['merma_id' => $almacen->id, 'status' => 'pendiente', 'can_pickup_immediately' => true]);

        $asg = $org->assignments()->create([
            'merma_id' => $pollo->id, 'application_id' => $approved->id, 'status' => 'asignada',
            'scheduled_pickup_date' => now()->addDays(2)->toDateString(), 'scheduled_pickup_time_start' => '08:00', 'scheduled_pickup_time_end' => '10:00',
        ]);
        $asg->products()->create(['merma_product_id' => $pollo->products->first()->id, 'quantity_assigned' => 50]);
        $asg->pickers()->create(['organization_contact_id' => $carlos->id, 'name' => $carlos->name, 'dni' => $carlos->dni]);

        $done = $org->assignments()->create([
            'merma_id' => $tomates->id, 'status' => 'completada',
            'scheduled_pickup_date' => now()->subDays(6)->toDateString(), 'scheduled_pickup_time_start' => '09:00', 'scheduled_pickup_time_end' => '11:00',
            'picked_up_by_name' => 'Carlos Pérez', 'picked_up_by_dni' => '28123456', 'completed_at' => now()->subDays(6)->setTime(10, 15),
        ]);
        $done->products()->create(['merma_product_id' => $tomates->products->first()->id, 'quantity_assigned' => 30, 'quantity_received' => 30]);

        // ─── Avisos e interacciones ─────────────────────────────────────────
        foreach ([
            ['pedido_actualizado', 'Tu pedido está listo para retirar', 'El pedido DIST-2026-00052 ya se puede ir a buscar.', 0, null],
            ['merma_nueva', 'Nuevos alimentos disponibles', 'Lácteos próximos a vencer — retiro hoy de 14 a 18 h.', 0, null],
            ['sistema', 'Actualizamos las familias', 'La cuota mensual se recalculó con las familias cargadas.', 1, null],
            ['sistema', 'Notificación de Prueba', '¡Las notificaciones están funcionando correctamente!', 6, now()->subDays(6)],
        ] as [$type, $title, $body, $ago, $read]) {
            $n = AppNotification::create(['user_id' => $user->id, 'type' => $type, 'title' => $title, 'body' => $body, 'action_url' => '/notifications', 'read_at' => $read, 'data' => []]);
            $n->forceFill(['created_at' => now()->subDays($ago)])->save();
        }

        foreach ([
            ['suceso', 'Se cortó la luz en el comedor', 'Perdimos parte de la mercadería fresca.', 'pendiente', 0],
            ['solicitud', 'Necesitamos leche', 'Para 40 chicos, esta semana.', 'pendiente', 2],
            ['consulta', '¿Podemos cambiar el día de retiro?', 'Los martes no tenemos quién maneje la camioneta.', 'atendida', 6],
            ['reclamo', 'La entrega llegó incompleta', 'Faltaron 2 cajas de fideos del pedido del jueves.', 'atendida', 13],
        ] as [$type, $title, $notes, $status, $ago]) {
            $i = Interaction::create([
                'organization_id' => $org->id, 'created_by' => $user->id, 'interaction_type' => $type, 'title' => $title, 'notes' => $notes,
                'status' => $status, 'attended_at' => $status === 'atendida' ? now()->subDays($ago - 1) : null,
            ]);
            $i->forceFill(['created_at' => now()->subDays($ago)])->save();
        }

        // ─── Programas y jornadas ───────────────────────────────────────────
        $recoleccion = Program::create(['tenant_id' => $tenant->id, 'name' => 'Recolección en supermercados', 'program_type' => 'recoleccion', 'frequency' => 'mensual']);
        $cocina = Program::create(['tenant_id' => $tenant->id, 'name' => 'Cocina saludable', 'program_type' => 'evento', 'frequency' => 'unico']);
        $cocina->trainings()->create([
            'title' => 'Manipulación segura de alimentos', 'scheduled_at' => now()->addDays(14)->setTime(10, 0),
            'duration_minutes' => 120, 'location' => 'Sede del Banco de Alimentos', 'facilitator_name' => 'Equipo de nutrición',
        ]);
        CollectionSession::create(['program_id' => $recoleccion->id, 'organization_id' => $org->id, 'session_date' => now()->addDays(9)->toDateString(), 'status' => 'programada', 'volunteers_count' => 6]);
        CollectionSession::create(['program_id' => $recoleccion->id, 'organization_id' => $org->id, 'session_date' => now()->subDays(25)->toDateString(), 'status' => 'realizada', 'volunteers_count' => 5, 'total_kg' => 320]);
    }
}
