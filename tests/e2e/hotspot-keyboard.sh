#!/usr/bin/env bash
# End-to-end check that a keyboard or screen reader visitor can use an interactive
# image's hotspots, against a running wp-env whose dev site maps the BUILT plugin
# (see smoke.sh). Needs Playwright's Chromium (npx playwright install chromium).
#
# Proves that:
#  - a detail image printed from a bare URL carries alt text, from the Media Library
#    when the URL is an attachment's, else empty;
#  - each More Info hotspot is a button with its title as name and an open or closed
#    state, and a URL hotspot is a link (see hotspot-keyboard.mjs for the key presses).
#
# Usage: tests/e2e/hotspot-keyboard.sh [site-url]   (default: http://localhost:8888)
set -euo pipefail
SITE_URL="${1:-http://localhost:8888}"

cli() { wp-env run cli wp "$@"; }
fail() {
  echo "FAIL: $1" >&2
  exit 1
}

echo "--- set up: an image with two More Info hotspots and a URL hotspot, on a page ---"
cli plugin activate draw-attention
IMAGE_ID=$(cli post create --post_type=da_image --post_title="Keyboard Image" --post_status=publish --porcelain | tail -1 | tr -dc '0-9')
[ -n "$IMAGE_ID" ]
cli media import wp-admin/images/wordpress-logo.png --post_id="$IMAGE_ID" --featured_image >/dev/null
# The border settings an image saved from its edit screen always has.
cli post meta update "$IMAGE_ID" _da_map_border_width 2 >/dev/null
cli post meta update "$IMAGE_ID" _da_map_border_opacity 0.8 >/dev/null
# A second attachment, with alt text, used as a detail image known only by its URL.
DETAIL_ID=$(cli media import wp-admin/images/w-logo-blue.png --porcelain | tail -1 | tr -dc '0-9')
[ -n "$DETAIL_ID" ]
cli post meta update "$DETAIL_ID" _wp_attachment_image_alt "Detail alt text" >/dev/null
cli eval "update_post_meta( $IMAGE_ID, '_da_hotspots', array(
  array( 'title' => 'Alpha spot', 'description' => 'Alpha text', 'coordinates' => '10,10,60,10,60,60', 'shape' => 'polygon', 'detail_image' => wp_get_attachment_url( $DETAIL_ID ) ),
  array( 'title' => 'Beta spot', 'description' => 'Beta text', 'coordinates' => '70,10,120,10,120,60', 'shape' => 'polygon', 'detail_image' => 'https://example.com/not-an-attachment.png', 'detail_image_id' => 999999 ),
  array( 'title' => 'Gamma link', 'coordinates' => '130,10,180,10,180,60', 'shape' => 'polygon', 'action' => 'url', 'action-url-url' => 'https://example.com/' ),
  array( 'title' => '', 'description' => 'Untitled text', 'coordinates' => '190,10,240,10,240,60', 'shape' => 'polygon' ),
) );"
PAGE_ID=$(cli post create --post_type=page --post_title="Keyboard Page" --post_status=publish --post_content="[drawattention ID=$IMAGE_ID]" --porcelain | tail -1 | tr -dc '0-9')
[ -n "$PAGE_ID" ]
PAGE_URL="$SITE_URL/?page_id=$PAGE_ID"

echo "--- a detail image printed from a URL carries alt text ---"
body=$(curl -sL --fail "$PAGE_URL") || fail "the page that embeds the shortcode did not load"
thumbs=$(grep -o '<img[^>]*not-an-attachment[^>]*>\|<img[^>]*w-logo-blue[^>]*>' <<<"$body" || true)
[ -n "$thumbs" ] || fail "no detail image was printed"
grep '<img[^>]*w-logo-blue' <<<"$thumbs" | grep -q 'alt="Detail alt text"' ||
  fail "the attachment's detail image lost its alt text: $thumbs"
grep '<img[^>]*not-an-attachment' <<<"$thumbs" | grep -q 'alt=""' ||
  fail "the detail image with no attachment has no alt attribute: $thumbs"

echo "--- hotspots work with the keyboard and name their role and state ---"
node "$(dirname "$0")/hotspot-keyboard.mjs" "$PAGE_URL"

echo "PASS: hotspots are usable by keyboard and screen reader"
