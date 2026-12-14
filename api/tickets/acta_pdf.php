<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/utils/Response.php';
require_once dirname(__DIR__, 2) . '/utils/AuthMiddleware.php';
require_once dirname(__DIR__, 2) . '/utils/MongoIdValidator.php';
require_once dirname(__DIR__) . '/config/database.php';

use Dompdf\Dompdf;
use Dompdf\Options;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    Response::error('Metodo no permitido.', 405);
}

$user = AuthMiddleware::requireAuth();
$id = isset($_GET['id']) && is_string($_GET['id']) ? trim($_GET['id']) : '';
if ($id === '' || !MongoIdValidator::isValid($id)) {
    Response::error('El ID del ticket es obligatorio y debe ser valido.', 400);
}

try {
    $ticket = Database::getInstance()->getCollection('tickets')->findOne(['_id' => new ObjectId($id)]);
    $reporter = $ticket === null ? null : ($ticket['reportado_por'] ?? null);
    if ($reporter instanceof ObjectId) {
        $reporter = (string) $reporter;
    }
    if ($ticket === null
        || (($user['rol'] ?? '') !== 'admin_tecnico'
            && !in_array($reporter, [$user['email'] ?? null, $user['id'] ?? null], true))) {
        Response::error('Ticket no encontrado.', 404);
    }

    if (!class_exists(Dompdf::class)) {
        throw new RuntimeException('Dompdf no esta instalado. Ejecuta composer install.');
    }

    $formatDate = static function (mixed $date): string {
        if ($date instanceof UTCDateTime) {
            return $date->toDateTime()->setTimezone(new DateTimeZone('UTC'))->format('d/m/Y H:i') . ' UTC';
        }

        if (is_string($date) && $date !== '') {
            return (new DateTimeImmutable($date))->setTimezone(new DateTimeZone('UTC'))->format('d/m/Y H:i') . ' UTC';
        }

        return 'No registrado';
    };
    $escape = static fn (mixed $value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $comments = [];
    foreach (($ticket['comentarios'] ?? []) as $comment) {
        $comments[] = sprintf(
            '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
            $escape($comment['autor'] ?? ''),
            $escape($comment['rol'] ?? ''),
            nl2br($escape($comment['mensaje'] ?? '')),
            $escape($formatDate($comment['fecha'] ?? null))
        );
    }
    if ($comments === []) {
        $comments[] = '<tr><td colspan="4">No hay comentarios registrados.</td></tr>';
    }

    $html = sprintf(
        '<!doctype html><html lang="es"><meta charset="utf-8"><style>
        body{font-family:DejaVu Sans,sans-serif;color:#172033;font-size:11px}
        h1{color:#143a66;font-size:20px;margin-bottom:4px}h2{font-size:14px;color:#143a66;margin:20px 0 8px}
        .sub{color:#64748b;margin:0 0 20px}.details{width:100%%;border-collapse:collapse}
        .details th,.details td{border:1px solid #cbd5e1;padding:8px;text-align:left;vertical-align:top}
        .details th{width:28%%;background:#f1f5f9}.comments th{background:#f1f5f9}
        footer{margin-top:24px;color:#64748b;font-size:9px}
        </style><body><h1>Acta de atención de soporte técnico</h1>
        <p class="sub">ESPEU · Sistema HelpDesk · Generada %s</p>
        <table class="details">
        <tr><th>Código de ticket</th><td>%s</td></tr><tr><th>Activo</th><td>%s</td></tr>
        <tr><th>Título</th><td>%s</td></tr><tr><th>Descripción</th><td>%s</td></tr>
        <tr><th>Prioridad / SLA</th><td>%s · %s horas</td></tr><tr><th>Estado</th><td>%s</td></tr>
        <tr><th>Reportado por</th><td>%s</td></tr><tr><th>Técnico asignado</th><td>%s</td></tr>
        <tr><th>Creación</th><td>%s</td></tr><tr><th>Límite SLA</th><td>%s</td></tr>
        <tr><th>Resolución</th><td>%s</td></tr></table>
        <h2>Seguimiento</h2><table class="details comments"><thead><tr><th>Autor</th><th>Rol</th><th>Comentario</th><th>Fecha</th></tr></thead>
        <tbody>%s</tbody></table><footer>Documento generado automáticamente. Los tiempos se expresan en UTC.</footer></body></html>',
        $escape((new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('d/m/Y H:i') . ' UTC'),
        $escape($ticket['codigo_ticket'] ?? ''),
        $escape($ticket['codigo_activo'] ?? ''),
        $escape($ticket['titulo'] ?? ''),
        nl2br($escape($ticket['descripcion'] ?? '')),
        $escape($ticket['prioridad'] ?? ''),
        $escape($ticket['sla_horas'] ?? ''),
        $escape($ticket['estado'] ?? ''),
        $escape($ticket['reportado_por'] ?? ''),
        $escape($ticket['tecnico_asignado'] ?? 'Sin asignar'),
        $escape($formatDate($ticket['fecha_creacion'] ?? null)),
        $escape($formatDate($ticket['fecha_limite_sla'] ?? null)),
        $escape($formatDate($ticket['fecha_resolucion'] ?? null)),
        implode('', $comments)
    );

    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');
    $pdf = new Dompdf($options);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();

    header('Content-Type: application/pdf');
    header(sprintf('Content-Disposition: attachment; filename="acta-%s.pdf"', preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($ticket['codigo_ticket'] ?? 'ticket'))));
    echo $pdf->output();
    exit;
} catch (Throwable) {
    error_log('No se pudo generar el acta PDF.');
    Response::error('No se pudo generar el acta PDF.', 500);
}