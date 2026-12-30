#!/usr/bin/env bash
# Moodle sites for the tests, on a Linux host with Docker and git. All containers use the host network.
#
#   site.sh up [VERSION]        download Moodle, start the sites and install them with the plugin
#   site.sh deploy [VERSION]    copy the plugin into the sites and upgrade them
#   site.sh phpunit [VERSION]   run the unit tests of the plugin and the privacy tests of Moodle
#   site.sh sql VERSION SQL     run one SQL command on a site
#   site.sh down                remove the containers and their data (the Moodle code stays in SITE_SRC)
#
# VERSION is 4.5, 5.1, 5.2 or 5.3. Without it, the command works on all of them at the same time.
# Settings: SITE_NAME (default tm-moodle), SITE_PORT (default 18602), SITE_SRC (default ~/.cache/tm-moodle).
# MariaDB gets SITE_PORT, PostgreSQL the next port. The sites get SITE_PORT + 9 to SITE_PORT + 12.
set -euo pipefail

NAME=${SITE_NAME:-tm-moodle}
PORT=${SITE_PORT:-18602}
SRC=${SITE_SRC:-$HOME/.cache/tm-moodle}
ONLY=${2:-}
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
# Version, port, branch, PHP, database, web root.
SITES=(
	"4.5 $((PORT + 9)) MOODLE_405_STABLE 8.1 mariadb ."
	"5.1 $((PORT + 10)) MOODLE_501_STABLE 8.3 pgsql public"
	"5.2 $((PORT + 11)) MOODLE_502_STABLE 8.3 mariadb public"
	"5.3 $((PORT + 12)) MOODLE_503_STABLE 8.4 pgsql public"
)

each() {
	local site pids=() failed=0
	for site in "${SITES[@]}"; do
		[ -z "$ONLY" ] || [ "$ONLY" = "${site%% *}" ] || continue
		# shellcheck disable=SC2086
		"$1" $site 2>&1 | sed "s/^/[${site%% *}] /" &
		pids+=($!)
	done
	for pid in "${pids[@]}"; do wait "$pid" || failed=1; done
	return "$failed"
}

copy() {
	mkdir -p "$SRC/$1/$2/payment/gateway/turmite"
	rsync -a --delete --exclude .git --exclude node_modules --exclude tests/e2e --exclude dist "$ROOT/" "$SRC/$1/$2/payment/gateway/turmite/"
}

run() { docker exec -u www-data -w /var/www/html "$NAME-$1" "${@:2}"; }

config() {
	local host=$PORT prefix=m${1/./}
	[ "$3" = mariadb ] || host=$((PORT + 1))
	cat >"$SRC/$1/config.php" <<-PHP
		<?php
		unset(\$CFG);
		global \$CFG;
		\$CFG = new stdClass();
		\$CFG->dbtype = '$3';
		\$CFG->dblibrary = 'native';
		\$CFG->dbhost = '127.0.0.1';
		\$CFG->dbname = '$prefix';
		\$CFG->dbuser = '$([ "$3" = mariadb ] && echo root || echo moodle)';
		\$CFG->dbpass = 'moodle';
		\$CFG->prefix = 'mdl_';
		\$CFG->dboptions = ['dbport' => $host, 'dbcollation' => 'utf8mb4_unicode_ci'];
		\$CFG->wwwroot = 'http://localhost:$2';
		\$CFG->dataroot = '/var/www/moodledata';
		\$CFG->admin = 'admin';
		\$CFG->phpunit_dbname = 'u${prefix#m}';
		\$CFG->phpunit_prefix = 'phpu_';
		\$CFG->phpunit_dataroot = '/var/www/phpunitdata';
		\$CFG->curlsecurityblockedhosts = '';
		\$CFG->curlsecurityallowedport = '';
		\$CFG->debug = 32767;
		\$CFG->debugdisplay = 1;
		\$CFG->noemailever = true;
		require_once(__DIR__ . '/lib/setup.php');
	PHP
}

up() {
	[ -d "$SRC/$1/.git" ] || git clone -q --depth 1 -b "$3" https://github.com/moodle/moodle.git "$SRC/$1"
	copy "$1" "$6"
	config "$1" "$2" "$5"
	docker rm -fv "$NAME-$1" >/dev/null 2>&1 || true
	create "$5" "m${1/./}"
	docker run -d --label fleet=1 --name "$NAME-$1" --network host -v "$SRC/$1:/var/www/html" -v "$SRC/composer.phar:/composer.phar:ro" --tmpfs /var/www/phpunitdata:mode=1777 \
		-e APACHE_DOCUMENT_ROOT="/var/www/html/$6" "moodlehq/moodle-php-apache:$4" bash -c \
		"sed -i 's/^Listen 80\$/Listen 127.0.0.1:$2/' /etc/apache2/ports.conf; sed -i 's/:80>/:$2>/' /etc/apache2/sites-available/*.conf; exec apache2-foreground" >/dev/null
	docker exec "$NAME-$1" git config --system --add safe.directory '*'
	docker exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -w /var/www/html "$NAME-$1" php /composer.phar install -q --no-interaction --no-progress
	run "$1" php admin/cli/install_database.php --agree-license --adminuser=admin --adminpass=turmite-testbed-only \
		--adminemail=admin@example.com --fullname='Test site' --shortname=test | tail -2
}

