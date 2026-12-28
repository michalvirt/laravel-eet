# Deployment and operation

[Česky](../cs/deployment.md) · [Home](../../README.md) · [Backend](backend.md) · [Process flows](process-flows.md) · [Runbooks](../runbooks/R1-R5.en.md) · [Go / no-go](../go-no-go.en.md)

This follows `Dockerfile`, `docker-compose.yml`, `docker/` and `scripts/`. **The setup was tested on 28 December 2026** (PHP 8.6, MariaDB 13.1) with Podman and Docker Compose on a Mac (arm64), behind a stand-in for Nginx Proxy Manager that sends its headers: the main flows, simultaneous sales, migration at start and upgrade, a start without the database, backup and restore. Not tried: your server, Docker Engine on x86-64, a real Nginx Proxy Manager and the production EET address. Rehearse the whole procedure on a staging server before going live.

## What runs

```mermaid
flowchart LR
  user[Browser] -->|HTTPS| proxy[Nginx Proxy Manager]
  proxy -->|HTTP 8080, NPM network| app["app: nginx and PHP-FPM"]
  app --> db[(MariaDB 13)]
  app --> storage[(volume app_storage)]
  app -->|first send| eet[EET and ARES]
  worker[worker] --> db
  worker --> storage
  worker -->|queue| eet
  worker --> smtp[SMTP]
  scheduler[scheduler] --> db
  scheduler -->|verification call| eet
```

| Service | Command | Networks | Note |
|---|---|---|---|
| `mariadb` | MariaDB 13 | `internal` | Data in volume `mariadb_data`. Its network name is `pokladna-db`. |
| `app` | `migrate --force` and `app:assert-no-dev-accounts`, then supervisord: nginx + PHP-FPM | `internal`, `proxy` | The web server starts only after the migration. Its name on the proxy network is `pokladna`. Health check `http://127.0.0.1:8080/up`. |
| `worker` | `queue:work database --queue=eet,mail,exports,default --tries=1 --timeout=60` | `internal`, `egress` | Without it no QR sales, retries, invitations or e-mailed receipts are sent. |
| `scheduler` | `schedule:work` | `internal`, `egress` | **Exactly one.** |

The `Dockerfile` builds the frontend (Node 24) and PHP 8.6 (Debian trixie) with `mbstring, pdo_mysql, pcntl, bcmath, gd, soap, zip`. PHP runs with the production `php.ini` and a 256 MB memory limit. The development seeder and the `backups/` directory are not copied into the image.

All long-running services start again after a crash or a server restart (`restart: unless-stopped`); Docker itself must start on boot.

MariaDB 13 is a series of short-lived releases: `docker compose pull mariadb` brings newer versions within 13 (system tables are upgraded automatically). The long-term-support series is 12.3; once data exists you cannot go back to an older series.

## Prerequisites

- A server with Docker and Docker Compose, a domain pointing to it and a running Nginx Proxy Manager (it handles HTTPS).
- The name of the network Nginx Proxy Manager runs in: `docker network ls`, or `docker inspect <NPM container>`.
- Outbound HTTPS to `trzbyeet.gov.cz` and `ares.gov.cz`, outbound SMTP.
- An SMTP account for invitations and receipts.
- From the tax portal (DIS+): EET activated, the unit number and the production register certificate `.p12` with its password.

## Configuration

Two files next to `docker-compose.yml`. Neither belongs in git.

### 1. `.env`: secrets for Compose

Compose substitutes `${…}` from it. On a server this is **not** the application's development `.env`.

```sh
APP_KEY=base64:…          # echo "base64:$(openssl rand -base64 32)"
DB_PASSWORD=…
DB_ROOT_PASSWORD=…
PROXY_NETWORK=npm_default # network of Nginx Proxy Manager (default proxy)
# optionally DB_DATABASE, DB_USERNAME (default pokladna)
```

Set `chmod 600 .env`. **Keep a copy of `APP_KEY` off the server.** It encrypts certificates, their passwords and 2FA; without it they are unusable after a restore. Do not change it on redeploy.

### 2. `.env.runtime`: application settings

```sh
APP_URL=https://pos.example.com
TRUSTED_HOSTS=pos.example.com,127.0.0.1
TRUSTED_PROXIES=172.18.0.0/16
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=…
MAIL_PASSWORD=…
MAIL_FROM_ADDRESS=pos@example.com
MAIL_FROM_NAME=Pokladna
LOG_STACK=daily
```

