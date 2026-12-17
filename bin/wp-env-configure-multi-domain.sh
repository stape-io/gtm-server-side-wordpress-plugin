#!/usr/bin/env bash
#
# Runs inside the wp-env cli container of a matrix site (see
# bin/wp-env-setup.sh). Configures the store as bin/wp-env-configure.sh does
# for the plain e2e site, then activates the site's multilingual plugin and
# makes fr.localhost and de.localhost, on the site's
# port, the domains of its French and German languages, with localhost
# serving the default language, English. Idempotent, like the script before it.
#
# Usage: bin/wp-env-configure-multi-domain.sh polylang|translatepress|wpml
set -euo pipefail

source="${1:?Usage: $0 polylang|translatepress|wpml}"

case "$source" in
	polylang) plugin='polylang' ;;
	translatepress) plugin='translatepress-multilingual' ;;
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

echo "==> $plugin active"
wp plugin activate "$plugin"

echo "==> English on localhost, French on fr.localhost, German on de.localhost"
wp eval-file "bin/multi-domain/$source.php"

wp rewrite flush --hard

echo
echo "Ready: $( wp option get home )/ in English, French and German on fr. and de. of its host"
