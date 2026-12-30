#!/usr/bin/env bash
# NIJ Check Tool: three pages, content in the templates.
#   /nij-check-tool/              template-j5-nij-hub.php       hub
#   /nij-check-tool/list-lookup/  template-j5-nij-check.php     tool 1, NIJ List Lookup
#   /nij-check-tool/notices/      template-j5-nij-notices.php   tool 2, NIJ Notice Board
# Creates each page or updates it when it exists. The hub first went live as /nij-checker/;
# this renames that page to /nij-check-tool/ (the theme redirects the old address).
# Rank Math title, description and focus keyword are set here. Prints each page ID and URL.
#
# Run as root on the storefront server:
#   bash tools/nij-check-apply.sh draft     pages stay or become drafts
#   bash tools/nij-check-apply.sh           pages are published
set -uo pipefail
SITE=/home/j5rescue/htdocs/j5rescue.com
STATUS="${1:-publish}"
[ "$STATUS" = "draft" ] || STATUS=publish
WP="sudo -u j5rescue -i -- wp --path=$SITE"

# make_page <slug> <parent id> <page title> <template> <seo title> <seo description> <focus keyword> [old slug]
make_page() {
	local slug="$1" parent="$2" ptitle="$3" tpl="$4" title="$5" desc="$6" kw="$7" old="${8:-}" id=""
	for s in "$slug" "$old"; do
		[ -z "$s" ] && continue
		id=$($WP db query "SELECT ID FROM wptp_posts WHERE post_type='page' AND post_name='$s' AND post_parent=$parent AND post_status IN ('publish','draft','private') ORDER BY ID LIMIT 1" --skip-column-names 2>/dev/null | tail -1)
		[ -n "$id" ] && break
	done
	if [ -z "$id" ]; then
		id=$($WP post create --post_type=page --post_status="$STATUS" --post_name="$slug" --post_parent="$parent" --post_title="$ptitle" --porcelain 2>/dev/null | tail -1)
		echo "created page $id ($slug, $STATUS)" >&2
	else
		$WP post update "$id" --post_status="$STATUS" --post_name="$slug" --post_title="$ptitle" >/dev/null 2>&1
		echo "updating page $id ($slug, $STATUS)" >&2
	fi
	[ -z "$id" ] && { echo "FAILED: no page ID for $slug" >&2; return 1; }
	$WP post meta update "$id" _wp_page_template "$tpl" >/dev/null 2>&1
	$WP post meta update "$id" rank_math_title "$title" >/dev/null 2>&1
	$WP post meta update "$id" rank_math_description "$desc" >/dev/null 2>&1
	$WP post meta update "$id" rank_math_focus_keyword "$kw" >/dev/null 2>&1
	echo "$id"
}

HUB=$(make_page nij-check-tool 0 "NIJ Check Tool" template-j5-nij-hub.php \
	"NIJ Check Tool: Compliant Products List & Notices | J5 Rescue Supply" \
	"Free NIJ check tool: look up any body armor model on the NIJ Compliant Products List and read every NIJ Advisory and Safety Notice. Updated every morning." \
	"nij compliant products list" nij-checker) || exit 1
LOOKUP=$(make_page list-lookup "$HUB" "NIJ List Lookup" template-j5-nij-check.php \
	"NIJ List Lookup: Check Body Armor On The NIJ CPL | J5 Rescue Supply" \
	"Type a manufacturer or model to see what NIJ says about that body armor today: on the list, no longer made, suspended or removed, with any NIJ notice." \
	"nij cpl lookup") || exit 1
NOTICES=$(make_page notices "$HUB" "NIJ Advisory & Safety Notices" template-j5-nij-notices.php \
	"NIJ Advisory & Safety Notices For Body Armor | J5 Rescue Supply" \
	"Every NIJ Advisory Notice and Safety Notice on body armor, newest first, with the manufacturer, model, status and a link to NIJ's own notice." \
	"nij safety notice") || exit 1
$WP rewrite flush >/dev/null 2>&1
$WP cache flush >/dev/null 2>&1

for id in "$HUB" "$LOOKUP" "$NOTICES"; do
	echo "page $id  status: $($WP post get "$id" --field=post_status 2>/dev/null | tail -1)  template: $($WP post meta get "$id" _wp_page_template 2>/dev/null | tail -1)"
	echo "  url: $($WP post url "$id" 2>/dev/null | tail -1)"
done
