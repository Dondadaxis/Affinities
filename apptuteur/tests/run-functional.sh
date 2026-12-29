#!/usr/bin/env bash
set -euo pipefail

# Pilote les tests sur une base jetable unique, créée puis supprimée automatiquement.
# TEST_ADMIN_DATABASE_URL doit uniquement servir à administrer les bases de test.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

if [[ ! -f vendor/bin/phpunit ]]; then
    printf '%s\n' 'PHPUnit est absent : installer les dépendances de développement avec Composer.' >&2
    exit 1
fi

BASE_DATABASE_URL="${TEST_ADMIN_DATABASE_URL:-}"
if [[ -z "$BASE_DATABASE_URL" ]]; then
    printf '%s\n' 'TEST_ADMIN_DATABASE_URL doit fournir un compte MySQL autorisé à créer et supprimer uniquement les bases jetables de test.' >&2
    exit 1
fi

TEST_TOKEN="_$(php -r 'echo bin2hex(random_bytes(8));')_$(date -u +%Y%m%d%H%M%S)"
TEST_OWNER_TOKEN="$(php -r 'echo bin2hex(random_bytes(32));')"
TEST_DATABASE_URL="$(BASE_DATABASE_URL="$BASE_DATABASE_URL" php -r 'require "vendor/autoload.php"; echo App\Tests\TestDatabaseUrl::jetable(getenv("BASE_DATABASE_URL"));')"

export APP_ENV=test
export APP_DEBUG=1
export TEST_TOKEN
export TEST_OWNER_TOKEN
export DATABASE_URL="$TEST_DATABASE_URL"
export EXPECTED_TEST_DATABASE="symfony_db_affinites_test${TEST_TOKEN}"

# Retourne 0 si la base existe, 1 si elle est absente, 2 si son état est inconnu.
database_exists() {
    local output
    if ! output="$(php tests/database-tool.php exists)"; then
        printf 'Impossible de vérifier l’existence de la base jetable.\n' >&2
        return 2
    fi

    case "$output" in
        yes) return 0 ;;
        no) return 1 ;;
        *)
            printf 'Réponse inattendue lors de la vérification de la base : %s\n' "$output" >&2
            return 2
            ;;
    esac
}

RESOLVED_DB="$(php tests/database-tool.php resolve)"
if [[ "$RESOLVED_DB" != "$EXPECTED_TEST_DATABASE" ]]; then
    printf 'Nom résolu inattendu : %s\n' "$RESOLVED_DB" >&2
    exit 1
fi
printf 'Base jetable résolue : %s\n' "$RESOLVED_DB"

EXISTS_STATUS=0
database_exists || EXISTS_STATUS=$?
case "$EXISTS_STATUS" in
    0)
        printf 'Refus d’utiliser une base existante : %s\n' "$RESOLVED_DB" >&2
        exit 1
        ;;
    1) ;;
    *) exit "$EXISTS_STATUS" ;;
esac

CREATED=0
cleanup() {
    STATUS=$?
    trap - EXIT
    set +e
    if [[ "$CREATED" -eq 1 ]]; then
        printf 'Suppression de la base jetable : %s\n' "$RESOLVED_DB"
        php tests/database-tool.php drop || STATUS=1
        EXISTS_STATUS=0
        database_exists || EXISTS_STATUS=$?
        if [[ "$EXISTS_STATUS" -eq 0 ]]; then
            printf 'La base jetable existe encore : %s\n' "$RESOLVED_DB" >&2
            STATUS=1
        elif [[ "$EXISTS_STATUS" -eq 1 ]]; then
            printf 'Base jetable supprimée : %s\n' "$RESOLVED_DB"
        else
            printf 'Suppression non confirmée, état de la base inconnu : %s\n' "$RESOLVED_DB" >&2
            STATUS=1
        fi
    fi
    exit "$STATUS"
}
trap cleanup EXIT

php tests/database-tool.php create
CREATED=1
CURRENT_DB="$(php tests/database-tool.php current)"
if [[ "$CURRENT_DB" != "$RESOLVED_DB" ]]; then
    printf 'Connexion inattendue : %s\n' "$CURRENT_DB" >&2
    exit 1
fi
printf 'Connexion vérifiée sur : %s\n' "$CURRENT_DB"

php bin/console doctrine:migrations:migrate --no-interaction --no-ansi
php bin/console doctrine:schema:validate --no-ansi
php vendor/bin/phpunit --configuration phpunit.xml.dist
