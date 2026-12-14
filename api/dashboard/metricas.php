<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/utils/Response.php';
require_once dirname(__DIR__, 2) . '/utils/AuthMiddleware.php';
require_once dirname(__DIR__) . '/config/database.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    Response::error('Metodo no permitido.', 405);
}

AuthMiddleware::requireRole(['admin_tecnico']);

try {
    $database = Database::getInstance()->getDatabase();
    $tickets = $database->selectCollection('tickets');
    $assets = $database->selectCollection('activos');

    $ticketsByState = iterator_to_array($tickets->aggregate([
        ['$group' => ['_id' => '$estado', 'total' => ['$sum' => 1]]],
        ['$sort' => ['_id' => 1]],
    ]), false);
    $ticketsByPriority = iterator_to_array($tickets->aggregate([
        ['$group' => ['_id' => '$prioridad', 'total' => ['$sum' => 1]]],
        ['$sort' => ['_id' => 1]],
    ]), false);
    $ticketsByMonth = iterator_to_array($tickets->aggregate([
        ['$addFields' => [
            '_fecha_metricas' => [
                '$convert' => [
                    'input' => '$fecha_creacion',
                    'to' => 'date',
                    'onError' => null,
                    'onNull' => null,
                ],
            ],
        ]],
        ['$match' => ['_fecha_metricas' => ['$ne' => null]]],
        ['$group' => [
            '_id' => ['$dateToString' => ['format' => '%Y-%m', 'date' => '$_fecha_metricas', 'timezone' => 'UTC']],
            'total' => ['$sum' => 1],
        ]],
        ['$sort' => ['_id' => -1]],
        ['$limit' => 12],
        ['$sort' => ['_id' => 1]],
    ]), false);
    $assetsByState = iterator_to_array($assets->aggregate([
        ['$group' => ['_id' => '$estado', 'total' => ['$sum' => 1]]],
        ['$sort' => ['_id' => 1]],
    ]), false);

    $slaCounts = $tickets->aggregate([
        ['$match' => ['estado' => ['$in' => ['Resuelto', 'Cerrado']]]],
        ['$addFields' => [
            '_inicio_sla' => [
                '$convert' => ['input' => '$fecha_creacion', 'to' => 'date', 'onError' => null, 'onNull' => null],
            ],
            '_limite_sla' => [
                '$convert' => ['input' => '$fecha_limite_sla', 'to' => 'date', 'onError' => null, 'onNull' => null],
            ],
            '_fin_sla' => [
                '$convert' => [
                    'input' => ['$ifNull' => ['$fecha_resolucion', '$actualizado_en']],
                    'to' => 'date',
                    'onError' => null,
                    'onNull' => null,
                ],
            ],
        ]],
        ['$match' => ['_inicio_sla' => ['$ne' => null], '_limite_sla' => ['$ne' => null], '_fin_sla' => ['$ne' => null]]],
        ['$group' => [
            '_id' => null,
            'total' => ['$sum' => 1],
            'dentro_sla' => ['$sum' => ['$cond' => [['$lte' => ['$_fin_sla', '$_limite_sla']], 1, 0]]],
        ]],
    ]);
    $slaRows = iterator_to_array($slaCounts, false);
    $sla = $slaRows[0] ?? ['total' => 0, 'dentro_sla' => 0];

    $stateMap = [];
    foreach ($ticketsByState as $row) {
        $stateMap[(string) ($row['_id'] ?? 'Sin estado')] = (int) $row['total'];
    }
    $priorityMap = [];
    foreach ($ticketsByPriority as $row) {
        $priorityMap[(string) ($row['_id'] ?? 'Sin prioridad')] = (int) $row['total'];
    }
    $assetStateMap = [];
    foreach ($assetsByState as $row) {
        $assetStateMap[(string) ($row['_id'] ?? 'Sin estado')] = (int) $row['total'];
    }
    $monthRows = [];
    foreach ($ticketsByMonth as $row) {
        $monthRows[] = ['mes' => (string) $row['_id'], 'total' => (int) $row['total']];
    }

    $totalTickets = $tickets->countDocuments();
    $openTickets = ($stateMap['Abierto'] ?? 0) + ($stateMap['En Proceso'] ?? 0);
    $resolvedCount = (int) ($sla['total'] ?? 0);
    $slaRate = $resolvedCount > 0
        ? round(((int) ($sla['dentro_sla'] ?? 0) / $resolvedCount) * 100, 1)
        : null;

    Response::success([
        'resumen' => [
            'tickets_total' => $totalTickets,
            'tickets_abiertos' => $openTickets,
            'activos_total' => $assets->countDocuments(),
            'cumplimiento_sla_porcentaje' => $slaRate,
            'tickets_evaluados_sla' => $resolvedCount,
        ],
        'tickets_por_estado' => $stateMap,
        'tickets_por_prioridad' => $priorityMap,
        'tickets_por_mes' => $monthRows,
        'activos_por_estado' => $assetStateMap,
    ], 'Metricas del dashboard.');
} catch (Throwable) {
    error_log('No se pudieron calcular las metricas.');
    Response::error('No se pudieron consultar las metricas.', 500);
}