- **`TRUSTED_HOSTS` must contain `127.0.0.1`.** Otherwise the health check gets 400, `app` never becomes healthy and `worker` and `scheduler` do not start. Unset, only `localhost` and `127.0.0.1` are allowed, so the public domain answers 400.
- **`TRUSTED_PROXIES`** is the subnet of the Nginx Proxy Manager network: `docker network inspect npm_default --format '{{(index .IPAM.Config 0).Subnet}}'`. Without it the application sees neither HTTPS nor the real client IP.
- `APP_URL` is also used by the worker for the link in an invitation.

| Variable | Default | Meaning |
|---|---|---|
| `APP_URL` | `http://localhost` | Public HTTPS address. |
| `TRUSTED_HOSTS`, `TRUSTED_PROXIES` | `localhost,127.0.0.1` and `127.0.0.1` | See above. |
| `SESSION_SECURE_COOKIE`, `SESSION_LIFETIME` | empty, 120 | HTTPS-only cookie; session length in minutes. |
| `MAIL_*` | mailer `log` | Real SMTP. With `log` or `array` production refuses invitations; receipts would only reach the log. |
| `TWO_FACTOR_ENABLED`, `TWO_FACTOR_REQUIRED` | `false` | Two-factor sign-in; the requirement for administrators applies only while 2FA is on. |
| `REGISTRATION_ENABLED` | `false` | Sign-up from the login page. |
| `ICO_CHECK` | `true` | Company-number checksum. Keep in production. |
| `ARCHIVE_PDF` | `false` | `true` stores PDFs under `archive/`, which the file backup must then cover. |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL` | `stack`, `single`, `debug` | `daily` and `info` recommended. |
| `HASH_DRIVER` | bcrypt | Optionally `argon2id`; decide before the first account and keep it. |
| `EET_ENDPOINT` | follows `EET_ENV` | Leave empty. |
| `EET_TIMEOUT` | 3 | Response limit in seconds, at least 2. |
| `EET_CA_BUNDLE` | system CAs | Another CA file for the TLS connection. |
| `EET_RESPONSE_CA_BUNDLE` | `resources/eet/response-ca.pem` | Authority for verifying signed answers. |
| `OPENSSL_BINARY` | `openssl` | CLI for certificates in the legacy PKCS#12 format. |

`docker-compose.yml` **hard-sets** `APP_ENV=production`, `APP_DEBUG=false`, `DB_*`, database sessions, cache and queue, `EET_ENV=production` and `EET_VERIFY_TLS=true`. `.env.runtime` cannot override them. A staging installation against the playground needs its own Compose override file and a test certificate.

## First deployment

```sh
docker compose up -d --build
docker compose ps -a
docker compose logs app          # migration and web server start
docker compose exec -u www-data app php artisan app:create-admin
```

Run artisan in the `app` service with `-u www-data`, otherwise log files can appear that the web process cannot write.

The `app` container joins network `PROXY_NETWORK` itself; the network must already exist. No port is published on the host. In Nginx Proxy Manager add a **Proxy Host**:

| Field | Value |
|---|---|
| Domain Names | the public domain (the one in `APP_URL` and `TRUSTED_HOSTS`) |
| Scheme / Forward Hostname / Port | `http` / `pokladna` / `8080` |
| SSL | a Let’s Encrypt certificate, **Force SSL** and **HSTS Enabled** |

Nginx Proxy Manager passes the original domain and `X-Forwarded-Proto` by itself. Another proxy must pass `Host`, `X-Forwarded-For` and `X-Forwarded-Proto`, otherwise the application answers 400 or redirects to `http://`.

Then in the application:

1. Sign in and create the company.
2. **Certifikáty:** upload the production `.p12`. The EIČ in the certificate must match the company.
3. **Nastavení účetních řad:** evidence unit (number from DIS+), a register device with the certificate, and series for the current year.
4. **Nastavení firmy:** IBAN for transfers and turn EET on.
5. **Uživatelé:** invite the staff, which also proves SMTP.

## Checks after deployment

```sh
curl -fsS https://pos.example.com/up > /dev/null && echo OK
docker compose exec -u www-data app php artisan migrate:status
docker compose exec -u www-data app php artisan schedule:list
docker compose exec -u www-data app php artisan queue:failed
docker compose exec -u www-data app php artisan eet:canary
docker compose exec -u www-data app php artisan ops:watchdog
```

`eet:canary` sends a verification message for every usable certificate assigned to an active device (companies with sending on). **Audit EET** should show „Ověření v pořádku“. After the first real sale it must show **„Potvrzeno“**, not „Neověřený podpis“: signature verification has not yet been tried against production.

