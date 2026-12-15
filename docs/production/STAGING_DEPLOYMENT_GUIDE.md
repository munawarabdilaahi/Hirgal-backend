# Hirgal Staging & Production Deployment Guide

## 1. Architecture & Infrastructure Prerequisites

Hirgal is a high-performance Project Management & Team Collaboration Platform built on Laravel 12 (PHP 8.4) and React 19 (TypeScript / Vite).

### System Requirements
| Component | Minimum Version | Recommended Specification |
|-----------|----------------|---------------------------|
| **Operating System** | Ubuntu 22.04 LTS / 24.04 LTS | Linux x86_64 |
| **PHP Runtime** | PHP 8.4.x | PHP 8.4 with OPcache & JIT enabled |
| **Extensions** | `pdo_mysql`, `mbstring`, `bcmath`, `xml`, `curl`, `intl`, `fileinfo`, `gd`, `zip`, `zlib` | Active |
| **Database** | MySQL 8.0.30+ | MySQL 8.0 / 8.4 with InnoDB strict mode |
| **Node.js** | Node 20+ / 22 LTS | Node 22 LTS & npm 10+ |
| **Web Server** | Nginx 1.22+ or Caddy | Reverse proxy with HTTP/2 and TLS 1.3 |
| **Process Manager** | Supervisor 4.2+ or systemd | For queue workers and Reverb WebSocket server |

---

## 2. Environment Configuration & Hardening

Create `/var/www/hirgal/.env` based on `.env.example` with the following production-hardened values:

```env
APP_NAME=Hirgal
APP_ENV=production
APP_KEY=base64:YOUR_GENERATED_APP_KEY
APP_DEBUG=false
APP_URL=https://hirgal.yourdomain.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hirgal_production
DB_USERNAME=hirgal_user
DB_PASSWORD=SECURE_DATABASE_PASSWORD

CACHE_STORE=database
QUEUE_CONNECTION=database
SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=hirgal-app-id
REVERB_APP_KEY=hirgal-app-key
REVERB_APP_SECRET=hirgal-app-secret
REVERB_HOST="0.0.0.0"
REVERB_PORT=8080
REVERB_SCHEME=http

MAIL_MAILER=smtp
MAIL_HOST=smtp.mailgun.org
MAIL_PORT=587
MAIL_USERNAME=postmaster@yourdomain.com
MAIL_PASSWORD=YOUR_SMTP_PASSWORD
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="no-reply@hirgal.yourdomain.com"
MAIL_FROM_NAME="${APP_NAME}"
```

---

## 3. Web Server Configuration (Nginx)

Place the following configuration in `/etc/nginx/sites-available/hirgal.conf`:

