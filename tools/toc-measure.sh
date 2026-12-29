#!/bin/sh
# Lane TOC: run tools/toc-measure.php against the toc preview's database (boot
# tools/toc-preview.sh first). Same environment the preview server runs with.
#   sh tools/toc-measure.sh            measure
#   sh tools/toc-measure.sh off|on     flip the "In this article" switch in the preview
APP=$(cd "$(dirname "$0")/.." && pwd)
DIR=$APP/storage/framework/testing/toc-preview
export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" KBB_PUBLIC_PATH="$DIR/webroot" APP_ENV=local APP_DEBUG=false \
  DB_CONNECTION=sqlite DB_DATABASE="$DIR/preview.sqlite" SESSION_DRIVER=array CACHE_STORE=file \
  APP_CONFIG_CACHE="$DIR/compiled/config.php" APP_ROUTES_CACHE="$DIR/compiled/routes-m.php" \
  APP_EVENTS_CACHE="$DIR/compiled/events.php" APP_SERVICES_CACHE="$DIR/compiled/services.php" \
  APP_PACKAGES_CACHE="$DIR/compiled/packages.php"
case "$1" in
  on|off) php "$APP/artisan" tinker --execute="app(\App\Services\SettingsService::class)->set(\App\Support\ArticleContents::SETTING, '$1' === 'on' ? '1' : '0'); echo 'switch $1';" ;;
  *) php "$APP/artisan" tinker --execute="require '$APP/tools/toc-measure.php';" ;;
esac
