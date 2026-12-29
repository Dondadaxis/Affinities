<?php

declare(strict_types=1);

namespace App\Tests;

final class TestDatabaseUrl
{
    public static function jetable(string $adminUrl): string
    {
        $url = parse_url($adminUrl);
        if (
            $url === false
            || ($url['scheme'] ?? '') !== 'mysql'
            || !isset($url['host'], $url['user'])
        ) {
            throw new \InvalidArgumentException('URL MySQL d’administration invalide.');
        }

        $query = [];
        parse_str($url['query'] ?? '', $query);
        $auth = rawurlencode(rawurldecode($url['user']));
        if (isset($url['pass'])) {
            $auth .= ':'.rawurlencode(rawurldecode($url['pass']));
        }

        $target = sprintf(
            'mysql://%s@%s:%d/symfony_db_affinites',
            $auth,
            $url['host'],
            $url['port'] ?? 3306
        );
        if ($query !== []) {
            $target .= '?'.http_build_query($query);
        }

        return $target;
    }
}
