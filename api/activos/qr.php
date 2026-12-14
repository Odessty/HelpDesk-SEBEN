<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/utils/Response.php';

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Response::error('Metodo no permitido.', 405);
}

$rawCodigo = isset($_GET['codigo']) && is_string($_GET['codigo']) ? trim($_GET['codigo']) : '';
if ($rawCodigo === '') {
    Response::error('El parametro codigo es obligatorio.', 400);
}

$codigo = strtoupper($rawCodigo);
$mode = isset($_GET['mode']) && is_string($_GET['mode']) ? trim($_GET['mode']) : 'codigo';
$baseUrl = isset($_GET['base_url']) && is_string($_GET['base_url']) ? trim($_GET['base_url']) : '';

$payload = $codigo;
if ($mode === 'url') {
    if ($baseUrl === '') {
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $protocol = $isHttps ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
        $scriptDir = dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/api/activos/qr.php'), 3);
        $rootPrefix = ($scriptDir === '/' || $scriptDir === '\\' || $scriptDir === '.') ? '' : rtrim($scriptDir, '/\\');
        $publicPrefix = is_dir(dirname(__DIR__, 2) . '/public') && !str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/')
            ? '/public'
            : '/public';
        $baseUrl = $protocol . '://' . $host . $rootPrefix . $publicPrefix . '/scanner.html';
    }
    $separator = str_contains($baseUrl, '?') ? '&' : '?';
    $payload = $baseUrl . $separator . 'codigo=' . urlencode($codigo);
}

try {
    $result = Builder::create()
        ->writer(new PngWriter())
        ->data($payload)
        ->encoding(new Encoding('UTF-8'))
        ->errorCorrectionLevel(ErrorCorrectionLevel::High)
        ->size(300)
        ->margin(10)
        ->roundBlockSizeMode(RoundBlockSizeMode::Margin)
        ->build();

    $pngBytes = $result->getString();
} catch (Throwable) {
    Response::error('No se pudo generar el codigo QR.', 500);
}

if (($_GET['format'] ?? '') === 'json') {
    Response::success([
        'codigo_activo' => $codigo,
        'qr_payload' => $payload,
        'qr_base64' => 'data:image/png;base64,' . base64_encode($pngBytes),
    ], 'Codigo QR generado.', 200);
}

$safeFileCode = preg_replace('/[^A-Z0-9_-]/', '_', $codigo) ?: 'ACTIVO';
header('Content-Type: image/png');
header('Content-Disposition: inline; filename="QR_' . $safeFileCode . '.png"');
header('Cache-Control: no-store, max-age=0');
echo $pngBytes;
exit;
