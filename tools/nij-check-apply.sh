#!/usr/bin/env bash
# NIJ Compliant Products List & Notice Checker: three pages, content in the templates.
#   /nij-checker/              template-j5-nij-hub.php       hub
#   /nij-checker/list-lookup/  template-j5-nij-check.php     tool 1, NIJ List Lookup
#   /nij-checker/notices/      template-j5-nij-notices.php   tool 2, NIJ Notice Board
# Creates each page or updates it when it exists. Rank Math title, description and focus
# keyword are set here. Prints each page ID and URL.
#
# Run as root on the storefront server:
#   bash tools/nij-check-apply.sh draft     pages stay drafts (only logged in admins can open them)
#   bash tools/nij-check-apply.sh           pages are published
set -uo pipefail
SITE=/home/j5rescue/htdocs/j5rescue.com
STATUS="${1:-publish}"
[ "$STATUS" = "draft" ] || STATUS=publish
WP="sudo -u j5rescue -i -- wp --path=$SITE"

# make_page <slug> <parent id> <page title> <template> <seo title> <seo description> <focus keyword>
make_page() {
	local slug="$1" parent="$2" ptitle="$3" tpl="$4" title="$5" desc="$6" kw="$7" id
	id=$($WP db query "SELECT ID FROM wptp_posts WHERE post_type='page' AND post_name='$slug' AND post_parent=$parent AND post_status IN ('publish','draft','private') ORDER BY ID LIMIT 1" --skip-column-names 2>/dev/null | tail -1)
	if [ -z "$id" ]; then
		id=$($WP post create --post_type=page --post_status="$STATUS" --post_name="$slug" --post_parent="$parent" --post_title="$ptitle" --porcelain 2>/dev/null | tail -1)
		echo "created page $id ($slug, $STATUS)" >&2
	else
		$WP post update "$id" --post_status="$STATUS" --post_name="$slug" >/dev/null 2>&1
		echo "updating page $id ($slug, $STATUS)" >&2
	fi
	[ -z "$id" ] && { echo "FAILED: no page ID for $slug" >&2; return 1; }
	$WP post meta update "$id" _wp_page_template "$tpl" >/dev/null 2>&1
	$WP post meta update "$id" rank_math_title "$title" >/dev/null 2>&1
	$WP post meta update "$id" rank_math_description "$desc" >/dev/null 2>&1
	$WP post meta update "$id" rank_math_focus_keyword "$kw" >/dev/null 2>&1
	echo "$id"
}

HUB=$(make_page nij-checker 0 "NIJ Compliant Products List & Notice Checker" template-j5-nij-hub.php \
	"NIJ Compliant Products List & Notice Checker | J5 Rescue Supply" \
	"Free NIJ checker: look up any body armor model on the NIJ Compliant Products List and read every NIJ Advisory and Safety Notice. Updated every morning." \
	"nij compliant products list") || exit 1
LOOKUP=$(make_page list-lookup "$HUB" "NIJ List Lookup" template-j5-nij-check.php \
	"NIJ List Lookup: Check Body Armor On The NIJ CPL | J5 Rescue Supply" \
	"Type a manufacturer or model to see what NIJ says about that body armor today: on the list, no longer made, suspended or removed, with any NIJ notice." \
	"nij cpl lookup") || exit 1
NOTICES=$(make_page notices "$HUB" "NIJ Advisory & Safety Notices" template-j5-nij-notices.php \
	"NIJ Advisory & Safety Notices For Body Armor | J5 Rescue Supply" \
	"Every NIJ Advisory Notice and Safety Notice on body armor, newest first, with the manufacturer, model, status and a link to NIJ's own notice." \
	"nij safety notice") || exit 1
$WP cache flush >/dev/null 2>&1

for id in "$HUB" "$LOOKUP" "$NOTICES"; do
	echo "page $id  status: $($WP post get "$id" --field=post_status 2>/dev/null | tail -1)  template: $($WP post meta get "$id" _wp_page_template 2>/dev/null | tail -1)"
	echo "  url: $($WP post url "$id" 2>/dev/null | tail -1)"
	echo "  preview (draft): https://www.j5rescue.com/?page_id=$id&preview=true"
done
