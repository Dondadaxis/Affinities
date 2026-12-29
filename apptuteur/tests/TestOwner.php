<?php

declare(strict_types=1);

namespace App\Tests;

final class TestOwner
{
    public static function assertConfiguration(string $database): void
    {
        self::validateDatabase($database);
        $expected = getenv('EXPECTED_TEST_DATABASE');
        if (!is_string($expected) || $expected === '' || !hash_equals($expected, $database)) {
            throw new \RuntimeException(sprintf('Base résolue inattendue : %s.', $database));
        }
        self::token();
    }

    public static function create(string $database): void
    {
        self::assertConfiguration($database);
        $path = self::path($database);
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new \RuntimeException('Impossible de créer le répertoire de propriété des tests.');
        }

        $handle = @fopen($path, 'x');
        if ($handle === false) {
            throw new \RuntimeException(sprintf('Un fichier de propriété existe déjà pour %s.', $database));
        }

        try {
            $json = json_encode(
                ['database' => $database, 'token' => self::token()],
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            );
            if (fwrite($handle, $json) !== strlen($json)) {
                throw new \RuntimeException('Écriture incomplète du fichier de propriété.');
            }
            $closed = fclose($handle);
            $handle = null;
            if (!$closed) {
                throw new \RuntimeException('Fermeture impossible du fichier de propriété.');
            }
            if (!chmod($path, 0600)) {
                throw new \RuntimeException('Permissions impossibles sur le fichier de propriété.');
            }
        } catch (\Throwable $exception) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            @unlink($path);
            throw $exception;
        }
    }

    public static function assertOwned(string $database): void
    {
        self::assertConfiguration($database);
        $path = self::path($database);
        if (!is_file($path)) {
            throw new \RuntimeException(sprintf('Preuve de création absente pour %s.', $database));
        }

        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new \RuntimeException(sprintf('Fichier de propriété illisible pour %s.', $database));
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Fichier de propriété JSON invalide.', 0, $exception);
        }

        $token = self::token();
        if (
            !is_array($data)
            || ($data['database'] ?? null) !== $database
            || !isset($data['token'])
            || !is_string($data['token'])
            || !hash_equals($token, $data['token'])
        ) {
            throw new \RuntimeException(sprintf('Preuve de propriété invalide pour %s.', $database));
        }
    }

    public static function remove(string $database): void
    {
        self::assertOwned($database);
        $path = self::path($database);
        if (!@unlink($path)) {
            throw new \RuntimeException(sprintf('Suppression impossible du fichier de propriété pour %s.', $database));
        }
    }

    public static function path(string $database): string
    {
        self::validateDatabase($database);

        return dirname(__DIR__).'/var/affinites-test-owner-'.$database.'.json';
    }

    private static function token(): string
    {
        $token = getenv('TEST_OWNER_TOKEN');
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            throw new \RuntimeException('TEST_OWNER_TOKEN doit contenir 64 caractères hexadécimaux.');
        }

        return $token;
    }

    private static function validateDatabase(string $database): void
    {
        if (strlen($database) > 64 || preg_match('/^symfony_db_affinites_test_[A-Za-z0-9_]+$/D', $database) !== 1) {
            throw new \RuntimeException('Le nom de base doit respecter le préfixe jetable et la limite MySQL de 64 caractères.');
        }
    }
}
