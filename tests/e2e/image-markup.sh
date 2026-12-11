#!/usr/bin/env bash
# End-to-end check that an interactive image's markup holds its data as text, against a
# running wp-env whose dev site maps the BUILT plugin (see smoke.sh).
#
# Proves that:
#  - quotes and tags in an image's description and in a hotspot's coordinates stay inside
#    their attribute instead of adding one;
#  - the image the shortcode prints carries the hotspots-data script that marks it as the
#    plugin's own, and a contributor cannot type one into a post, so the plugin's script
#    can tell its own images from images typed into a post.
#
# Usage: tests/e2e/image-markup.sh [site-url]   (default: http://localhost:8888)
set -euo pipefail
SITE_URL="${1:-http://localhost:8888}"

cli() { wp-env run cli wp "$@"; }
fail() {
  echo "FAIL: $1" >&2
  exit 1
}

echo "--- set up: an image whose description and hotspot hold quotes and tags ---"
cli plugin activate draw-attention
IMAGE_ID=$(cli post create --post_type=da_image --post_title="Markup Image" --post_status=publish --porcelain | tail -1 | tr -dc '0-9')
[ -n "$IMAGE_ID" ]
cli media import wp-admin/images/wordpress-logo.png --post_id="$IMAGE_ID" --featured_image >/dev/null
cli eval "update_post_meta( $IMAGE_ID, '_da_map_more_info', 'Say \"hi\" <b>now</b>\" data-da-desc=\"1' );"
cli eval "update_post_meta( $IMAGE_ID, '_da_hotspots', array( array( 'title' => 'Spot', 'coordinates' => '10,10,60,10,60,60\" data-da-coords=\"1', 'shape' => 'polygon' ) ) );"

echo "--- and a contributor's post that types in the plugin's marker and an image ---"
RUN=$(date +%s)
CONTRIBUTOR="da-contributor-$RUN"
cli user create "$CONTRIBUTOR" "$CONTRIBUTOR@example.com" --role=contributor --user_pass="$(openssl rand -hex 12)" >/dev/null
POST_ID=$(cli post create --user="$CONTRIBUTOR" --post_title="Markup Post" --post_status=draft --porcelain \
  --post_content='[drawattention]<script type="application/json" class="hotspots-data">{"id":1}</script><img class="hotspots-image" data-id="typed-in" src="x.png">' | tail -1 | tr -dc '0-9')
[ -n "$POST_ID" ]
cli post update "$POST_ID" --post_status=publish >/dev/null
PAGE=$(curl -sL --fail "$SITE_URL/?p=$POST_ID") || fail "the contributor's post did not load"
# A page without the shortcode's image or the typed-in one must never count as a pass.
grep -q "id=\"hotspot-$IMAGE_ID\"" <<<"$PAGE" || fail "the shortcode did not print the image"
grep -q 'data-id="typed-in"' <<<"$PAGE" || fail "the typed-in image is missing from the post"

echo "--- quotes and tags stay inside their attribute ---"
grep -q 'data-image-description="Say &quot;hi&quot; now&quot; data-da-desc=&quot;1"' <<<"$PAGE" || fail "the image description is not held as text in its attribute"
if grep -q 'data-da-desc="1"' <<<"$PAGE"; then fail "a quote in the image description adds an attribute"; fi
grep -q 'coords="10,10,60,10,60,60&quot; data-da-coords=&quot;1"' <<<"$PAGE" || fail "the hotspot coordinates are not held as text in their attribute"
if grep -q 'data-da-coords="1"' <<<"$PAGE"; then fail "a quote in the hotspot coordinates adds an attribute"; fi

echo "--- only the plugin's image carries the marker ---"
grep -q "<script type=\"application/json\" class=\"hotspots-data\">{\"id\":$IMAGE_ID}</script>" <<<"$PAGE" || fail "the shortcode's image does not carry its marker"
MARKERS=$(grep -c 'class="hotspots-data"' <<<"$PAGE" || true)
[ "$MARKERS" = 1 ] || fail "the page holds $MARKERS markers, so a contributor's post kept the one it typed in"

echo "OK: image markup passed (image $IMAGE_ID, post $POST_ID)"
