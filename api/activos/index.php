<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/utils/Response.php';
require_once dirname(__DIR__, 2) . '/utils/AuthMiddleware.php';
require_once dirname(__DIR__) . '/config/database.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Model\BSONArray;
use MongoDB\Model\BSONDocument;

const VALID_ASSET_TYPES = ['laptop', 'proyector', 'impresora', 'switch', 'otro'];
const VALID_ASSET_STATES = ['operativo', 'en_mantenimiento', 'fuera_de_servicio'];

function normalizeMongoValue(mixed $value): mixed
{
    if ($value instanceof ObjectId) {
        return (string) $value;
    }

    if ($value instanceof UTCDateTime) {
        return $value->toDateTime()->format(DATE_ATOM);
    }

    if ($value instanceof BSONDocument || $value instanceof BSONArray) {
        $result = [];
        foreach ($value as $k => $v) {
            $result[$k] = normalizeMongoValue($v);
        }
        return $result;
    }

    if (is_array($value)) {
        $result = [];
        foreach ($value as $k => $v) {
            $result[$k] = normalizeMongoValue($v);
        }
        return $result;
    }

    return $value;
}

/**
 * @param array<string, mixed>|object $document
 * @return array<string, mixed>
 */
function formatMongoDocument(array|object $document): array
{
    /** @var array<string, mixed> $normalized */
    $normalized = normalizeMongoValue($document);

    if (isset($normalized['_id'])) {
        $normalized['id'] = (string) $normalized['_id'];
        unset($normalized['_id']);
    }

    return $normalized;
}

function extractCodigoActivo(string $raw): string
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return '';
    }

    if (str_contains($trimmed, 'codigo=')) {
        $query = parse_url($trimmed, PHP_URL_QUERY);
        if (is_string($query)) {
            parse_str($query, $params);
            if (isset($params['codigo']) && is_string($params['codigo'])) {
                $trimmed = $params['codigo'];
            }
        }
    }

    return strtoupper(trim($trimmed));
}

