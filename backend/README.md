# Backend

## Requisitos

- PHP 8.2+ con `pdo_sqlite`, `mbstring`, `openssl`
- Composer 2

## Puesta en marcha

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed   # crea database/database.sqlite con datos de demostración
php artisan serve                  # http://127.0.0.1:8000/api
```

El seeder (`database/seeders/DatabaseSeeder.php`) crea un Banco, el comedor "Los Girasoles", su
usuario coordinador (`referente@ejemplo.test`, contraseña de prueba en la constante
`DEMO_PASSWORD`) y ejemplos de cada módulo. Todos los datos son ficticios.

Prueba rápida:

```bash
curl http://127.0.0.1:8000/api/health
```

## Convenciones

| Tema | Regla |
| --- | --- |
| Base | `/api`, JSON (`Accept: application/json`) |
| Sesión | `POST /api/auth/login` → `access_token` (Sanctum, 24 h). Después, `Authorization: Bearer <token>` |
| Envoltorio | `{ success, data, meta?, message?, errors?, error_code? }` |
| Paginación | `meta = { current_page, last_page, per_page, total }` (en avisos va anidada en `data`) |
| Idempotencia | Todo `POST` autenticado (salvo `/auth/*`) exige `Idempotency-Key`; un reintento con la misma clave devuelve la misma respuesta sin repetir la acción |
| Límites | 60 pedidos/min por usuario; 10/min en el login |
| Errores | 401 sin sesión · 404 ruta o recurso · 409 reglas de negocio con `error_code` · 422 validación con `errors` por campo · 429 límite |
| Organización | El portal nunca recibe el id de la organización: se toma del usuario autenticado |

## Estructura

```
app/
  Http/Controllers/Api/   sesión, sistema, avisos, nutrición, programas
  Http/Controllers/Org/   perfil, mermas, familias, contactos, interacciones, pedidos, lo recibido
  Http/Resources/         forma JSON de cada entidad
  Http/Middleware/        IdempotencyKey
  Models/                 29 modelos Eloquent (ids UUID)
  Support/SimplePdf.php   remito en PDF
database/migrations/      tablas por módulo (organización, familias, mermas, pedidos, comunicación, programas)
database/seeders/         datos de demostración
routes/api.php            todas las rutas
```

## Endpoints

| Módulo | Rutas |
| --- | --- |
| Sistema | `GET /health` · `GET /capabilities` |
| Sesión | `POST /auth/login` · `POST /auth/logout` · `POST /auth/refresh` · `GET /auth/me` · `PUT /auth/profile` · `PUT /auth/password` |
| Perfil | `GET/PUT /org/profile` · `GET /org/stats` · `PUT /org/address` · `GET /org/social-data` · `GET/PUT /org/logistics` · `GET /org/documents` · `GET /org/documents/{id}/download` · `GET /org/requirements` |
| Mermas | `GET /org/mermas/available` · `GET /org/mermas/{id}` · `GET/POST /org/applications` · `GET/DELETE /org/applications/{id}` · `GET /org/assignments` · `GET /org/assignments/{id}` · `POST /org/assignments/{id}/confirm\|start-transit\|complete\|cancel` |
| Quién retira | `GET /assignments/{id}/eligible-contacts` · `GET/POST /assignments/{id}/pickers` · `DELETE /pickers/{id}` |
| Familias | `GET /org/family-types` · `GET/POST /org/families` · `GET /org/families/demographics` · `GET /org/families/form-config` · `GET /org/families/members/search` · `GET/PUT/DELETE /org/families/{id}` · `GET/POST /org/families/{id}/members` · `PUT/DELETE /org/families/{id}/members/{member}` |
| Contactos | `GET/POST /org/contacts` · `PUT/DELETE /org/contacts/{id}` |
| Interacciones | `GET/POST /org/interactions` · `GET /org/interactions/summary` · `GET /org/interactions/{id}` |
| Pedidos | `GET /org/catalog` · `GET /org/quota` · `GET/POST /org/distributions` · `GET /org/distributions/{id}` · `POST /org/distributions/{id}/cancel` · `GET /org/distributions/{id}/receipt` |
| Lo recibido | `GET /org/received` · `GET /org/nutrition` |
| Nutrición | `GET /nutritional-groups` · `GET /nutrition/merma/{id}/summary` · `GET /unified-products/search` · `GET /unified-products/{id}` |
| Avisos | `GET/DELETE /notifications` · `GET /notifications/unread-count` · `POST /notifications/test` · `POST /notifications/read-all` · `POST /notifications/{id}/read` · `DELETE /notifications/{id}` · `POST /notifications/subscribe` · `POST /notifications/unsubscribe` |
| Programas | `GET /programs` · `GET /programs/{id}/trainings` · `GET /collection-sessions` · `PUT /collection-sessions/{id}/confirm` · `GET /organizations/{id}/collection-commitments` |

