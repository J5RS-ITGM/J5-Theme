#!/usr/bin/env bash
# NIJ Certified Body Armor guide page. Creates the page (or updates it when the slug exists)
# with template-j5-nij-guide.php. The content lives in the template, so the page body stays empty.
# Rank Math title, description and focus keyword are set here. Prints the page ID and URL at the end.
set -uo pipefail
SITE=/home/j5rescue/htdocs/j5rescue.com
SLUG=nij-certified-body-armor
PAGE_TITLE="NIJ Certified Body Armor Guide"
TITLE="NIJ Certified Body Armor Guide: Levels, 0101.06 vs 0101.07 | J5 Rescue Supply"
DESC="What NIJ certified body armor really means, how HG1, HG2, RF1, RF2 and RF3 replace Level IIIA, III and IV, and how to check armor on the NIJ list."
WP="sudo -u j5rescue -i -- wp --path=$SITE"

ID=$($WP db query "SELECT ID FROM wptp_posts WHERE post_type='page' AND post_name='$SLUG' AND post_status IN ('publish','draft','private') ORDER BY ID LIMIT 1" --skip-column-names 2>/dev/null | tail -1)
if [ -z "$ID" ]; then
	ID=$($WP post create --post_type=page --post_status=publish --post_name="$SLUG" --post_title="$PAGE_TITLE" --porcelain 2>/dev/null | tail -1)
	echo "created page $ID"
else
	echo "updating page $ID"
fi
[ -z "$ID" ] && { echo "FAILED: no page ID"; exit 1; }

$WP post meta update "$ID" _wp_page_template template-j5-nij-guide.php >/dev/null 2>&1
$WP post meta update "$ID" rank_math_title "$TITLE" >/dev/null 2>&1
$WP post meta update "$ID" rank_math_description "$DESC" >/dev/null 2>&1
$WP post meta update "$ID" rank_math_focus_keyword "nij certified body armor" >/dev/null 2>&1
$WP post meta update "$ID" _j5_faq_schema off >/dev/null 2>&1   # the template prints its own FAQPage schema
$WP cache flush >/dev/null 2>&1

echo "template: $($WP post meta get "$ID" _wp_page_template 2>/dev/null | tail -1)"
echo "url: $($WP post url "$ID" 2>/dev/null | tail -1)"
