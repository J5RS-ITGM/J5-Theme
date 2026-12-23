#!/usr/bin/env bash
# Tekto Knives FAQ page. Creates the page (or updates it when the slug exists) with
# template-j5-tekto-faq.php. The content lives in the template, so the page body stays empty.
# Rank Math title, description and focus keyword are set here. Prints the page ID and URL at the end.
# Run as root on the storefront server: bash tools/tekto-faq-apply.sh
set -uo pipefail
SITE=/home/j5rescue/htdocs/j5rescue.com
SLUG=tekto-knives-faq
PAGE_TITLE="Tekto Knives FAQ"
TITLE="Tekto Knives FAQ: OTF Knives, Steels, Laws and Shipping"
DESC="Answers on Tekto OTF and folding knives: where they are made, D2 vs S35VN steel, warranty, OTF care, state laws and how J5 ships automatic knives."
WP="sudo -u j5rescue -i -- wp --path=$SITE"

ID=$($WP db query "SELECT ID FROM wptp_posts WHERE post_type='page' AND post_name='$SLUG' AND post_status IN ('publish','draft','private') ORDER BY ID LIMIT 1" --skip-column-names 2>/dev/null | tail -1)
if [ -z "$ID" ]; then
	ID=$($WP post create --post_type=page --post_status=publish --post_name="$SLUG" --post_title="$PAGE_TITLE" --porcelain 2>/dev/null | tail -1)
	echo "created page $ID"
else
	echo "updating page $ID"
fi
[ -z "$ID" ] && { echo "FAILED: no page ID"; exit 1; }

$WP post meta update "$ID" _wp_page_template template-j5-tekto-faq.php >/dev/null 2>&1
$WP post meta update "$ID" rank_math_title "$TITLE" >/dev/null 2>&1
$WP post meta update "$ID" rank_math_description "$DESC" >/dev/null 2>&1
$WP post meta update "$ID" rank_math_focus_keyword "tekto knives" >/dev/null 2>&1
$WP post meta update "$ID" _j5_faq_schema off >/dev/null 2>&1   # the template prints its own FAQPage schema
$WP cache flush >/dev/null 2>&1

echo "template: $($WP post meta get "$ID" _wp_page_template 2>/dev/null | tail -1)"
echo "url: $($WP post url "$ID" 2>/dev/null | tail -1)"
