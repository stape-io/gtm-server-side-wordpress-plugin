#!/usr/bin/env bash
#
# Runs inside the wp-env cli container of a matrix site (see
# bin/wp-env-setup.sh). Configures the store as bin/wp-env-configure.sh does
# for the plain e2e site, then activates the site's multilingual plugins and
# makes fr.localhost and de.localhost, on the site's
# port, the domains of its French and German languages, with localhost
# serving the default language, English. Idempotent, like the script before it.
#
# Usage: bin/wp-env-configure-multi-domain.sh polylang|translatepress|wpml
set -euo pipefail

source="${1:?Usage: $0 polylang|translatepress|wpml}"

case "$source" in
	polylang) plugins=( polylang ) ;;
	# The free plugin and the paid one, which ships the Multiple Domains add-on.
	translatepress) plugins=( translatepress-multilingual translatepress-developer ) ;;
	wpml)
		echo 'The WPML matrix site needs a licence key; DEV-15182 sets it up.' >&2
		exit 1
		;;
	*)
		echo "Unknown multilingual plugin: $source" >&2
		exit 1
		;;
esac

bash bin/wp-env-configure.sh

echo "==> ${plugins[*]} active"
wp plugin activate "${plugins[@]}"

echo "==> English on localhost, French on fr.localhost, German on de.localhost"
wp eval-file "bin/multi-domain/$source.php"

wp rewrite flush --hard

if [[ "$source" == translatepress ]]; then
	wp eval 'class_exists( "TRP_Multiple_Domains" ) || WP_CLI::error( "The Multiple Domains add-on of TranslatePress Developer is not loaded." );'
fi

echo
echo "Ready: $( wp option get home )/ in English, French and German on fr. and de. of its host"
