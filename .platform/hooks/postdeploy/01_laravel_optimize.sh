#!/usr/bin/env bash
set -euo pipefail

# Elastic Beanstalk invokes postdeploy hooks from the application directory
# and supplies the environment properties to the hook.
install -d -o webapp -g webapp -m 0755 bootstrap/cache storage/framework/views
chown -R webapp:webapp bootstrap/cache storage

# Keep generated PHP files owned by the PHP-FPM user. Each command replaces
# its local cache and can fail the deployment without flushing the cache store.
runuser -u webapp -- php artisan config:cache --no-interaction
runuser -u webapp -- php artisan event:cache --no-interaction
runuser -u webapp -- php artisan route:cache --no-interaction
runuser -u webapp -- php artisan view:cache --no-interaction
