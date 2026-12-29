#!/bin/sh
# SEO Desk helper for the weekly Claude round (docs/SEO-DESK-PLAYBOOK.md).
#   sh tools/seo-desk/desk.sh notes              the owner's decisions on earlier ideas (read these first)
#   sh tools/seo-desk/desk.sh send round.json    put this week's round on his desk (it waits for him)
# The key is a Network secret on the cloud environment (host kbeautybliss.com, header Authorization,
# value "Bearer <key>"): the proxy adds it and this session never sees it. Never ask for it or print it.
set -eu
SITE=${SEO_DESK_SITE:-https://kbeautybliss.com}
SITE=${SITE%/}
case "${1:-}" in
  notes)
    curl -sS --fail-with-body -H 'Accept: application/json' "$SITE/seo-desk/v1/notes"
    ;;
  send)
    FILE=${2:?round file}
    # --data-binary @file streams the round as it is (covers make it a few MB); no Expect: 100-continue.
    curl -sS --fail-with-body --max-time 300 -H 'Expect:' -H 'Accept: application/json' -H 'Content-Type: application/json' --data-binary "@$FILE" "$SITE/seo-desk/v1/round"
    ;;
  *)
    echo "usage: desk.sh notes | desk.sh send <round.json>" >&2; exit 2
    ;;
esac
echo
