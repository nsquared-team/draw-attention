#!/usr/bin/env bash
# The steps of tests/e2e/update.sh, run inside the tests container.
#
# Usage: update.sh <0 for one site, 1 for a network>
set -euo pipefail
fail() { echo "FAIL: $1"; exit 1; }
NETWORK="$1"
# A folder and a table prefix of its own, so runs never meet.
SITE=$(mktemp -d)
TESTS=/var/www/html/wp-content/da-tests
PREFIX=up$(date +%s)_
cp -R /var/www/html/wp-admin /var/www/html/wp-includes /var/www/html/*.php "$SITE/"
rm "$SITE/wp-config.php"
mkdir -p "$SITE/wp-content/plugins" "$SITE/wp-content/themes" "$SITE/wp-content/uploads"
cp -R /var/www/html/wp-content/themes/. "$SITE/wp-content/themes/"
cd "$SITE"
get() { wp --path=/var/www/html config get "$1"; }
wp config create --dbname="$(get DB_NAME)" --dbuser="$(get DB_USER)" --dbpass="$(get DB_PASSWORD)" --dbhost="$(get DB_HOST)" --dbprefix="$PREFIX" --skip-check --quiet
if [ "$NETWORK" = 1 ]; then
  wp core multisite-install --url=http://localhost --title=Update --admin_user=admin --admin_email=a@example.com --skip-email --quiet
  FLAG=--network ON=-network
else
  wp core install --url=http://localhost --title=Update --admin_user=admin --admin_email=a@example.com --skip-email --quiet
  FLAG= ON=
fi
trap 'wp db clean --yes --quiet; rm -rf "$SITE"' EXIT

# One lost connection to WordPress.org gets a second try.
install() { wp plugin install draw-attention --activate$ON --quiet; }
install || install
OLD=$(wp plugin get draw-attention --field=version)
wp eval "
  require '$TESTS/site/sample.php';
  // An image from before shapes, a draft, and the image visitors see.
  \$old = da_test_hotspots();
  unset( \$old[0]['shape'] );
  da_test_image( array( 'post' => array( 'post_title' => 'Oldest' ), 'meta' => array( '_da_hotspots' => \$old ) ) );
  da_test_image( array( 'post' => array( 'post_status' => 'draft' ) ) );
  \$awkward = da_test_hotspots();
  foreach ( da_test_values( 'text' ) as \$text ) {
    \$awkward[] = array( 'title' => \$text, 'description' => \$text ) + \$awkward[0];
  }
  da_test_image( array( 'meta' => array( '_da_hotspots' => \$awkward ) ) );
" --user=admin

# Everything stored, and what a visitor gets: each area, and every word. Tags may change.
data() { wp db query "SELECT ID, post_title, post_status, post_content, post_modified FROM ${PREFIX}posts ORDER BY ID; SELECT post_id, meta_key, meta_value FROM ${PREFIX}postmeta ORDER BY meta_id; SELECT option_name, option_value FROM ${PREFIX}options WHERE option_name LIKE 'da\_%' OR option_name LIKE 'drag-drop%' ORDER BY option_name"; }
page() {
  wp eval '
    $html = do_shortcode( "[drawattention]" );
    preg_match_all( "/<area.*?>/s", $html, $areas );
    foreach ( $areas[0] as $area ) {
      preg_match_all( "/\\s(shape|coords|href|title|target)=([\"\x27]).*?\\2/s", $area, $parts );
      sort( $parts[0] );
      echo "<area", implode( "", $parts[0] ), "\n";
    }
    echo trim( preg_replace( "/\s+/", "\n", wp_strip_all_tags( $html ) ) ), "\n";
  '
}

data >before.data
page >before.page
[ "$(grep -c '<area' before.page)" -gt 10 ] || fail "the sample image does not show on version $OLD"

wp plugin install "$TESTS/build/update.zip" --force --quiet
NEW=$(wp plugin get draw-attention --field=version)
[ "$(wp plugin get draw-attention --field=status)" = "active$ON" ] || fail "the update switched the plugin off"
data >after.data
page >after.page
diff before.data after.data || fail "updating from $OLD to $NEW changed stored data"
diff before.page after.page || fail "updating from $OLD to $NEW changed the page visitors see"

wp plugin deactivate draw-attention $FLAG --quiet
data | diff before.data - || fail "switching the plugin off changed stored data"
wp plugin uninstall draw-attention --quiet
[ ! -e wp-content/plugins/draw-attention ] || fail "the plugin's folder is still there"
data | diff before.data - || fail "deleting the plugin deleted a customer's images"
wp plugin install "$TESTS/build/update.zip" --activate$ON --quiet
page | diff before.page - || fail "the image did not come back when the plugin did"
echo "OK: $OLD to $NEW${FLAG:+ on a network}, off, deleted and back, with every image unchanged"
