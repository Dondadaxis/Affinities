#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Kernel;
use App\Tests\TestOwner;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

/*
 * Outil interne du script de tests fonctionnels.
 * Les opérations create/drop exigent le nom exact et, pour drop, la preuve de création.
 */
$command = $argv[1] ?? '';
$commands = ['resolve', 'current', 'exists', 'create', 'drop'];

if (!in_array($command, $commands, true)) {
    fwrite(STDERR, "Usage : php tests/database-tool.php ".implode('|', $commands).PHP_EOL);
    exit(2);
}

try {
    $kernel = new Kernel('test', false);
    $kernel->boot();
    $connection = $kernel->getContainer()->get('doctrine')->getConnection();
    $database = (string) ($connection->getParams()['dbname'] ?? '');
    TestOwner::assertConfiguration($database);

    $serverConnection = static function () use ($connection) {
        $params = $connection->getParams();
        unset($params['dbname'], $params['url']);

        return DriverManager::getConnection($params);
    };

    $exists = static function () use ($serverConnection, $database): bool {
        $server = $serverConnection();

        return (bool) $server->fetchOne(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?',
            [$database]
        );
    };

    switch ($command) {
        case 'resolve':
            echo $database.PHP_EOL;
            break;
        case 'current':
            TestOwner::assertOwned($database);
            $current = $connection->fetchOne('SELECT DATABASE()');
            if ($current !== $database) {
                throw new RuntimeException(sprintf('Connexion à une base inattendue : %s.', (string) $current));
            }
            echo $current.PHP_EOL;
            break;
        case 'exists':
            echo $exists() ? 'yes'.PHP_EOL : 'no'.PHP_EOL;
            break;
        case 'create':
            if ($exists()) {
                throw new RuntimeException(sprintf('Refus d’utiliser une base existante : %s.', $database));
            }
            $server = $serverConnection();
            $created = false;
            try {
                $server->executeStatement(sprintf('CREATE DATABASE `%s` CHARACTER SET utf8mb4', $database));
                $created = true;
                TestOwner::create($database);
            } catch (Throwable $exception) {
                if ($created) {
                    try {
                        $server->executeStatement(sprintf('DROP DATABASE `%s`', $database));
                    } catch (Throwable $cleanupException) {
                        throw new RuntimeException(
                            'Création annulée, mais suppression de secours impossible : '.$cleanupException->getMessage(),
                            0,
                            $exception
                        );
                    }
                }
                throw $exception;
            }
            echo $database.PHP_EOL;
            break;
        case 'drop':
            TestOwner::assertOwned($database);
            if (!$exists()) {
                TestOwner::remove($database);
                echo 'absent'.PHP_EOL;
                break;
            }

            TestOwner::assertOwned($database);
            $server = $serverConnection();
            $server->executeStatement(sprintf('DROP DATABASE `%s`', $database));
            TestOwner::remove($database);
            echo $database.PHP_EOL;
            break;
    }
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}