function readJsonInput(): array
{
    $raw = file_get_contents('php://input');
    $data = is_string($raw) ? json_decode($raw, true) : null;

    if (!is_array($data)) {
        Response::error('Cuerpo JSON invalido.', 400);
    }

    return $data;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

switch ($method) {
    case 'GET':
        AuthMiddleware::requireAuth();
        $rawCodigo = isset($_GET['codigo']) && is_string($_GET['codigo']) ? $_GET['codigo'] : '';

        try {
            $activosCol = Database::getInstance()->getCollection('activos');

            if (trim($rawCodigo) !== '') {
                $codigo = extractCodigoActivo($rawCodigo);
                $activo = $activosCol->findOne(['codigo_activo' => $codigo]);

                if ($activo === null) {
                    Response::error('Activo no encontrado.', 404);
                }

                $ticketsCol = Database::getInstance()->getCollection('tickets');
                $cursor = $ticketsCol->find(
                    ['codigo_activo' => $codigo],
                    ['sort' => ['fecha_creacion' => -1]]
                );

                $historial = [];
                foreach ($cursor as $ticketDoc) {
                    $historial[] = formatMongoDocument($ticketDoc);
                }

                Response::success([
                    'activo' => formatMongoDocument($activo),
                    'historial_tickets' => $historial,
                ], 'Activo encontrado.', 200);
            }

            $filters = [];
            $tipo = isset($_GET['tipo']) && is_string($_GET['tipo']) ? trim($_GET['tipo']) : '';
            if ($tipo !== '') {
                $filters['tipo'] = $tipo;
            }

            $estado = isset($_GET['estado']) && is_string($_GET['estado']) ? trim($_GET['estado']) : '';
            if ($estado !== '') {
                $filters['estado'] = $estado;
            }

            $q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
            if ($q !== '') {
                $escaped = preg_quote($q, '/');
                $filters['$or'] = [
                    ['codigo_activo' => ['$regex' => $escaped, '$options' => 'i']],
                    ['nombre' => ['$regex' => $escaped, '$options' => 'i']],
                    ['marca_modelo' => ['$regex' => $escaped, '$options' => 'i']],
                    ['ubicacion' => ['$regex' => $escaped, '$options' => 'i']],
                ];
            }

            $cursor = $activosCol->find($filters, ['sort' => ['creado_en' => -1]]);
            $list = [];
            foreach ($cursor as $doc) {
                $list[] = formatMongoDocument($doc);
            }

            Response::success([
                'activos' => $list,
                'total' => count($list),
            ], 'Listado de activos.', 200);
        } catch (Throwable) {
            Response::error('Error al consultar activos en MongoDB.', 500);
        }

    case 'POST':
        AuthMiddleware::requireRole(['admin_tecnico']);
        $input = readJsonInput();

        $codigoActivo = extractCodigoActivo((string) ($input['codigo_activo'] ?? ''));
        $nombre = trim((string) ($input['nombre'] ?? ''));
        $tipo = trim((string) ($input['tipo'] ?? ''));
        $marcaModelo = trim((string) ($input['marca_modelo'] ?? ''));
        $ubicacion = trim((string) ($input['ubicacion'] ?? ''));
        $estado = trim((string) ($input['estado'] ?? 'operativo'));

        $errors = [];
        if ($codigoActivo === '') {
            $errors['codigo_activo'] = 'El codigo del activo es obligatorio.';
        }
        if ($nombre === '') {
            $errors['nombre'] = 'El nombre del activo es obligatorio.';
        }
        if (!in_array($tipo, VALID_ASSET_TYPES, true)) {
            $errors['tipo'] = 'Tipo de activo invalido.';
        }
        if ($marcaModelo === '') {
            $errors['marca_modelo'] = 'La marca y modelo son obligatorios.';
        }
        if ($ubicacion === '') {
            $errors['ubicacion'] = 'La ubicacion es obligatoria.';
        }
        if (!in_array($estado, VALID_ASSET_STATES, true)) {
            $errors['estado'] = 'Estado de activo invalido.';
        }

        if ($errors !== []) {
            Response::error('Datos del activo invalidos.', 400, $errors);
        }

        try {
            $activosCol = Database::getInstance()->getCollection('activos');
            if ($activosCol->findOne(['codigo_activo' => $codigoActivo]) !== null) {
                Response::error('El codigo de activo ya existe.', 400);
            }

            $document = [
                'codigo_activo' => $codigoActivo,
                'nombre' => $nombre,
                'tipo' => $tipo,
                'marca_modelo' => $marcaModelo,
                'ubicacion' => $ubicacion,
                'estado' => $estado,
                'qr_payload' => isset($input['qr_payload']) && is_string($input['qr_payload']) && trim($input['qr_payload']) !== ''
                    ? trim($input['qr_payload'])
                    : $codigoActivo,
                'creado_en' => new UTCDateTime(),
            ];

            $result = $activosCol->insertOne($document);
            $document['_id'] = $result->getInsertedId();

            Response::success(['activo' => formatMongoDocument($document)], 'Activo creado correctamente.', 201);
        } catch (Throwable) {
            Response::error('Error al registrar el activo en MongoDB.', 500);
        }

    case 'PUT':
        AuthMiddleware::requireRole(['admin_tecnico']);
        $input = readJsonInput();
        $id = isset($_GET['id']) && is_string($_GET['id'])
            ? trim($_GET['id'])
            : (isset($input['id']) && is_string($input['id']) ? trim($input['id']) : '');

        if ($id === '') {
            Response::error('El ID del activo es obligatorio.', 400);
        }

        try {
            $objectId = new ObjectId($id);
        } catch (Throwable) {
            Response::error('ID de activo invalido.', 400);
        }

        $setFields = [];
        $errors = [];

        if (array_key_exists('codigo_activo', $input)) {
            $newCodigo = extractCodigoActivo((string) $input['codigo_activo']);
            if ($newCodigo === '') {
                $errors['codigo_activo'] = 'El codigo del activo no puede estar vacio.';
            } else {
                $setFields['codigo_activo'] = $newCodigo;
            }
        }
        if (array_key_exists('nombre', $input)) {
            $val = trim((string) $input['nombre']);
            if ($val === '') {
                $errors['nombre'] = 'El nombre no puede estar vacio.';
            } else {
                $setFields['nombre'] = $val;
            }
        }
        if (array_key_exists('tipo', $input)) {
            $val = trim((string) $input['tipo']);
            if (!in_array($val, VALID_ASSET_TYPES, true)) {
                $errors['tipo'] = 'Tipo de activo invalido.';
            } else {
                $setFields['tipo'] = $val;
            }
        }
        if (array_key_exists('marca_modelo', $input)) {
            $val = trim((string) $input['marca_modelo']);
            if ($val === '') {
                $errors['marca_modelo'] = 'La marca y modelo no pueden estar vacios.';
            } else {
                $setFields['marca_modelo'] = $val;
            }
        }
        if (array_key_exists('ubicacion', $input)) {
            $val = trim((string) $input['ubicacion']);
            if ($val === '') {
                $errors['ubicacion'] = 'La ubicacion no puede estar vacia.';
            } else {
                $setFields['ubicacion'] = $val;
            }
        }
        if (array_key_exists('estado', $input)) {
            $val = trim((string) $input['estado']);
            if (!in_array($val, VALID_ASSET_STATES, true)) {
                $errors['estado'] = 'Estado de activo invalido.';
            } else {
                $setFields['estado'] = $val;
            }
        }
        if (array_key_exists('qr_payload', $input) && is_string($input['qr_payload']) && trim($input['qr_payload']) !== '') {
            $setFields['qr_payload'] = trim($input['qr_payload']);
        }

        if ($errors !== []) {
            Response::error('Datos de actualizacion invalidos.', 400, $errors);
        }
        if ($setFields === []) {
            Response::error('No se enviaron campos para actualizar.', 400);
        }

        try {
            $activosCol = Database::getInstance()->getCollection('activos');
            if (isset($setFields['codigo_activo'])) {
                $duplicate = $activosCol->findOne([
                    '_id' => ['$ne' => $objectId],
                    'codigo_activo' => $setFields['codigo_activo'],
                ]);
                if ($duplicate !== null) {
                    Response::error('El codigo de activo ya existe.', 400);
                }
            }

            $result = $activosCol->updateOne(['_id' => $objectId], ['$set' => $setFields]);
            if ($result->getMatchedCount() === 0) {
                Response::error('Activo no encontrado.', 404);
            }

            $updated = $activosCol->findOne(['_id' => $objectId]);
            Response::success([
                'activo' => $updated !== null ? formatMongoDocument($updated) : null,
            ], 'Activo actualizado correctamente.', 200);
        } catch (Throwable) {
            Response::error('Error al actualizar el activo en MongoDB.', 500);
        }

    case 'DELETE':
        AuthMiddleware::requireRole(['admin_tecnico']);
        $id = isset($_GET['id']) && is_string($_GET['id']) ? trim($_GET['id']) : '';

        if ($id === '') {
            Response::error('El ID del activo es obligatorio.', 400);
        }

        try {
            $objectId = new ObjectId($id);
        } catch (Throwable) {
            Response::error('ID de activo invalido.', 400);
        }

        try {
            $activosCol = Database::getInstance()->getCollection('activos');
            $result = $activosCol->deleteOne(['_id' => $objectId]);
            if ($result->getDeletedCount() === 0) {
                Response::error('Activo no encontrado.', 404);
            }

            Response::success(null, 'Activo eliminado correctamente.', 200);
        } catch (Throwable) {
            Response::error('Error al eliminar el activo en MongoDB.', 500);
        }

    default:
        Response::error('Metodo no permitido.', 405);
}