`/up` only shows that the framework runs, not the queue or the EET connection.

## Worker, scheduler and monitoring

| Task | When | Effect |
|---|---|---|
| `eet:requeue` | every minute | Recovers stuck sends and queues due sales. |
| `ops:watchdog` | every 5 minutes | Checks the database; logs an error for failed sales or less than 12 hours left. |
| `eet:warn` | hourly | Logs approaching deadlines and certificates expiring within 60 days. |
| `eet:canary` | daily 06:10 UTC | Verification call. |

**The application sends no e-mail alerts.** It shows administrators the certificate expiry in the interface 60 days ahead; other warnings end up in `storage/logs`. Watch the logs (`eet.deadline`, `eet.certificate_expiring`, `ops.watchdog`) and put the certificate renewal in a calendar.

## Certificates

| Certificate | Where | Renewal |
|---|---|---|
| HTTPS | Nginx Proxy Manager | It renews Let’s Encrypt itself. |
| Register (`.p12`) | encrypted in the database, uploaded in the application | Valid 366 days. Upload the new one before expiry; it is used automatically once the old one expires. |
| EET answer authority (I.CA) | `resources/eet/response-ca.pem` in the image | Issuing CA valid until 17 June 2032. Set `EET_RESPONSE_CA_BUNDLE` if the authority changes. |

## Backup and restore

**Three things** need backing up: the database, the files and `APP_KEY`. The script does the first two; run it in the deployment directory with the containers up:

```sh
./scripts/backup.sh
```

It writes `backups/db-<time>.sql.gz` and `backups/storage-<time>.tar.gz` (exports, archived PDFs, logs; without the PDF cache), readable by the file owner only, and copies them with rsync if `BACKUP_REMOTE` is set. The database password is read inside the container. Run it daily from cron. **Keep `APP_KEY` apart from the backups.** Backups hold customer data and encrypted certificates; protect them and copy them off the server.

**Restore** (rehearse away from production, with the same `APP_KEY`):

```sh
docker compose stop app worker scheduler
./scripts/restore.sh backups/db-<time>.sql.gz backups/storage-<time>.tar.gz
docker compose up -d
docker compose exec -u www-data app php artisan ops:watchdog
```

The script checks both archives first, so a damaged file does not overwrite the database. Afterwards open one document and check that `eet:canary` passes (which proves the certificate decrypts). The scripts were tried on the containers (MariaDB 13.1) on 28 December 2026: after deleting both volumes a restore returned identical data and files.

## Upgrading

```sh
./scripts/backup.sh
git pull
docker compose stop app worker scheduler
docker compose up -d --build
docker compose logs app
```

The migration runs when `app` starts; `worker` and `scheduler` wait until it is healthy. Stop the services first: migrations may change tables the old version cannot work with. Going back means restoring the backup taken before the upgrade. Never use `docker compose down -v`, it deletes the data.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `app` restarting or unhealthy, `worker` not running | The migration failed (`docker compose logs app`), or `TRUSTED_HOSTS` lacks `127.0.0.1`. |
| `network … declared as external, but could not be found` | `PROXY_NETWORK` does not match the Nginx Proxy Manager network. |
| Nginx Proxy Manager returns 502 | `app` has not started yet, or NPM is not on the same network; the target must be `pokladna:8080`. |
| 400 on the public domain | The domain is missing from `TRUSTED_HOSTS`, or the proxy does not pass the `Host` header. |
| An export ends in a server error and the log says “Allowed memory size” | Export a shorter period (6,000 documents at once were tried). |
| Redirects to `http://`, cookie rejected | Missing `TRUSTED_PROXIES` or `X-Forwarded-Proto`. |
| Starting `app` fails on development accounts | The database holds `@pokladna.test` accounts; fill a production database with real accounts only. |
| Sales stay queued | Sending switched off, no `worker`, unusable certificate, or the error shown in **Fronta EET**. |
| „Neověřený podpis“ | The authority in `EET_RESPONSE_CA_BUNDLE` does not match; sales stay unsent, act at once. |
| Invitation cannot be sent | `MAIL_MAILER` is `log` or `array`. |

## Cutover from the historical Redis/Horizon installation

Back up the database, keys and files and verify a restore away from production. Quiesce writes and the old scheduler; list pending, in-flight, delayed and failed jobs in every queue. Let in-flight jobs finish and reconcile the rest with the records and delivered mail; never blindly replay confirmed sales or mail. Only then stop the old workers, migrate, switch every process to the database drivers and start the worker and scheduler. Users sign in again. Keep the old storage until verified; never run two schedulers.
