#!/bin/sh
# SEO Desk helper for the research agent (docs/SEO-DESK-PLAYBOOK.md).
#   sh tools/seo-desk/desk.sh feed overview|products|posts|pages|gsc|proposals [page]
#   sh tools/seo-desk/desk.sh propose proposals.json
# The key: best saved as a Network secret on the cloud environment for host kbeautybliss.com,
# header "Authorization", value "Bearer <key>" -- the proxy adds it and the session never sees it.
# Otherwise set SEO_DESK_KEY; it goes into a temporary curl config, never onto the command line.
# SEO_DESK_SITE defaults to https://kbeautybliss.com.
set -eu
SITE=${SEO_DESK_SITE:-https://kbeautybliss.com}
SITE=${SITE%/}
CFG=$(mktemp)
trap 'rm -f "$CFG"' EXIT
printf 'header = "Accept: application/json"\n' > "$CFG"
if [ -n "${SEO_DESK_KEY:-}" ]; then printf 'header = "Authorization: Bearer %s"\n' "$SEO_DESK_KEY" >> "$CFG"; fi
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
