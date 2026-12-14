# Mesa de Ayuda (HelpDesk) y Gestion de Tickets TI con SLA e identificacion por codigo QR

Sistema para gestionar activos TI, tickets de soporte, niveles de servicio (SLA),
comentarios de seguimiento y identificacion de activos mediante codigo QR para ESPEU.

## Requisitos previos

- PHP 8.1 o superior con `ext-mongodb`.
- Composer 2.
- MongoDB accesible desde la aplicacion.

## Instalacion

```bash
cp .env.example .env
composer install
composer start
```

La aplicacion queda disponible en `http://localhost:8000`. El enrutador del
servidor de desarrollo expone las páginas de `public/` y los endpoints de
`api/` sin publicar el resto del código del proyecto.

Configura `MONGODB_URI`, `MONGODB_DB` y un `JWT_SECRET` aleatorio en `.env`.
No compartas ni subas ese archivo. Para cargar datos de demostración, revisa
primero que `MONGODB_URI` apunte a una base de pruebas y ejecuta:

```bash
php seed/seeder.php
```

El seeder es repetible, pero inserta/modifica documentos de ejemplo. Las cuentas
de prueba se describen en `seed/seeder.php`; cambia sus contraseñas antes de
usar un entorno compartido.

## Contratos JSON y nombres definitivos de campos

Los nombres indicados aqui son contractuales. No deben cambiarse en endpoints,
documentacion, modelos ni consultas.

### Coleccion `usuarios`

| Campo | Tipo / valores |
| --- | --- |
| `_id` | ObjectId |
| `nombre` | string |
| `email` | string |
| `password_hash` | string |
| `rol` | `"admin_tecnico"` o `"usuario_final"` |
| `activo` | boolean |
| `creado_en` | UTCDateTime |

### Coleccion `activos`

| Campo | Tipo / valores |
| --- | --- |
| `_id` | ObjectId |
| `codigo_activo` | string; ejemplo `"ACT-LAB01-045"` |
| `nombre` | string |
| `tipo` | `"laptop"`, `"proyector"`, `"impresora"`, `"switch"` o `"otro"` |
| `marca_modelo` | string |
| `ubicacion` | string |
| `estado` | `"operativo"`, `"en_mantenimiento"` o `"fuera_de_servicio"` |
| `qr_payload` | string |
| `creado_en` | UTCDateTime |

### Coleccion `tickets`

| Campo | Tipo / valores |
| --- | --- |
| `_id` | ObjectId |
| `codigo_ticket` | string |
| `codigo_activo` | string; referencia a `activos.codigo_activo` |
| `titulo` | string |
| `descripcion` | string |
| `prioridad` | `"Critica"`, `"Alta"`, `"Media"` o `"Baja"` |
| `estado` | `"Abierto"`, `"En Proceso"`, `"Resuelto"` o `"Cerrado"` |
| `reportado_por` | usuario_id o email |
| `tecnico_asignado` | usuario_id o `null` |
| `fecha_creacion` | ISO-8601 o UTCDateTime |
| `fecha_limite_sla` | ISO-8601 o UTCDateTime |
| `sla_horas` | `2` (Crítica), `4` (Alta), `12` (Media) o `24` (Baja) |
| `comentarios` | array de objetos `{ "autor": "...", "rol": "...", "mensaje": "...", "fecha": "..." }` |
| `actualizado_en` | ISO-8601 o UTCDateTime |
| `fecha_resolucion` | ISO-8601 o UTCDateTime; se establece al resolver/cerrar |

### Formato de respuestas

Las respuestas de API usan `application/json`, excepto la descarga del acta,
que usa `application/pdf`.

```json
{
  "success": true,
  "message": "OK",
  "data": {}
}
```

```json
{
  "success": false,
  "message": "Mensaje de error",
  "errors": []
}
```

El campo `errors` se omite cuando no existen detalles adicionales.

### Endpoints base acordados

| Metodo | Ruta | Uso |
| --- | --- | --- |
| `POST` | `/api/auth/login.php` | Iniciar sesion |
| `POST` | `/api/auth/logout.php` | Cerrar sesion |
| `GET` | `/api/auth/me.php` | Obtener usuario autenticado |
| `GET` | `/api/activos/index.php` | Listar activos; admite `?codigo=ACT-...` |
| `POST` | `/api/activos/index.php` | Crear activo |
| `GET` | `/api/activos/qr.php?codigo=ACT-...` | Obtener codigo QR del activo |
| `GET` | `/api/tickets/index.php` | Listar tickets |
| `POST` | `/api/tickets/index.php` | Crear ticket |
| `PATCH` | `/api/tickets/index.php` | Actualizar ticket |
| `DELETE` | `/api/tickets/index.php` | Eliminar ticket |
| `GET`, `POST` | `/api/tickets/comentarios.php?id=...` | Consultar o agregar comentarios |
| `GET` | `/api/tickets/acta_pdf.php?id=...` | Obtener acta PDF |
| `GET` | `/api/dashboard/metricas.php` | Obtener metricas |

Las cuentas con rol `usuario_final` solo consultan y descargan sus propios
tickets; el rol `admin_tecnico` puede gestionar todos los tickets y ver el
dashboard. Los comentarios se agregan con `POST /api/tickets/comentarios.php?id=<id>`
y el cuerpo JSON `{"mensaje":"..."}`. Para cambiar el estado, un técnico usa
`PATCH /api/tickets/index.php?id=<id>` con `{"estado":"En Proceso"}`. También
puede actualizar la prioridad, el técnico asignado, el título y la descripción.

La colección de solicitudes de Postman está en
[`postman/HelpDesk-SEBEN.postman_collection.json`](postman/HelpDesk-SEBEN.postman_collection.json).
Importa la colección y configura `baseUrl` como `http://localhost:8000` antes
de ejecutar las solicitudes; la petición de inicio de sesión guarda el token
para las demás.

## Validación local

Las pruebas independientes del cálculo de SLA y la validación de ObjectId se
ejecutan con:

```bash
php tests/sla_calculator_test.php
php tests/mongo_id_validator_test.php
```

## Ramas de trabajo

| Rama | Alcance |
| --- | --- |
| `main` | Etapa 1: base comun |
| `feat/seeders-mongodb` | Seeders de MongoDB |
| `feat/tickets-sla` | Tickets y SLA |
| `feat/dashboard-reportes-pdf` | Dashboard, reportes y PDF |
| `feat/auth-seguridad` | Autenticacion y seguridad |
| `feat/activos-qr` | Activos y codigo QR |
| `feat/scanner-qr-movil` | Scanner QR movil |