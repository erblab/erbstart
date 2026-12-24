#!/bin/sh
# The start of the container: installs or updates, and serves the pages.
umask 022
cd /var/www/html || exit 1

if [ -e "${ERBSTART_PAGES:-${ERBSTART_DATA:-/var/lib/erbstart}/pages}/current" ]; then
    # There are ready-made pages, so visitors get them at once, whatever happens to the update. The editor opens by
    # itself when the database belongs to this version.
    php artisan erbstart:update &
else
    php artisan erbstart:update || exit 1
fi

exec apache2-foreground
