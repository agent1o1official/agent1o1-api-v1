#!/bin/sh
# Brings the setup data (plans, apps, models, templates) up to date with the code,
# right after 50-laravel-automations has run the migrations. Only where
# AUTORUN_ENABLED=true, which is the web container alone, so it runs once per deploy.
set -e

if [ "${AUTORUN_ENABLED:-false}" = "true" ]; then
    echo "Syncing the setup data..."
    php "${APP_BASE_DIR:-/var/www/html}/artisan" setup:catalog:sync --no-interaction
fi
