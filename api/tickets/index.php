<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/utils/Response.php';
require_once dirname(__DIR__, 2) . '/utils/AuthMiddleware.php';
require_once dirname(__DIR__, 2) . '/utils/SlaCalculator.php';
require_once dirname(__DIR__, 2) . '/utils/MongoIdValidator.php';
require_once dirname(__DIR__) . '/config/database.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Model\BSONArray;
use MongoDB\Model\BSONDocument;

const TICKET_PRIORITIES = ['Critica', 'Alta', 'Media', 'Baja'];
const TICKET_STATES = ['Abierto', 'En Proceso', 'Resuelto', 'Cerrado'];

function ticketJsonInput(): array
{
    $raw = file_get_contents('php://input');
    $input = is_string($raw) ? json_decode($raw, true) : null;

    if (!is_array($input)) {
        Response::error('Cuerpo JSON invalido.', 400);
    }

    return $input;
}

function ticketMongoValue(mixed $value): mixed
{
    if ($value instanceof ObjectId) {
        return (string) $value;
    }

    if ($value instanceof UTCDateTime) {
        return $value->toDateTime()
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s\Z');
    }

    if ($value instanceof BSONDocument || $value instanceof BSONArray) {
        $normalized = [];
        foreach ($value as $key => $item) {
            $normalized[$key] = ticketMongoValue($item);
        }
        return $normalized;
    }

    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $value[$key] = ticketMongoValue($item);
        }
    }

    return $value;
}

/**
 * @param array<string, mixed>|object $document
 * @return array<string, mixed>
 */
function ticketDocument(array|object $document): array
{
    /** @var array<string, mixed> $normalized */
    $normalized = ticketMongoValue($document);
    if (isset($normalized['_id'])) {
        $normalized['id'] = (string) $normalized['_id'];
        unset($normalized['_id']);
    }

    return $normalized;
}

function ticketObjectId(string $id): ObjectId
{
    if (!MongoIdValidator::isValid($id)) {
        Response::error('El ID del ticket no es valido.', 400);
    }

    return new ObjectId($id);
}

function ticketOwnerFilter(array $user): array
{
    $email = $user['email'] ?? '';
    if (!is_string($email) || $email === '') {
        Response::error('La sesion no contiene un correo valido.', 401);
    }

    $identifiers = [$email];
    $userId = $user['id'] ?? null;
    if (is_string($userId) && $userId !== '') {
        $identifiers[] = $userId;
        if (MongoIdValidator::isValid($userId)) {
            $identifiers[] = new ObjectId($userId);
        }
    }

    return ['reportado_por' => ['$in' => $identifiers]];
}

