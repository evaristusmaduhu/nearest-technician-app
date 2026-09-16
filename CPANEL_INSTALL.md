# cPanel Deployment

Recommended layout:

```text
/home/CPANEL_USER/fundi-api
/home/CPANEL_USER/fundi-api/public
```

Point the API subdomain document root to:

```text
/home/CPANEL_USER/fundi-api/public
```

## Environment

Set real values in `.env`; never commit production secrets.

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.com
APP_VERSION=1.0.0
APP_TIMEZONE=Africa/Dar_es_Salaam

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...

CACHE_STORE=file
SESSION_DRIVER=file
QUEUE_CONNECTION=database
```

## Install

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan storage:link
php artisan optimize
```

## Scheduler

Configure cPanel cron:

```cron
* * * * * cd /home/USER/fundi-api && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

## Queue

If persistent workers are unavailable, use cron:

```cron
* * * * * cd /home/USER/fundi-api && /usr/local/bin/php artisan queue:work database --stop-when-empty --tries=5 --timeout=90 >> /dev/null 2>&1
```

## Verification

After deployment verify:

- `GET /api/health`
- Database migrations
- Registration/login
- Category/service loading
- Nearby Fundi search
- Request creation
- Quote submission and acceptance
- FCM credentials
- Payment callback in provider test mode
- HTTPS and file permissions
