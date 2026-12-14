<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/utils/Response.php';
require_once dirname(__DIR__, 2) . '/utils/AuthMiddleware.php';
require_once dirname(__DIR__, 2) . '/utils/MongoIdValidator.php';
require_once dirname(__DIR__) . '/config/database.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

$user = AuthMiddleware::requireAuth();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$id = isset($_GET['id']) && is_string($_GET['id'])
    ? trim($_GET['id'])
    : (isset($_POST['id']) && is_string($_POST['id']) ? trim($_POST['id']) : '');

if ($id === '' || !MongoIdValidator::isValid($id)) {
    Response::error('El ID del ticket es obligatorio y debe ser valido.', 400);
}

try {
    $tickets = Database::getInstance()->getCollection('tickets');
    $objectId = new ObjectId($id);
    $ticket = $tickets->findOne(['_id' => $objectId]);
    if ($ticket === null) {
        Response::error('Ticket no encontrado.', 404);
    }

    $ticketArray = [];
    foreach ($ticket as $key => $value) {
        $ticketArray[$key] = $value;
    }

    $reporter = $ticketArray['reportado_por'] ?? null;
    if ($reporter instanceof ObjectId) {
        $reporter = (string) $reporter;
    }
    if (($user['rol'] ?? '') !== 'admin_tecnico'
        && !in_array($reporter, [$user['email'] ?? null, $user['id'] ?? null], true)) {
        Response::error('Ticket no encontrado.', 404);
    }

    if ($method === 'GET') {
        $comments = $ticketArray['comentarios'] ?? [];
        $normalized = [];
        foreach ($comments as $comment) {
            $commentArray = [];
            foreach ($comment as $key => $value) {
                if ($value instanceof UTCDateTime) {
                    $value = $value->toDateTime()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
                }
                $commentArray[$key] = $value;
            }
            $normalized[] = $commentArray;
        }
        Response::success(['comentarios' => $normalized], 'Comentarios del ticket.');
    }

    if ($method !== 'POST') {
        header('Allow: GET, POST');
        Response::error('Metodo no permitido.', 405);
    }

    $raw = file_get_contents('php://input');
    $input = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($input)) {
        Response::error('Cuerpo JSON invalido.', 400);
    }

    $message = isset($input['mensaje']) && is_string($input['mensaje']) ? trim($input['mensaje']) : '';
    if ($message === '' || preg_match('/^.{0,4000}$/us', $message) !== 1) {
        Response::error('El comentario es obligatorio y no debe superar 4000 caracteres.', 400);
    }

    $comment = [
        'autor' => (string) ($user['email'] ?? ''),
        'rol' => (string) ($user['rol'] ?? ''),
        'mensaje' => $message,
        'fecha' => new UTCDateTime(),
    ];
    $tickets->updateOne(
        ['_id' => $objectId],
        ['$push' => ['comentarios' => $comment], '$set' => ['actualizado_en' => new UTCDateTime()]]
    );

    $normalizedComment = $comment;
    $normalizedComment['fecha'] = $normalizedComment['fecha']
        ->toDateTime()
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Y-m-d\TH:i:s\Z');
    Response::success(['comentario' => $normalizedComment], 'Comentario agregado.', 201);
} catch (Throwable) {
    error_log('No se pudieron gestionar los comentarios.');
    Response::error('No se pudo gestionar el comentario.', 500);
}