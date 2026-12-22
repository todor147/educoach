#!/bin/sh
# Bind Apache to $PORT when the host provides one (e.g. Render); default to 80.
set -e

PORT="${PORT:-80}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# HTTPS hosts only, so local http://localhost logins keep working.
if [ "$APP_ENV" = "production" ] || [ -n "$RENDER" ]; then
  echo 'session.cookie_secure = 1' > /usr/local/etc/php/conf.d/educoach-https.ini
fi

exec apache2-foreground
