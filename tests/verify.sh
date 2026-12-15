#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
bash scripts/build.sh

project="materiels-wp-test-$(date +%s)-$$"
export DB_NAME=wordpress DB_USER=wordpress WP_TABLE_PREFIX=mwp_test_
export DB_PASSWORD="db-$project" DB_ROOT_PASSWORD="root-$project"
export WP_PORT="${MATERIELS_TEST_PORT:-8097}"
url="http://127.0.0.1:$WP_PORT"
password="admin-$project"

stack() {
    docker compose --env-file .env.example -p "$project" -f compose.yaml -f tests/compose.release.yaml "$@"
}
wp() {
    stack run --rm --no-deps wpcli "$@"
}
cleanup() {
    status=$?
    if [[ $status != 0 ]]; then
        stack logs --tail=40 wordpress db >&2 || true
    fi
    stack down --volumes >&2
}
trap cleanup EXIT

stack config --quiet
stack up -d --wait
wp core install --url="$url" --title=MaterielsWP --admin_user=mwp-wp-admin \
    --admin_email=admin@example.test --admin_password="$password" --skip-email
wp core version
stack exec -T wordpress php -r 'echo "PHP ", PHP_VERSION, PHP_EOL;'
stack exec -T db mariadb --version
wp plugin install /packages/materiels-wp.zip --activate
wp plugin is-active materiels-wp
stack exec -T wordpress find wp-content/plugins/materiels-wp -name '*.php' -exec php -l '{}' ';'

fixtures="$(wp eval-file /tests/fixtures.php "$password")"
wp eval-file /tests/availability.php
wp eval-file /tests/calendar-hours.php
wp eval-file /tests/fixtures.php legacy
wp eval-file /tests/fixtures.php retained
wp eval-file /tests/fixtures.php race
wp eval-file /tests/fixtures.php pickup
python3 tests/http_access.py "$url" "$password" "$fixtures"

page_id="$(python3 -c 'import json, sys; print(json.loads(sys.argv[1])["page"])' "$fixtures")"
before="$(wp eval-file /tests/fixtures.php snapshot "$page_id")"

# Replace the plugin files with the release archive while preserving the database.
wp plugin install /packages/materiels-wp.zip --force
wp plugin is-active materiels-wp
[[ "$(wp eval-file /tests/fixtures.php snapshot "$page_id")" == "$before" ]]
printf 'Remplacement par le ZIP · tables, photo, profils et page identiques\n'

wp plugin deactivate materiels-wp
wp plugin is-installed materiels-wp
if wp plugin is-active materiels-wp; then
    printf 'Le plugin devrait être désactivé.\n' >&2
    exit 1
fi
[[ "$(wp eval-file /tests/fixtures.php snapshot "$page_id")" == "$before" ]]
wp plugin activate materiels-wp
[[ "$(wp eval-file /tests/fixtures.php snapshot "$page_id")" == "$before" ]]
printf 'Désactivation et réactivation · tables, photo, profils et page identiques\n'

wp plugin uninstall materiels-wp --deactivate
[[ "$(wp eval-file /tests/fixtures.php snapshot "$page_id")" == "$before" ]]
wp plugin install /packages/materiels-wp.zip --activate
wp plugin is-active materiels-wp
[[ "$(wp eval-file /tests/fixtures.php snapshot "$page_id")" == "$before" ]]
wp eval-file /tests/fixtures.php journal_retained
printf 'Suppression et réinstallation · tables, photo, profils et page identiques\n'
printf 'Archive vérifiée · dist/materiels-wp.zip\n'
