#!/bin/sh
set -eu

cd /var/www/html

PORT="${PORT:-10000}"
case "$PORT" in
    ''|*[!0-9]*)
        echo "PORT must be a valid TCP port." >&2
        exit 1
        ;;
esac
if [ "$PORT" -lt 1 ] || [ "$PORT" -gt 65535 ]; then
    echo "PORT must be between 1 and 65535." >&2
    exit 1
fi

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY must be configured before starting the application." >&2
    exit 1
fi

if [ "${APP_ENV:-production}" = "production" ]; then
    case "${APP_URL:-}" in
        https://*) ;;
        *)
            echo "APP_URL must use HTTPS in production." >&2
            exit 1
            ;;
    esac
    case "${APP_DEBUG:-false}" in
        false|0) ;;
        *)
            echo "APP_DEBUG must be false in production." >&2
            exit 1
            ;;
    esac
    if [ "${SESSION_SECURE_COOKIE:-false}" != "true" ]; then
        echo "SESSION_SECURE_COOKIE=true is required in production." >&2
        exit 1
    fi
    if [ "${SESSION_DRIVER:-}" != "database" ]; then
        echo "SESSION_DRIVER=database is required for production session revocation." >&2
        exit 1
    fi
    if [ "${FILESYSTEM_DISK:-local}" != "s3" ]; then
        echo "Configure a persistent private S3-compatible disk for member photos." >&2
        exit 1
    fi
    if [ -z "${AWS_ACCESS_KEY_ID:-}" ] || [ -z "${AWS_SECRET_ACCESS_KEY:-}" ] \
        || [ -z "${AWS_DEFAULT_REGION:-}" ] || [ -z "${AWS_BUCKET:-}" ]; then
        echo "Configure the private S3 bucket and its access credentials." >&2
        exit 1
    fi
    case "${DB_CONNECTION:-}" in
        pgsql|mysql|mariadb) ;;
        *)
            echo "Use a managed PostgreSQL or MySQL database in production." >&2
            exit 1
            ;;
    esac
    if [ -z "${APP_TRUSTED_HOSTS:-}" ] || [ "$APP_TRUSTED_HOSTS" = "localhost" ]; then
        echo "Set APP_TRUSTED_HOSTS to the deployed service hostname." >&2
        exit 1
    fi
    if [ -z "${MAIL_MAILER:-}" ] || [ "${MAIL_MAILER}" = "log" ]; then
        echo "Configure a real MAIL_MAILER before production onboarding." >&2
        exit 1
    fi
fi

case "${RUN_MIGRATIONS:-true}" in
    true)
        php artisan migrate --force
        ;;
    false)
        ;;
    *)
        echo "RUN_MIGRATIONS must be true or false." >&2
        exit 1
        ;;
esac

php artisan config:cache
php artisan route:cache
php artisan view:cache

sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/sacco.conf
chown -R www-data:www-data storage bootstrap/cache

exec apache2-foreground