function ticketCanAccess(array|object|null $ticket, array $user): bool
{
    if ($ticket === null) {
        return false;
    }

    if (($user['rol'] ?? '') === 'admin_tecnico') {
        return true;
    }

    $normalized = ticketDocument($ticket);
    return in_array($normalized['reportado_por'] ?? null, [$user['email'] ?? null, $user['id'] ?? null], true);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$user = AuthMiddleware::requireAuth();
try {
    $tickets = Database::getInstance()->getCollection('tickets');
} catch (Throwable) {
    error_log('No se pudo conectar con MongoDB para tickets.');
    Response::error('No se pudo conectar con MongoDB.', 500);
}

switch ($method) {
    case 'GET':
        try {
            if (isset($_GET['id']) && is_string($_GET['id']) && trim($_GET['id']) !== '') {
                $ticket = $tickets->findOne(['_id' => ticketObjectId(trim($_GET['id']))]);
                if (!ticketCanAccess($ticket, $user)) {
                    Response::error('Ticket no encontrado.', 404);
                }

                Response::success(['ticket' => ticketDocument($ticket)], 'Ticket encontrado.');
            }

            $filter = [];
            if (($user['rol'] ?? '') !== 'admin_tecnico') {
                $filter = ticketOwnerFilter($user);
            }

            foreach (['estado' => TICKET_STATES, 'prioridad' => TICKET_PRIORITIES] as $field => $allowedValues) {
                $value = isset($_GET[$field]) && is_string($_GET[$field]) ? trim($_GET[$field]) : '';
                if ($value !== '') {
                    if (!in_array($value, $allowedValues, true)) {
                        Response::error(sprintf('Filtro %s invalido.', $field), 400);
                    }
                    $filter[$field] = $value;
                }
            }

            if (isset($_GET['codigo_activo']) && is_string($_GET['codigo_activo']) && trim($_GET['codigo_activo']) !== '') {
                $filter['codigo_activo'] = strtoupper(trim($_GET['codigo_activo']));
            }

            $cursor = $tickets->find($filter, ['sort' => ['fecha_creacion' => -1]]);
            $result = [];
            foreach ($cursor as $ticket) {
                $result[] = ticketDocument($ticket);
            }

            Response::success(['tickets' => $result, 'total' => count($result)], 'Listado de tickets.');
        } catch (Throwable $exception) {
            error_log(sprintf(
                'No se pudieron consultar tickets (%s, codigo %d, %s:%d).',
                get_class($exception),
                $exception->getCode(),
                basename($exception->getFile()),
                $exception->getLine()
            ));
            Response::error('Error al consultar tickets en MongoDB.', 500);
        }

    case 'POST':
        $input = ticketJsonInput();
        $assetCode = isset($input['codigo_activo']) && is_string($input['codigo_activo'])
            ? strtoupper(trim($input['codigo_activo']))
            : '';
        $title = isset($input['titulo']) && is_string($input['titulo']) ? trim($input['titulo']) : '';
        $description = isset($input['descripcion']) && is_string($input['descripcion'])
            ? trim($input['descripcion'])
            : '';
        $priority = isset($input['prioridad']) && is_string($input['prioridad'])
            ? trim($input['prioridad'])
            : '';
        $errors = [];

        if ($assetCode === '') {
            $errors['codigo_activo'] = 'El codigo del activo es obligatorio.';
        }
        if ($title === '') {
            $errors['titulo'] = 'El titulo del ticket es obligatorio.';
        } elseif (preg_match('/^.{1,200}$/us', $title) !== 1) {
            $errors['titulo'] = 'El titulo no debe superar 200 caracteres.';
        }
        if ($description === '') {
            $errors['descripcion'] = 'La descripcion es obligatoria.';
        } elseif (preg_match('/^.{1,5000}$/us', $description) !== 1) {
            $errors['descripcion'] = 'La descripcion no debe superar 5000 caracteres.';
        }
        if (!in_array($priority, TICKET_PRIORITIES, true)) {
            $errors['prioridad'] = 'La prioridad del ticket no es valida.';
        }
        if ($errors !== []) {
            Response::error('Datos del ticket invalidos.', 400, $errors);
        }

        try {
            $database = Database::getInstance()->getDatabase();
            if ($database->selectCollection('activos')->findOne(['codigo_activo' => $assetCode]) === null) {
                Response::error('El activo asociado no existe.', 404);
            }

            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $deadline = SlaCalculator::deadline($now, $priority);
            $email = $user['email'] ?? null;
            if (!is_string($email) || $email === '') {
                Response::error('La sesion no contiene un correo valido.', 401);
            }

            $ticketCode = '';
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $candidate = sprintf('TK-%s-%s', $now->format('Ymd'), strtoupper(bin2hex(random_bytes(3))));
                if ($tickets->findOne(['codigo_ticket' => $candidate]) === null) {
                    $ticketCode = $candidate;
                    break;
                }
            }
            if ($ticketCode === '') {
                throw new RuntimeException('No se pudo generar un codigo unico para el ticket.');
            }

            $document = [
                'codigo_ticket' => $ticketCode,
                'codigo_activo' => $assetCode,
                'titulo' => $title,
                'descripcion' => $description,
                'prioridad' => $priority,
                'estado' => 'Abierto',
                'reportado_por' => $email,
                'tecnico_asignado' => null,
                'fecha_creacion' => new UTCDateTime($now),
                'fecha_limite_sla' => new UTCDateTime($deadline),
                'sla_horas' => SlaCalculator::hoursForPriority($priority),
                'comentarios' => [],
                'actualizado_en' => new UTCDateTime($now),
            ];
            $insert = $tickets->insertOne($document);
            $document['_id'] = $insert->getInsertedId();

            Response::success(['ticket' => ticketDocument($document)], 'Ticket creado correctamente.', 201);
        } catch (Throwable) {
            error_log('No se pudo crear ticket.');
            Response::error('No se pudo crear el ticket.', 500);
        }

    case 'PATCH':
        AuthMiddleware::requireRole(['admin_tecnico'], $user);
        $input = ticketJsonInput();
        $id = isset($_GET['id']) && is_string($_GET['id'])
            ? trim($_GET['id'])
            : (isset($input['id']) && is_string($input['id']) ? trim($input['id']) : '');
        if ($id === '') {
            Response::error('El ID del ticket es obligatorio.', 400);
        }

        $changes = [];
        foreach (['estado', 'prioridad', 'tecnico_asignado', 'titulo', 'descripcion'] as $field) {
            if (array_key_exists($field, $input)) {
                if ($field === 'tecnico_asignado' && $input[$field] === null) {
                    $changes[$field] = null;
                } elseif (is_string($input[$field])) {
                    $changes[$field] = trim($input[$field]);
                } else {
                    Response::error(sprintf('El campo %s debe ser texto.', $field), 400);
                }
            }
        }
        if ($changes === []) {
            Response::error('No se recibieron campos validos para actualizar.', 400);
        }
        if (isset($changes['estado']) && !in_array($changes['estado'], TICKET_STATES, true)) {
            Response::error('Estado de ticket invalido.', 400);
        }
        if (isset($changes['prioridad']) && !in_array($changes['prioridad'], TICKET_PRIORITIES, true)) {
            Response::error('Prioridad de ticket invalida.', 400);
        }
        foreach (['titulo', 'descripcion'] as $field) {
            if (array_key_exists($field, $changes) && $changes[$field] === '') {
                Response::error(sprintf('El campo %s no puede estar vacio.', $field), 400);
            }
            $maxLength = $field === 'titulo' ? 200 : 5000;
            if (isset($changes[$field]) && preg_match('/^.{1,' . $maxLength . '}$/us', $changes[$field]) !== 1) {
                Response::error(sprintf('El campo %s supera su longitud maxima.', $field), 400);
            }
        }
        if (array_key_exists('tecnico_asignado', $changes) && $changes['tecnico_asignado'] === '') {
            $changes['tecnico_asignado'] = null;
        }

        try {
            $objectId = ticketObjectId($id);
            $ticket = $tickets->findOne(['_id' => $objectId]);
            if ($ticket === null) {
                Response::error('Ticket no encontrado.', 404);
            }

            $existing = ticketDocument($ticket);
            $now = new UTCDateTime();
            $update = ['$set' => $changes + ['actualizado_en' => $now]];

            if (isset($changes['prioridad'])) {
                $createdAt = $existing['fecha_creacion'] ?? null;
                if (!is_string($createdAt)) {
                    Response::error('La fecha de creacion del ticket no es valida.', 500);
                }
                $created = new DateTimeImmutable($createdAt);
                $update['$set']['sla_horas'] = SlaCalculator::hoursForPriority($changes['prioridad']);
                $update['$set']['fecha_limite_sla'] = new UTCDateTime(
                    SlaCalculator::deadline($created, $changes['prioridad'])
                );
            }

            if (isset($changes['estado']) && in_array($changes['estado'], ['Resuelto', 'Cerrado'], true)) {
                if (!isset($existing['fecha_resolucion'])) {
                    $update['$set']['fecha_resolucion'] = $now;
                }
            } elseif (isset($changes['estado']) && in_array($changes['estado'], ['Abierto', 'En Proceso'], true)) {
                $update['$unset'] = ['fecha_resolucion' => ''];
            }

            $tickets->updateOne(['_id' => $objectId], $update);
            $updated = $tickets->findOne(['_id' => $objectId]);
            Response::success(['ticket' => ticketDocument($updated)], 'Ticket actualizado correctamente.');
        } catch (Throwable) {
            error_log('No se pudo actualizar ticket.');
            Response::error('No se pudo actualizar el ticket.', 500);
        }

    case 'DELETE':
        AuthMiddleware::requireRole(['admin_tecnico'], $user);
        $id = isset($_GET['id']) && is_string($_GET['id']) ? trim($_GET['id']) : '';
        if ($id === '') {
            Response::error('El ID del ticket es obligatorio.', 400);
        }

        try {
            $result = $tickets->deleteOne(['_id' => ticketObjectId($id)]);
            if ($result->getDeletedCount() === 0) {
                Response::error('Ticket no encontrado.', 404);
            }
            Response::success(null, 'Ticket eliminado correctamente.');
        } catch (Throwable $exception) {
            error_log(sprintf(
                'No se pudo eliminar ticket (%s, codigo %d, %s:%d).',
                get_class($exception),
                $exception->getCode(),
                basename($exception->getFile()),
                $exception->getLine()
            ));
            Response::error('No se pudo eliminar el ticket.', 500);
        }

    default:
        header('Allow: GET, POST, PATCH, DELETE');
        Response::error('Metodo no permitido.', 405);
}