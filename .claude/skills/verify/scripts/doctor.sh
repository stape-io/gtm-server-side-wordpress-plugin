#!/usr/bin/env bash
# Read-only: is the e2e store worth driving, and is it running THIS checkout's
# plugin? Prints one line per check; exits 1 on the first failure.
#
# The store's port is 8889 unless WP_BASE_URL names another, or this
# checkout's git-ignored .wp-env.e2e.override.json moves it ({ "port": 8859 }).
# VERIFY_SITE=polylang (or translatepress) checks that matrix site instead
# (.wp-env.e2e.<site>.json and its override), and that fr.localhost on its
# port answers in French.
#
# Usage: [VERIFY_SITE=polylang] .claude/skills/verify/scripts/doctor.sh
set -uo pipefail

root="$( cd "$( dirname "$0" )/../../../.." && pwd -P )"
plugin="$( basename "$root" )"

fail() { echo "FAIL  $*"; exit 1; }
ok() { echo "ok    $*"; }

site="${VERIFY_SITE:-}"
config=".wp-env.e2e${site:+.$site}.json"
[ -f "$root/$config" ] || fail "no $config for VERIFY_SITE=$site"
override_port="$( cd "$root" && node -p 'try { require("./'"${config%.json}"'.override.json").port ?? "" } catch { "" }' 2>/dev/null )"
if [ -n "${WP_BASE_URL:-}" ]; then
	base="${WP_BASE_URL%/}"
	port="$( printf '%s' "$base" | sed -nE 's#^[a-z]+://[^/:]+:([0-9]+).*#\1#p' )"
	[ -n "$port" ] || { case "$base" in https:*) port=443 ;; *) port=80 ;; esac; }
	[ -z "$override_port" ] || [ "$override_port" = "$port" ] ||
		fail "WP_BASE_URL ($base) is on :$port but ${config%.json}.override.json starts the store on :$override_port"
else
	port="${override_port:-8889}"
	base="http://localhost:$port"
fi

docker info >/dev/null 2>&1 || fail "Docker is not running. Start Docker Desktop."

container="$( docker ps --filter publish="$port" --format '{{.Names}}' | head -1 )"
[ -n "$container" ] || fail "nothing listens on :$port. Run: npm run env:e2e${site:+:$site}:start"

source="$( docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/www/html/wp-content/plugins/'"$plugin"'"}}{{.Source}}{{end}}{{end}}' "$container" )"
# Docker Desktop on macOS reports bind mounts from the host as /host_mnt/<path>.
case "$source" in /host_mnt/*) source="${source#/host_mnt}" ;; esac
[ "$source" = "$root" ] || fail ":$port ($container) serves another checkout's plugin (${source:-no wp-content/plugins/$plugin mount}). Stop that store (npm run env:e2e:stop in its checkout) and start this one."
ok ":$port is $container, plugin mounted from this checkout"
[ "$port" = 8889 ] || [ -n "${WP_BASE_URL:-}" ] ||
	echo "note  the store is on :$port. Run journeys with: WP_BASE_URL=$base"

code="$( curl -s -o /dev/null -w '%{http_code}' "$base/shop/" )"
[ "$code" = 200 ] || fail "$base/shop/ answered $code. If the store just started, wait for 'Ready:' in its output."
ok "$base/shop/ answers 200"

if [ -n "$site" ]; then
	lang="$( curl -s --resolve "fr.localhost:$port:127.0.0.1" "http://fr.localhost:$port/" | grep -o '<html[^>]* lang="[^"]*"' | sed -E 's/.*lang="([^"]*)"/\1/' )"
	[ "$lang" = fr-FR ] || fail "http://fr.localhost:$port/ answers in '${lang:-nothing}', not fr-FR. Restart the matrix site: npm run env:e2e:$site:stop && npm run env:e2e:$site:start"
	ok "http://fr.localhost:$port/ resolves and answers in French ($site)"
fi

cd "$root"
info="$( npx wp-env --config="$config" run cli wp eval '
	echo ( is_plugin_active( "'"$plugin"'/gtm-server-side.php" ) ? "active" : "inactive" ), " ",
		get_option( "gtm_server_side_data_layer_ecommerce" ), " ",
		get_option( "gtm_server_side_data_layer_custom_event_name" ), " ",
		( function_exists( "gtm_server_side_e2e_cookie_options" ) ? "helper" : "nohelper" );
' 2>/dev/null | tail -1 )"
read -r active ecommerce custom helper <<<"$info"
[ "$active" = active ] || fail "plugin $plugin is not active ($info)"
[ "$ecommerce" = yes ] || fail "ecommerce data layer is off; bin/wp-env-configure.sh did not run. Run: npm run env:e2e${site:+:$site}:start"
[ "$helper" = helper ] || fail "the e2e helper mu-plugin is not loaded. Run: npm run env:e2e:stop && npm run env:e2e:start"
ok "plugin active, ecommerce data layer on, custom event name: $custom, e2e helper loaded"

version="$( sed -n 's/^ \* Version: *//p' gtm-server-side.php | head -1 )"
ok "plugin version in this checkout: $version, commit $( git rev-parse --short HEAD )$( git diff --quiet || echo ' + uncommitted changes' )"