```nginx
server {
    listen 80;
    server_name hirgal.yourdomain.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name hirgal.yourdomain.com;
    root /var/www/hirgal/public;

    ssl_certificate /etc/letsencrypt/live/hirgal.yourdomain.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/hirgal.yourdomain.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;

    # Baseline Security Headers (also enforced by SecurityHeaders middleware)
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    index index.php index.html;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # Reverb WebSocket Proxy
    location /app {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_set_header Host $host;
        proxy_cache_bypass $http_upgrade;
        proxy_read_timeout 60s;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

---

## 4. Background Workers & Queue Management

Hirgal processes notification dispatches, email delivery, and reminder schedules asynchronously.

### Supervisor Worker Configuration
Copy `deployment/supervisor/hirgal-worker.conf` to `/etc/supervisor/conf.d/hirgal-worker.conf`:
```ini
[program:hirgal-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/hirgal/artisan queue:work database --sleep=3 --tries=3 --max-time=3600 --timeout=90
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/supervisor/hirgal-worker.log
stopwaitsecs=3600
```

### Supervisor Reverb Configuration
Copy `deployment/supervisor/hirgal-reverb.conf` to `/etc/supervisor/conf.d/hirgal-reverb.conf`:
```ini
[program:hirgal-reverb]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/hirgal/artisan reverb:start --host=0.0.0.0 --port=8080
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/supervisor/hirgal-reverb.log
stopwaitsecs=60
```

Update supervisor:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start hirgal-worker:*
sudo supervisorctl start hirgal-reverb:*
```

### Scheduler Cron Configuration
Add the Laravel scheduler to the web user's crontab (`crontab -e -u www-data`):
```cron
* * * * * cd /var/www/hirgal && php artisan schedule:run >> /dev/null 2>&1
```

### Database Backup, Isolated Verification & Retention
- **Daily Scheduled Backup**: `hirgal:db-backup --compress` runs daily at `01:00` via Laravel Scheduler (`routes/console.php`). Failures emit structured error logs to `storage/logs/laravel.log` and trigger a critical scheduler alert log.
- **Dedicated Verification Connection (Recommended for `--verify-restore` / `hirgal:db-verify`)**:
  Do **not** grant global `CREATE`/`DROP` database privileges to the runtime `hirgal_user`. Instead, provision a dedicated least-privilege verification account and configure `DB_BACKUP_VERIFY_CONNECTION` in `.env`:
  ```sql
  CREATE USER 'hirgal_verify'@'127.0.0.1' IDENTIFIED BY 'STRONG_VERIFY_PASSWORD';
  GRANT ALL PRIVILEGES ON `hirgal_verify_%`.* TO 'hirgal_verify'@'127.0.0.1';
  FLUSH PRIVILEGES;
  ```
  Verify an existing backup artifact at any time without modifying the file or creating a new dump:
  ```bash
  php artisan hirgal:db-verify storage/app/backups/hirgal_production_YYYY-MM-DD_HHMMSS_xxxxxxxx.sql.gz --verify-connection=mysql_verify
  ```
- **Deploy Pre-Migration Verification**: `scripts/deploy.sh` runs `hirgal:db-backup --compress` by default. Set `VERIFY_BACKUP_ON_DEPLOY=true` when a dedicated verification connection is configured.
- **Retention & Off-Host Replication**: Local snapshots in `storage/app/backups/` (`0750` directory, `0640` files) should be synced off-host (e.g., S3/R2 or encrypted backup storage) together with their `.sha256` sidecars, and pruned locally on a retention schedule (e.g., retain 14–30 days on disk).

---

## 5. Deployment Procedure & Automation

Run `scripts/deploy.sh` or execute the following release steps:

1. Put application into maintenance mode:
   ```bash
   php artisan down --secret="hirgal-release-bypass" --render="errors::503"
   ```
2. Pull release commit:
   ```bash
   git pull origin main
   ```
3. Install optimized composer dependencies:
   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
   ```
4. Perform automatic pre-migration backup:
   ```bash
   php artisan hirgal:db-backup --compress
   ```
5. Run migrations:
   ```bash
   php artisan migrate --force --no-interaction
   ```
6. Build frontend bundles:
   ```bash
   npm --prefix frontend ci --production=false
   npm --prefix frontend run build
   ```
7. Rebuild configuration and routing caches:
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   php artisan event:cache
   ```
8. Restart workers and lift maintenance mode:
   ```bash
   php artisan queue:restart
   php artisan up
   ```
9. Verify production configuration:
   ```bash
   php artisan hirgal:verify-production
   ```

---

## 6. Rollback Protocol

If a critical failure occurs during deployment:

1. **Activate maintenance mode**:
   ```bash
   php artisan down
   ```
2. **Revert Git to previous release commit**:
   ```bash
   git checkout <PREVIOUS_COMMIT_OR_TAG>
   ```
3. **Restore database snapshot if schema migration failed**:
   ```bash
   # Verify SHA-256 integrity and gzip stream before restoring
   (cd storage/app/backups && sha256sum -c hirgal_production_TIMESTAMP.sql.gz.sha256)
   gzip -t storage/app/backups/hirgal_production_TIMESTAMP.sql.gz

   # Restore verified snapshot
   gunzip < storage/app/backups/hirgal_production_TIMESTAMP.sql.gz | mysql -u hirgal_user -p hirgal_production
   ```
4. **Rebuild dependencies and caches**:
   ```bash
   composer install --no-dev --optimize-autoloader --no-interaction
   npm --prefix frontend ci && npm --prefix frontend run build
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   php artisan queue:restart
   ```
5. **Bring application back online**:
   ```bash
   php artisan up
   ```

---

## 7. Post-Deployment Smoke Testing

Execute the automated smoke test script against the deployment:
```bash
./scripts/smoke_test.sh https://hirgal.yourdomain.com
```

Expected output:
- `Public Health Check (/up)`: 200 OK
- `API Health Endpoint (/api/v1/health)`: 200 OK (sanitized JSON payload)
- `Security Headers`: `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` PASS
- `Auth Guards (/api/v1/users, /api/v1/projects, /api/v1/tasks)`: 401 UNAUTHENTICATED
- `Method Not Allowed Guard (POST /api/v1/health)`: 405 METHOD NOT ALLOWED
