#!/usr/bin/env bash
# End-to-end check that the HTML in a hotspot's Description and in the image's Default More
# Info survives saving, against a running wp-env whose dev site maps the BUILT plugin (see
# smoke.sh).
#
# Saves an image twice through the request its edit screen's Update button sends, the second
# time with what the first save stored, as an owner saving again would. Proves that:
#  - a div with a class, an id and a style, and a link to an https address, keep exactly the
#    markup typed in, in a hotspot's Description and in the Default More Info;
#  - a caption shortcode keeps its wrapper, its text, and its image's address and width;
#  - script tags and event attributes are still removed;
#  - a hotspot with no Description still saves as empty, and the save prints no PHP warning;
#  - the image's page links to the full address.
#
# Usage: tests/e2e/hotspot-html-save.sh [site-url]   (default: http://localhost:8888)
set -euo pipefail
SITE_URL="${1:-http://localhost:8888}"
JAR=$(mktemp)
trap 'rm -f "$JAR"' EXIT

DIV='<div class="testcontainer" id="test" style="color:red">Test</div>'
LINK='<a href="https://example.com/page">Test link</a>'
CAPTION='[caption id="" align="aligncenter" width="1010"]<img src="https://example.com/photo.jpg" width="1010" /> Caption text[/caption]'
UNSAFE='<p onclick="alert(1)">Unsafe</p><script>alert(2)</script>'

cli() { wp-env run cli wp "$@"; }
fail() {
  echo "FAIL: $1" >&2
  exit 1
}
# What the image stores: hotspot N's Description (counted from 0), or "more-info".
stored() {
  local php
  if [ "$1" = more-info ]; then
    php="echo 'VALUE:' . get_post_meta( $IMAGE_ID, '_da_map_more_info', true );"
  else
    php="\$h = get_post_meta( $IMAGE_ID, '_da_hotspots', true ); echo 'VALUE:' . ( \$h[$1]['description'] ?? '' );"
  fi
  cli eval "$php" | sed -n 's/^VALUE://p'
}
# Reads a hidden field's value from the edit screen.
form_value() { sed -n "s/.*name=\"$1\" value=\"\([^\"]*\)\".*/\1/p" <<<"$SCREEN" | head -1; }
# Saves the image as its edit screen's Update button does. Arguments: the five hotspot
# Descriptions in order, then the Default More Info.
save_image() {
  local fields=() i=0 description status
  SCREEN=$(curl -s -b "$JAR" "$SITE_URL/wp-admin/post.php?post=$IMAGE_ID&action=edit")
  grep -q 'name="nonce_CMB2phpfield_group"' <<<"$SCREEN" || fail "the image's edit screen did not load"
  for description in "${@:1:5}"; do
    fields+=(--data-urlencode "_da_hotspots[$i][coordinates]=$((i * 10 + 5)),5,$((i * 10 + 10)),5,$((i * 10 + 10)),10")
    fields+=(--data-urlencode "_da_hotspots[$i][shape]=polygon")
    fields+=(--data-urlencode "_da_hotspots[$i][title]=Hotspot $((i + 1))")
    fields+=(--data-urlencode "_da_hotspots[$i][description]=$description")
    i=$((i + 1))
  done
  # A save redirects back to the edit screen. A PHP warning printed first would stop that.
  status=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" \
    -d action=editpost -d originalaction=editpost -d post_type=da_image -d "post_ID=$IMAGE_ID" \
    -d post_status=publish -d original_post_status=publish -d save=Update \
    --data-urlencode "_wpnonce=$(form_value _wpnonce)" \
    --data-urlencode "nonce_CMB2phpfield_group=$(form_value nonce_CMB2phpfield_group)" \
    --data-urlencode "nonce_CMB2phpmoreinfo_metabox=$(form_value nonce_CMB2phpmoreinfo_metabox)" \
    --data-urlencode "_da_map_more_info=$6" \
    "${fields[@]}" "$SITE_URL/wp-admin/post.php")
  [ "$status" = 302 ] || fail "the save answered $status instead of going back to the edit screen"
}
expect_same() {
  local got
  got=$(stored "$1")
  [ "$got" = "$2" ] || fail "$3 (stored: $got)"
}
expect_has() {
  grep -qF -- "$2" <<<"$1" || fail "$3 (stored: $1)"
}

echo "--- set up: a published image on a page, and an administrator signed in ---"
cli plugin activate draw-attention
IMAGE_ID=$(cli post create --post_type=da_image --post_title="HTML Save Image" --post_status=publish --porcelain | tail -1 | tr -dc '0-9')
[ -n "$IMAGE_ID" ]
cli media import wp-admin/images/wordpress-logo.png --post_id="$IMAGE_ID" --featured_image >/dev/null
# The shortcode shows the newest image, which is this one.
PAGE_ID=$(cli post create --post_type=page --post_title="HTML Save Page" --post_status=publish --post_content="[drawattention]" --porcelain | tail -1 | tr -dc '0-9')
[ -n "$PAGE_ID" ]
curl -s -o /dev/null -c "$JAR" -b "wordpress_test_cookie=WP+Cookie+check" \
  -d "log=admin" -d "pwd=password" -d "wp-submit=Log+In" -d "testcookie=1" "$SITE_URL/wp-login.php"
grep -q "wordpress_logged_in" "$JAR" || fail "could not log in as admin"

save_image "$DIV" "$LINK" "$CAPTION" "$UNSAFE" "" "$DIV"
for save in 1 2; do
  echo "--- after save $save ---"
  expect_same 0 "$DIV" "hotspot 1 keeps its HTML after save $save"
  expect_same 1 "$LINK" "hotspot 2 keeps its link after save $save"
  expect_same more-info "$DIV" "the Default More Info keeps its HTML after save $save"
  caption=$(stored 2)
  expect_has "$caption" '[caption id="" align="aligncenter" width="1010"]' "hotspot 3 keeps its caption wrapper after save $save"
  expect_has "$caption" 'src="https://example.com/photo.jpg"' "hotspot 3 keeps its image's address after save $save"
  expect_has "$caption" 'width="1010"' "hotspot 3 keeps its image's width after save $save"
  expect_has "$caption" 'Caption text[/caption]' "hotspot 3 keeps its caption text after save $save"
  unsafe=$(stored 3)
  expect_has "$unsafe" '<p>Unsafe</p>' "hotspot 4 keeps its text after save $save"
  ! grep -qiE '<script|onclick' <<<"$unsafe" || fail "hotspot 4 kept a script or an event attribute after save $save (stored: $unsafe)"
  expect_same 4 "" "hotspot 5 stays empty after save $save"
  echo "ok"
  # The second save sends back what the edit screen now shows.
  [ "$save" = 2 ] || save_image "$(stored 0)" "$(stored 1)" "$caption" "$unsafe" "$(stored 4)" "$(stored more-info)"
done

echo "--- the image's page links to the full address ---"
page=$(curl -sL --fail "$SITE_URL/?page_id=$PAGE_ID") || fail "the image's page did not load"
# A page without this image must never count as a pass.
grep -q "id=\"hotspot-$IMAGE_ID\"" <<<"$page" || fail "the page does not show the image"
grep -qF 'href="https://example.com/page"' <<<"$page" || fail "the image's page does not link to https://example.com/page"

echo "OK: hotspot HTML save passed (image $IMAGE_ID, page $PAGE_ID)"
