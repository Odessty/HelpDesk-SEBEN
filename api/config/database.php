<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use MongoDB\Client;
use MongoDB\Collection;
use Dotenv\Dotenv;

final class Database
{
    private static ?self $instance = null;
    private \MongoDB\Database $database;

    private function __construct()
    {
        $rootPath = dirname(__DIR__, 2);

        if (is_file($rootPath . '/.env')) {
            Dotenv::createImmutable($rootPath)->safeLoad();
        }

        $uri = $_ENV['MONGODB_URI'] ?? getenv('MONGODB_URI') ?: 'mongodb://localhost:27017';
        $databaseName = $_ENV['MONGODB_DB'] ?? getenv('MONGODB_DB') ?: 'helpdesk_espeu';

        if (!is_string($uri) || trim($uri) === '' || !is_string($databaseName) || trim($databaseName) === '') {
            throw new RuntimeException('La configuracion de MongoDB es invalida.');
        }

        try {
            $client = new Client($uri);
            $client->listDatabases();
            $this->database = $client->selectDatabase($databaseName);
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'No se pudo conectar a MongoDB.',
                0,
                $exception
            );
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function getDatabase(): \MongoDB\Database
    {
        return $this->database;
    }

    public function getCollection(string $name): Collection
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('El nombre de la coleccion no puede estar vacio.');
        }

        return $this->database->selectCollection($name);
    }

    private function __clone(): void
    {
    }
}