databases() {
	docker container inspect "$NAME-mariadb" >/dev/null 2>&1 || docker run -d --label fleet=1 --name "$NAME-mariadb" --network host --tmpfs /var/lib/mysql \
		-e MARIADB_ROOT_PASSWORD=moodle mariadb:11.4 --port="$PORT" --bind-address=127.0.0.1 --innodb-flush-log-at-trx-commit=0 >/dev/null
	docker container inspect "$NAME-pgsql" >/dev/null 2>&1 || docker run -d --label fleet=1 --name "$NAME-pgsql" --network host --tmpfs /var/lib/postgresql \
		-e POSTGRES_USER=moodle -e POSTGRES_PASSWORD=moodle -e POSTGRES_DB=moodle postgres:18 \
		postgres -p "$((PORT + 1))" -c listen_addresses=127.0.0.1 -c fsync=off -c max_locks_per_transaction=256 >/dev/null
	for _ in $(seq 60); do
		sql mariadb 'select 1' >/dev/null 2>&1 && sql pgsql 'select 1' >/dev/null 2>&1 && return
		sleep 1
	done
	echo 'The databases do not answer.' >&2
	return 1
}

deploy() {
	copy "$1" "$6"
	run "$1" php admin/cli/upgrade.php --non-interactive | tail -1
	run "$1" php admin/cli/purge_caches.php
}

phpunit() {
	copy "$1" "$6"
	config "$1" "$2" "$5"
	local dir='' user show=(--display-warnings --display-deprecations --display-phpunit-deprecations)
	[ "$1" != 4.5 ] || show=(--verbose)
	user=$(id -u):$(id -g)
	[ "$6" = . ] || dir=$6/
	run() { docker exec -u "$user" -w /var/www/html "$NAME-$1" "${@:2}"; }
	docker exec "$NAME-$1" chmod -R a+rwX /var/www/moodledata
	# Moodle does not see a change of db/install.php, so new installation files get a new test database.
	local hash
	hash=$(cat "$ROOT"/version.php "$ROOT"/db/* | sha256sum)
	if [ "$(cat "$SRC/$1.installed" 2>/dev/null)" != "$hash" ] || ! sql "$5" 'select 1' "u${1/./}" >/dev/null 2>&1; then
		create "$5" "u${1/./}"
		docker exec "$NAME-$1" find /var/www/phpunitdata -mindepth 1 -delete
	fi
	run "$1" php "${dir}admin/tool/phpunit/cli/init.php" --disable-composer >/tmp/"$NAME-$1".init 2>&1 || { tail -20 /tmp/"$NAME-$1".init; return 1; }
	echo "$hash" >"$SRC/$1.installed"
	run "$1" vendor/bin/phpunit --no-coverage --fail-on-warning "${show[@]}" --testsuite paygw_turmite_testsuite
	run "$1" vendor/bin/phpunit --no-coverage --filter paygw_turmite "${dir}privacy/tests/privacy/provider_test.php"
}

sql() { # DATABASE SQL
	if [ "$1" = mariadb ]; then
		docker exec "$NAME-mariadb" mariadb -h127.0.0.1 -P"$PORT" -uroot -pmoodle -N "${3:-mysql}" -e "$2"
	else
		docker exec "$NAME-pgsql" psql -q -h 127.0.0.1 -p "$((PORT + 1))" -U moodle "${3:-moodle}" -Atc "$2"
	fi
}

create() { # DATABASE NAME
	sql "$1" "drop database if exists $2"
	sql "$1" "create database $2$([ "$1" = pgsql ] || echo ' character set utf8mb4 collate utf8mb4_unicode_ci')"
}

site_sql() { sql "$5" "$QUERY" "m${1/./}"; }

remove() { docker rm -fv "$NAME-$1" >/dev/null 2>&1 || true; }

case ${1:-} in
up)
	mkdir -p "$SRC"
	[ -f "$SRC/composer.phar" ] || curl -fsSL -o "$SRC/composer.phar" https://getcomposer.org/download/latest-stable/composer.phar
	databases
	each up
	;;
deploy) each deploy ;;
phpunit) each phpunit ;;
sql)
	QUERY=${3:?SQL}
	for site in "${SITES[@]}"; do
		# shellcheck disable=SC2086
		[ "$ONLY" != "${site%% *}" ] || site_sql $site
	done
	;;
down)
	each remove
	docker rm -fv "$NAME-mariadb" "$NAME-pgsql" >/dev/null 2>&1 || true
	;;
*)
	sed -n '2,14p' "$0"
	exit 2
	;;
esac
