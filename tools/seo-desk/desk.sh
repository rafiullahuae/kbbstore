#!/bin/sh
# SEO Desk helper for the research agent (docs/SEO-DESK-PLAYBOOK.md).
#   sh tools/seo-desk/desk.sh feed overview|products|posts|pages|gsc|proposals [page]
#   sh tools/seo-desk/desk.sh propose proposals.json
# Needs SEO_DESK_SITE (https://kbeautybliss.com) and SEO_DESK_KEY in the environment.
# The key goes in a header read from stdin-free config, never on the command line shown by ps.
set -eu
: "${SEO_DESK_SITE:?set SEO_DESK_SITE, e.g. https://kbeautybliss.com}"
: "${SEO_DESK_KEY:?set SEO_DESK_KEY (Store -> SEO Desk -> Create connection key)}"
SITE=${SEO_DESK_SITE%/}
CFG=$(mktemp)
trap 'rm -f "$CFG"' EXIT
printf 'header = "Authorization: Bearer %s"\nheader = "Accept: application/json"\n' "$SEO_DESK_KEY" > "$CFG"
case "${1:-}" in
  feed)
    PART=${2:?part}; PAGE=${3:-1}
    curl -sS --fail-with-body -K "$CFG" "$SITE/seo-desk/v1/feed/$PART?page=$PAGE"
    ;;
  propose)
    FILE=${2:?json file}
    curl -sS --fail-with-body -K "$CFG" -H 'Content-Type: application/json' --data-binary "@$FILE" "$SITE/seo-desk/v1/proposals"
    ;;
  *)
    echo "usage: desk.sh feed <part> [page] | desk.sh propose <file.json>" >&2; exit 2
    ;;
esac
echo
