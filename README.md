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

La aplicacion queda disponible en `http://localhost:8000`.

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
| `sla_horas` | `2`, `4`, `12` o `24` |
| `comentarios` | array de objetos `{ "autor": "...", "rol": "...", "mensaje": "...", "fecha": "..." }` |
| `actualizado_en` | ISO-8601 o UTCDateTime |

### Formato de respuestas

Todas las respuestas de API usan `application/json`.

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
| `POST` | `/api/tickets/comentarios.php` | Agregar comentario |
| `GET` | `/api/tickets/acta_pdf.php?id=...` | Obtener acta PDF |
| `GET` | `/api/dashboard/metricas.php` | Obtener metricas |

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