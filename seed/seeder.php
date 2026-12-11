<?php

declare(strict_types=1);

use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;

require_once dirname(__DIR__) . '/api/config/database.php';

const TEST_PASSWORD = 'Espeu2026*';

/**
 * @return array<mixed>
 */
function loadSeedFile(string $path): array
{
    if (!is_file($path)) {
        throw new RuntimeException(sprintf('No existe el archivo seed: %s', $path));
    }

    $json = file_get_contents($path);

    if ($json === false) {
        throw new RuntimeException(sprintf('No se pudo leer el archivo seed: %s', $path));
    }

    $documents = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

    if (!is_array($documents)) {
        throw new RuntimeException(sprintf('El archivo seed debe contener un array JSON: %s', $path));
    }

    return $documents;
}

/**
 * Convierte los valores Extended JSON $date a UTCDateTime.
 *
 * @param mixed $value
 * @return mixed
 */
function convertExtendedJsonDates(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }

    if (array_keys($value) === ['$date'] && is_string($value['$date'])) {
        return new UTCDateTime(new DateTimeImmutable($value['$date']));
    }

    foreach ($value as $key => $item) {
        $value[$key] = convertExtendedJsonDates($item);
    }

    return $value;
}

/**
 * @param array<string, mixed> $document
 */
function upsertDocument(Collection $collection, array $document, string $key): void
{
    $keyValue = $document[$key] ?? null;

    if (!is_string($keyValue) || trim($keyValue) === '') {
        throw new InvalidArgumentException(sprintf('El documento no tiene un %s valido.', $key));
    }

    $filter = [$key => $keyValue];
    $createdAt = $document['creado_en'] ?? null;
    $setDocument = $document;

    if ($createdAt instanceof UTCDateTime) {
        unset($setDocument['creado_en']);
    }

    $update = ['$set' => $setDocument];

    if ($createdAt instanceof UTCDateTime) {
        $update['$setOnInsert'] = ['creado_en' => $createdAt];
    }

    $collection->updateOne($filter, $update, ['upsert' => true]);
}

function createUniqueIndex(Collection $collection, string $field): void
{
    $collection->createIndex(
        [$field => 1],
        [
            'name' => sprintf('%s_unique', $field),
            'unique' => true,
        ]
    );
}

try {
    $database = Database::getInstance()->getDatabase();
    $usuarios = $database->selectCollection('usuarios');
    $activos = $database->selectCollection('activos');
    $tickets = $database->selectCollection('tickets');

    createUniqueIndex($usuarios, 'email');
    createUniqueIndex($activos, 'codigo_activo');
    createUniqueIndex($tickets, 'codigo_ticket');

    $createdAt = new UTCDateTime(new DateTimeImmutable('2026-01-05T09:00:00+00:00'));
    $users = [
        [
            'nombre' => 'Administrador Principal',
            'email' => 'admin@espeu.edu.ec',
            'password_hash' => password_hash(TEST_PASSWORD, PASSWORD_BCRYPT),
            'rol' => 'admin_tecnico',
            'activo' => true,
            'creado_en' => $createdAt,
        ],
        [
            'nombre' => 'Tecnico Uno',
            'email' => 'tec1@espeu.edu.ec',
            'password_hash' => password_hash(TEST_PASSWORD, PASSWORD_BCRYPT),
            'rol' => 'admin_tecnico',
            'activo' => true,
            'creado_en' => $createdAt,
        ],
        [
            'nombre' => 'Tecnico Dos',
            'email' => 'tec2@espeu.edu.ec',
            'password_hash' => password_hash(TEST_PASSWORD, PASSWORD_BCRYPT),
            'rol' => 'admin_tecnico',
            'activo' => true,
            'creado_en' => $createdAt,
        ],
        [
            'nombre' => 'Usuario Final',
            'email' => 'usuario@espeu.edu.ec',
            'password_hash' => password_hash(TEST_PASSWORD, PASSWORD_BCRYPT),
            'rol' => 'usuario_final',
            'activo' => true,
            'creado_en' => $createdAt,
        ],
    ];

    foreach ($users as $user) {
        $passwordHash = $user['password_hash'];
        $setDocument = $user;
        unset($setDocument['password_hash']);
        unset($setDocument['creado_en']);

        $usuarios->updateOne(
            ['email' => $user['email']],
            [
                '$set' => $setDocument,
                '$setOnInsert' => [
                    'password_hash' => $passwordHash,
                    'creado_en' => $user['creado_en'],
                ],
            ],
            ['upsert' => true]
        );
    }

    $assetDocuments = loadSeedFile(dirname(__DIR__) . '/seed/activos.json');
    foreach ($assetDocuments as $assetDocument) {
        upsertDocument($activos, convertExtendedJsonDates($assetDocument), 'codigo_activo');
    }

    $ticketDocuments = loadSeedFile(dirname(__DIR__) . '/seed/tickets.json');
    foreach ($ticketDocuments as $ticketDocument) {
        upsertDocument($tickets, convertExtendedJsonDates($ticketDocument), 'codigo_ticket');
    }

    printf("Usuarios: %d\n", $usuarios->countDocuments());
    printf("Activos: %d\n", $activos->countDocuments());
    printf("Tickets: %d\n", $tickets->countDocuments());
    printf("Contraseña de prueba: %s\n", TEST_PASSWORD);
} catch (Throwable $exception) {
    fwrite(STDERR, sprintf("Error al ejecutar el seeder: %s\n", $exception->getMessage()));
    exit(1);
}
