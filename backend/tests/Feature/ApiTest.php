<?php

namespace Tests\Feature;

use App\Models\Distribution;
use App\Models\Family;
use App\Models\Merma;
use App\Models\MermaAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Recorre todos los endpoints que usa la app con los datos del seeder: formas de respuesta,
 * reglas de negocio y códigos de error.
 */
class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->postJson('/api/auth/login', [
            'email' => 'referente@ejemplo.test',
            'password' => DatabaseSeeder::DEMO_PASSWORD,
        ])->json('data.access_token');
    }

    private function api(string $method, string $uri, array $data = [], ?string $key = null): TestResponse
    {
        $headers = ['Authorization' => "Bearer {$this->token}", 'Accept' => 'application/json'];
        if ($method === 'POST') {
            $headers['Idempotency-Key'] = $key ?? (string) Str::uuid();
        }
        // Cada pedido resuelve el usuario desde su token, como en pedidos HTTP independientes
        $this->app['auth']->forgetGuards();

        return $this->json($method, "/api{$uri}", $data, $headers);
    }

    public function test_sistema_y_sesion(): void
    {
        $this->getJson('/api/health')->assertOk()->assertJsonPath('status', 'ok');
        $this->getJson('/api/auth/me')->assertUnauthorized()->assertJsonPath('success', false);

        $this->postJson('/api/auth/login', ['email' => 'referente@ejemplo.test', 'password' => 'otra'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Las credenciales proporcionadas son incorrectas.');
        $this->postJson('/api/auth/login', [])->assertUnprocessable()->assertJsonStructure(['errors' => ['email', 'password']]);

        $this->api('GET', '/auth/me')->assertOk()
            ->assertJsonPath('data.email', 'referente@ejemplo.test')
            ->assertJsonPath('data.tenant.name', 'Banco de Alimentos (demo)');
        $this->api('GET', '/capabilities')->assertOk()->assertJsonStructure(['data' => ['modules', 'permissions', 'rate_limits']]);

        $this->api('PUT', '/auth/profile', ['phone' => 'abc'])->assertUnprocessable();
        $this->api('PUT', '/auth/profile', ['first_name' => 'Marta Inés'])->assertOk()->assertJsonPath('data.full_name', 'Marta Inés Gómez');
        $this->api('PUT', '/auth/password', ['current_password' => 'mal', 'new_password' => 'nueva-clave-1', 'new_password_confirmation' => 'nueva-clave-1'])
            ->assertUnprocessable()->assertJsonPath('errors.current_password.0', 'La contraseña actual es incorrecta.');
        $this->api('PUT', '/auth/password', ['current_password' => DatabaseSeeder::DEMO_PASSWORD, 'new_password' => 'nueva-clave-1', 'new_password_confirmation' => 'otra-cosa'])
            ->assertUnprocessable();

        $refreshed = $this->api('POST', '/auth/refresh')->assertOk()->json('data.access_token');
        $this->assertNotEmpty($refreshed);
        $this->token = $refreshed;
        $this->assertDatabaseCount('personal_access_tokens', 1); // refresh revocó el anterior
        $this->api('POST', '/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->api('GET', '/auth/me')->assertUnauthorized();
    }

    public function test_idempotencia_y_rutas_inexistentes(): void
    {
        $this->json('POST', '/api/notifications/test', [], ['Authorization' => "Bearer {$this->token}"])
            ->assertStatus(400)->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');

        $key = (string) Str::uuid();
        $first = $this->api('POST', '/notifications/test', [], $key)->assertOk()->json('data.notification.id');
        $again = $this->api('POST', '/notifications/test', [], $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->json('data.notification.id');
        $this->assertSame($first, $again);

        $this->api('GET', '/org/families/no-es-uuid')->assertNotFound()->assertJsonPath('success', false);
        $this->api('GET', '/no-existe')->assertNotFound();
    }

    public function test_perfil_de_la_organizacion(): void
    {
        $this->api('GET', '/org/profile')->assertOk()
            ->assertJsonPath('data.organization.name', 'Comedor Los Girasoles')
            ->assertJsonPath('data.organization.preferred_pickup_time_start', '09:00:00')
            ->assertJsonPath('data.user.email', 'referente@ejemplo.test');

        $this->api('PUT', '/org/profile', ['name' => 'Otro nombre'])->assertUnprocessable()
            ->assertJsonPath('error_code', 'FIELD_NOT_EDITABLE')->assertJsonPath('details.fields.0', 'name');
        $this->api('PUT', '/org/profile', ['preferred_pickup_days' => ['Lunes']])->assertUnprocessable();
        $this->api('PUT', '/org/profile', ['preferred_pickup_time_start' => '10:00', 'preferred_pickup_time_end' => '09:00'])
            ->assertUnprocessable()->assertJsonStructure(['errors' => ['preferred_pickup_time_end']]);
        $this->api('PUT', '/org/profile', ['phone' => '+54 299 444 0000', 'preferred_pickup_days' => ['lunes', 'miercoles']])->assertOk()
            ->assertJsonPath('data.organization.preferred_pickup_days', ['lunes', 'miercoles']);

        $this->api('GET', '/org/stats')->assertOk()->assertJsonPath('data.disponibilidad.mermas_disponibles', 3);
        $this->api('PUT', '/org/address', ['street' => 'X'])->assertUnprocessable();
        $this->api('PUT', '/org/address', ['street' => 'Calle 12', 'street_number' => '345', 'city' => 'Neuquén', 'state' => 'Neuquén', 'latitude' => -38.95, 'longitude' => -68.06])
            ->assertOk()->assertJsonPath('data.zone_assigned', true)->assertJsonPath('data.address.latitude', '-38.95000000');

        $this->api('GET', '/org/social-data')->assertOk()->assertJsonPath('data.fields.founding_year', 2009);
        $this->api('GET', '/org/logistics')->assertOk()->assertJsonPath('data.cold_capacity_type', 'heladera');
        $this->api('PUT', '/org/logistics', ['cold_capacity_type' => 'nevera'])->assertUnprocessable();
        $this->api('PUT', '/org/logistics', ['own_transport_capable' => true, 'transport_vehicle_type' => 'camioneta'])->assertOk()
            ->assertJsonPath('data.transport_vehicle_type', 'camioneta');

        $docs = $this->api('GET', '/org/documents')->assertOk()->json('data');
        $this->assertCount(2, $docs);
        $estatuto = collect($docs)->firstWhere('document_type', 'estatuto');
        $habilitacion = collect($docs)->firstWhere('document_type', 'habilitacion');
        $this->api('GET', "/org/documents/{$estatuto['id']}/download")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->api('GET', "/org/documents/{$habilitacion['id']}/download")->assertNotFound()->assertJsonPath('error_code', 'DOCUMENT_NOT_FOUND');

        $reqs = collect($this->api('GET', '/org/requirements')->assertOk()->json('data'))->keyBy('document_type');
        $this->assertSame('verified', $reqs['estatuto']['status']);
        $this->assertSame('expired', $reqs['habilitacion']['status']);
        $this->assertSame('missing', $reqs['cuit']['status']);
    }

    public function test_mermas_postulaciones_y_retiros(): void
    {
        $available = $this->api('GET', '/org/mermas/available')->assertOk()->assertJsonPath('meta.total', 3)->json('data');
        $this->api('GET', '/org/mermas/available?urgent=true')->assertOk()->assertJsonPath('meta.total', 2);
        $this->api('GET', '/org/mermas/available?max_distance=5')->assertOk()->assertJsonPath('meta.total', 1);
        $frutas = collect($available)->firstWhere('merma_number', 'M-2026-0412');
        $this->assertEquals(85, $frutas['total_kg']);
        $this->api('GET', "/org/mermas/{$frutas['id']}")->assertOk()->assertJsonPath('data.products.0.nutritional_group', 'frutas_verduras');
        $this->api('GET', "/nutrition/merma/{$frutas['id']}/summary")->assertOk()->assertJsonPath('data.groups.0.code', 'frutas_verduras');

        // Postulación
        $app = $this->api('POST', '/org/applications', ['merma_id' => $frutas['id'], 'message' => 'Podemos ir mañana'])
            ->assertCreated()->assertJsonPath('data.status', 'pendiente')->json('data');
        $this->api('POST', '/org/applications', ['merma_id' => $frutas['id']])->assertUnprocessable();
        $this->api('GET', '/org/applications?status=pendiente')->assertOk()->assertJsonPath('meta.total', 2);
        $this->api('GET', "/org/applications/{$app['id']}")->assertOk();
        $this->api('DELETE', "/org/applications/{$app['id']}")->assertOk()->assertJsonPath('data.status', 'cancelada');
        $this->api('DELETE', "/org/applications/{$app['id']}")->assertUnprocessable();

        // Asignación: asignada → confirmada → en camino → completada
        $asg = MermaAssignment::where('status', 'asignada')->firstOrFail();
        $this->api('GET', '/org/assignments?status=pending')->assertOk()->assertJsonPath('meta.total', 1);
        $this->api('POST', "/org/assignments/{$asg->id}/start-transit")->assertUnprocessable();
        $this->api('POST', "/org/assignments/{$asg->id}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmada');
        $this->api('POST', "/org/assignments/{$asg->id}/start-transit")->assertOk()->assertJsonPath('data.status', 'en_camino');

        // Quién retira
        $this->api('GET', "/assignments/{$asg->id}/eligible-contacts")->assertOk()->assertJsonCount(3, 'data');
        $pickers = $this->api('GET', "/assignments/{$asg->id}/pickers")->assertOk()->json('data');
        $this->assertCount(1, $pickers);
        $this->api('POST', "/assignments/{$asg->id}/pickers", [])->assertUnprocessable();
        $nuevo = $this->api('POST', "/assignments/{$asg->id}/pickers", ['name' => 'Rosa Díaz', 'dni' => '33444555'])
            ->assertCreated()->assertJsonPath('data.is_unlisted', true)->json('data');
        $this->api('DELETE', "/pickers/{$nuevo['id']}")->assertOk();

        // Un contacto declarado para un retiro en curso no se puede borrar
        $this->api('DELETE', "/org/contacts/{$pickers[0]['organization_contact_id']}")->assertStatus(409)
            ->assertJsonPath('error_code', 'CONTACT_DECLARED_FOR_PICKUP');

        $this->api('POST', "/org/assignments/{$asg->id}/complete", [])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['picked_up_by_name', 'picked_up_by_dni']]);
        $this->api('POST', "/org/assignments/{$asg->id}/complete", ['picked_up_by_name' => 'Carlos Pérez', 'picked_up_by_dni' => '28123456'])
            ->assertOk()->assertJsonPath('data.status', 'completada')->assertJsonPath('data.products.0.quantity_received', 50);
        $this->api('POST', "/org/assignments/{$asg->id}/cancel")->assertUnprocessable();
    }

    public function test_familias(): void
    {
        $this->api('GET', '/org/families')->assertOk()->assertJsonPath('meta.total', 4)->assertJsonPath('meta.per_page', 25);
        $this->api('GET', '/org/families?source=all')->assertOk()->assertJsonPath('meta.total', 5);
        $this->api('GET', '/org/families?source=otra')->assertUnprocessable();
        $this->api('GET', '/org/families?search=benítez')->assertOk()->assertJsonPath('meta.total', 1);

        $demo = $this->api('GET', '/org/families/demographics')->assertOk()->json('data');
        $this->assertSame(5, $demo['total_families']);
        $this->assertSame(1, $demo['special_conditions']['pregnant_women']);

        $types = $this->api('GET', '/org/family-types')->assertOk()->json('data');
        $this->api('GET', '/org/families/form-config')->assertOk()->assertJsonPath('options.genders', null)
            ->assertJsonPath('data.options.genders.0', 'masculino');

        $this->api('GET', '/org/families/members/search')->assertUnprocessable();
        $this->api('GET', '/org/families/members/search?document_number=30.111.222')->assertOk()
            ->assertJsonPath('data.found', true)->assertJsonPath('data.member.family.name', 'Familia Rodríguez');

        // Alta: DNI repetido en la organización → 422 por integrante
        $this->api('POST', '/org/families', ['name' => 'Familia Nueva', 'family_type_id' => $types[0]['id'], 'members' => [
            ['first_name' => 'Juan', 'last_name' => 'Nuevo', 'document_number' => '30111222'],
        ]])->assertUnprocessable()->assertJsonStructure(['errors' => ['members.0.document_number']]);

        $family = $this->api('POST', '/org/families', ['name' => 'Familia Nueva', 'family_type_id' => $types[0]['id'], 'housing_situation' => 'alquilado', 'members' => [
            ['first_name' => 'Juan', 'last_name' => 'Nuevo', 'document_number' => '40111222', 'birth_date' => '1990-01-01', 'is_head_of_household' => true],
            ['first_name' => 'Pía', 'last_name' => 'Nuevo', 'birth_date' => '2020-06-01'],
        ]])->assertCreated()->assertJsonPath('data.total_members', 2)->assertJsonPath('data.head_of_household.full_name', 'Juan Nuevo')->json('data');

        $this->api('GET', "/org/families/{$family['id']}")->assertOk()->assertJsonPath('data.members.1.age_group', 'children_3_12');
        $this->api('PUT', "/org/families/{$family['id']}", ['status' => 'borrada'])->assertUnprocessable();
        $this->api('PUT', "/org/families/{$family['id']}", ['phone' => '299 111', 'notes' => ''])->assertOk()->assertJsonPath('data.phone', '299 111');

        $member = $this->api('POST', "/org/families/{$family['id']}/members", ['first_name' => 'Eva', 'last_name' => 'Nuevo', 'is_head_of_household' => true])
            ->assertCreated()->json('data');
        $this->api('GET', "/org/families/{$family['id']}")->assertJsonPath('data.head_of_household.id', $member['id']);
        $this->api('PUT', "/org/families/{$family['id']}/members/{$member['id']}", ['is_celiac' => true])->assertOk()
            ->assertJsonPath('data.has_special_conditions', true);
        $this->api('GET', "/org/families/{$family['id']}/members")->assertOk()->assertJsonCount(3, 'data');
        $this->api('DELETE', "/org/families/{$family['id']}/members/{$member['id']}")->assertOk();
        $this->api('DELETE', "/org/families/{$family['id']}")->assertOk();

        // Reglas del Banco
        $suspendida = Family::where('status', 'suspendida')->first();
        $programa = Family::where('source', 'program_enrollment')->first();
        $conEntregas = Family::where('deliveries_count', '>', 0)->first();
        $this->api('PUT', "/org/families/{$suspendida->id}", ['phone' => '1'])->assertStatus(409)->assertJsonPath('error_code', 'FAMILY_SUSPENDED_BY_BANK');
        $this->api('PUT', "/org/families/{$programa->id}", ['phone' => '1'])->assertStatus(409)->assertJsonPath('error_code', 'FAMILY_MANAGED_BY_BANK');
        $this->api('DELETE', "/org/families/{$conEntregas->id}")->assertStatus(409);
        $this->api('GET', '/org/families/'.Str::uuid())->assertNotFound()->assertJsonPath('error_code', 'FAMILY_NOT_FOUND');
    }

    public function test_contactos(): void
    {
        $contacts = collect($this->api('GET', '/org/contacts')->assertOk()->assertJsonCount(3, 'data')->json('data'));
        $autorizado = $contacts->firstWhere('pickup_authorized', true);

        $this->api('POST', '/org/contacts', [])->assertUnprocessable()->assertJsonPath('errors.name.0', 'El nombre es obligatorio.');
        $this->api('POST', '/org/contacts', ['name' => 'Otra', 'dni' => '22.111.222'])->assertUnprocessable()->assertJsonStructure(['errors' => ['dni']]);
        $nuevo = $this->api('POST', '/org/contacts', ['name' => 'Pedro Gil', 'dni' => '35.000.111', 'is_primary' => true])
            ->assertCreated()->assertJsonPath('data.dni', '35000111')->json('data');
        $this->assertCount(1, collect($this->api('GET', '/org/contacts')->json('data'))->where('is_primary', true));

        $this->api('PUT', "/org/contacts/{$autorizado['id']}", ['name' => 'Otro nombre'])->assertStatus(409)->assertJsonPath('error_code', 'CONTACT_IDENTITY_LOCKED');
        $this->api('PUT', "/org/contacts/{$autorizado['id']}", ['phone' => '299 000'])->assertOk();
        $this->api('PUT', "/org/contacts/{$nuevo['id']}", ['position' => 'Chofer'])->assertOk()->assertJsonPath('data.position', 'Chofer');
        $this->api('DELETE', "/org/contacts/{$nuevo['id']}")->assertOk();
        $this->api('DELETE', "/org/contacts/{$nuevo['id']}")->assertNotFound()->assertJsonPath('error_code', 'CONTACT_NOT_FOUND');
    }

    public function test_interacciones(): void
    {
        $this->api('GET', '/org/interactions')->assertOk()->assertJsonPath('meta.total', 4);
        $this->api('GET', '/org/interactions?type=reclamo')->assertOk()->assertJsonPath('meta.total', 1);
        $this->api('GET', '/org/interactions/summary')->assertOk()->assertJsonPath('data.pendientes', 2)->assertJsonPath('data.by_type.suceso.total', 1);
        $this->api('POST', '/org/interactions', ['interaction_type' => 'queja', 'title' => ''])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['interaction_type', 'title']]);
        $i = $this->api('POST', '/org/interactions', ['interaction_type' => 'consulta', 'title' => '  ¿Hay pañales?  '])
            ->assertCreated()->assertJsonPath('data.title', '¿Hay pañales?')->assertJsonPath('data.type_label', 'Consulta')->json('data');
        $this->api('GET', "/org/interactions/{$i['id']}")->assertOk()->assertJsonPath('data.created_by.name', 'Marta Gómez');
    }

    public function test_pedidos_de_mercaderia(): void
    {
        $catalog = collect($this->api('GET', '/org/catalog?per_page=50')->assertOk()->assertJsonPath('meta.total', 7)->json('data'));
        $this->api('GET', '/org/catalog?search=leche')->assertOk()->assertJsonPath('meta.total', 1);
        $atun = $catalog->firstWhere('name', 'Atún en lata 170 g');
        $this->assertSame('poco_stock', $atun['availability']);

        $quota = $this->api('GET', '/org/quota')->assertOk()->json('data');
        $this->assertEquals(198, $quota['monthly_quota_kg']);

        $this->api('GET', '/org/distributions')->assertOk()->assertJsonPath('meta.total', 6)->assertJsonMissingPath('data.0.items');
        $this->api('GET', '/org/distributions?status=abiertos')->assertOk()->assertJsonPath('meta.total', 2);

        $this->api('POST', '/org/distributions', ['requested_distribution_date' => now()->subDay()->toDateString(), 'items' => []])
            ->assertUnprocessable()->assertJsonStructure(['errors' => ['requested_distribution_date', 'items']]);
        $this->api('POST', '/org/distributions', ['requested_distribution_date' => now()->addDay()->toDateString(), 'items' => [
            ['product_id' => $atun['product_id'], 'quantity_requested' => 1], ['product_id' => $atun['product_id'], 'quantity_requested' => 2],
        ]])->assertUnprocessable();

        // Stock bajo y cupo superado no frenan el pedido: vienen como warnings
        $created = $this->api('POST', '/org/distributions', ['requested_distribution_date' => now()->addDays(2)->toDateString(), 'time_slot' => 'mañana', 'items' => [
            ['product_id' => $atun['product_id'], 'quantity_requested' => 100],
            ['product_id' => $catalog->firstWhere('name', 'Arroz largo fino 1 kg')['product_id'], 'quantity_requested' => 200],
        ]])->assertCreated()->assertJsonPath('data.status', 'pendiente')->assertJsonPath('data.can_cancel', true)
            ->assertJsonStructure(['data' => ['items'], 'warnings', 'quota']);
        $codes = collect($created->json('warnings'))->pluck('code');
        $this->assertTrue($codes->contains('STOCK_INSUFFICIENT'));
        $this->assertTrue($codes->contains('QUOTA_EXCEEDED'));
        $id = $created->json('data.id');

        // Tres esperando respuesta: el cuarto se rechaza
        $org = User::first()->organization;
        $org->distributions()->create(['number' => 'DIST-TEST-1', 'status' => 'en_revision', 'request_date' => now(), 'requested_distribution_date' => now()]);
        $this->api('POST', '/org/distributions', ['requested_distribution_date' => now()->addDay()->toDateString(), 'items' => [['product_id' => $atun['product_id'], 'quantity_requested' => 1]]])
            ->assertUnprocessable()->assertJsonPath('error_code', 'TOO_MANY_OPEN_REQUESTS');

        $this->api('GET', "/org/distributions/{$id}")->assertOk()->assertJsonCount(2, 'data.items');
        $this->api('POST', "/org/distributions/{$id}/cancel", [])->assertUnprocessable();
        $this->api('POST', "/org/distributions/{$id}/cancel", ['reason' => 'Nos equivocamos'])->assertOk()
            ->assertJsonPath('data.status', 'cancelada')->assertJsonPath('data.rejection_reason', 'Cancelado por la organización: Nos equivocamos');

        $lista = Distribution::where('status', 'lista_para_retiro')->first();
        $this->api('POST', "/org/distributions/{$lista->id}/cancel", ['reason' => 'x'])->assertStatus(409)->assertJsonPath('error_code', 'DISTRIBUTION_NOT_CANCELLABLE');
        $pdf = $this->api('GET', "/org/distributions/{$lista->id}/receipt")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->api('GET', "/org/distributions/{$id}/receipt")->assertUnprocessable();
    }

    public function test_lo_recibido_y_nutricion(): void
    {
        $r = $this->api('GET', '/org/received')->assertOk()->assertJsonStructure([
            'data' => ['summary' => ['period', 'total_count', 'total_kg', 'by_kind', 'by_month', 'last_received_date'], 'items'],
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
        ]);
        $this->assertSame(4, $r->json('data.summary.total_count')); // 3 pedidos entregados + 1 merma retirada
        $this->api('GET', '/org/received?kind=merma')->assertOk()->assertJsonPath('data.summary.total_count', 1)
            ->assertJsonPath('data.items.0.origin.tag', 'merma');
        $this->api('GET', '/org/received?from=2026-05-10&to=2026-05-01')->assertUnprocessable()->assertJsonStructure(['errors' => ['to']]);
        $this->api('GET', '/org/received?from=2024-01-01&to=2026-01-01')->assertUnprocessable();
        $this->api('GET', '/org/received?kind=otro')->assertUnprocessable();

        $n = $this->api('GET', '/org/nutrition')->assertOk()->json('data');
        $this->assertCount(5, $n['groups']);
        $this->assertEquals(198, $n['totals']['quota_kg']);
        $this->api('GET', '/org/nutrition?month=2026-13')->assertUnprocessable();

        $this->api('GET', '/nutritional-groups')->assertOk()->assertJsonCount(5, 'data');
        $leche = $this->api('GET', '/unified-products/search?q=leche')->assertOk()->assertJsonPath('data.0.nutritional_group.code', 'lacteos')->json('data.0');
        $this->api('GET', "/unified-products/{$leche['id']}")->assertOk()->assertJsonPath('data.default_unit', 'litros');
    }

    public function test_avisos(): void
    {
        $list = $this->api('GET', '/notifications')->assertOk()->assertJsonPath('data.meta.unread_count', 3)->json('data.data');
        $this->assertCount(4, $list);
        $this->api('GET', '/notifications?unread=true')->assertOk()->assertJsonPath('data.meta.total', 3);
        $this->api('GET', '/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 3);
        $this->api('POST', "/notifications/{$list[0]['id']}/read")->assertOk()->assertJsonPath('data.is_read', true);
        $this->api('POST', '/notifications/read-all')->assertOk()->assertJsonPath('data.marked_count', 2);
        $this->api('DELETE', "/notifications/{$list[1]['id']}")->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->api('POST', '/notifications/subscribe', ['endpoint' => 'https://push.example.test/abc', 'keys' => ['p256dh' => 'k', 'auth' => 'a']])
            ->assertCreated()->assertJsonStructure(['data' => ['subscription_id']]);
        $this->api('POST', '/notifications/unsubscribe', ['endpoint' => 'https://push.example.test/abc'])->assertOk();
        $this->api('DELETE', '/notifications')->assertOk()->assertJsonPath('data.deleted_count', 3);
    }

    public function test_programas_y_jornadas(): void
    {
        $programs = $this->api('GET', '/programs')->assertOk()->assertJsonPath('meta.total', 2)->json('data');
        $cocina = collect($programs)->firstWhere('name', 'Cocina saludable');
        $this->api('GET', "/programs/{$cocina['id']}/trainings")->assertOk()->assertJsonPath('meta.total', 1);

        $sessions = collect($this->api('GET', '/collection-sessions')->assertOk()->json('data'));
        $prog = $sessions->firstWhere('status', 'programada');
        $this->api('PUT', "/collection-sessions/{$prog['id']}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmada');
        $this->api('PUT', "/collection-sessions/{$prog['id']}/confirm")->assertUnprocessable();

        $orgId = User::first()->organization_id;
        $this->api('GET', "/organizations/{$orgId}/collection-commitments?year=".now()->year)->assertOk()->assertJsonStructure(['data' => ['scheduled', 'attended', 'no_show']]);
        $this->api('GET', '/organizations/'.Str::uuid().'/collection-commitments')->assertForbidden();

        $this->assertSame(3, Merma::where('status', 'activa')->count());
    }
}
