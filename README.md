# Vero — Clothing Store (Laravel)

A complete e-commerce platform under the **Vero** brand, featuring a black-and-white identity, Arabic and English interfaces, shopping cart, order management, Cash on Delivery and bank transfer payments, a local assistant, and a role-based admin dashboard.

Customer and administrator authentication uses a username, phone number, and password.

| Layer | Technology |
|---|---|
| Application | Laravel 12 / PHP 8.3 |
| Database | PostgreSQL 16 (indexes for heavy queries + trigram search) |
| Sessions, Cache, and Queues | Redis |
| Frontend | Vite + Custom CSS, full RTL support, responsive mobile design |
| Deployment | Docker Compose (automatic HTTPS) **or** a standard Ubuntu server (Nginx + PHP-FPM + systemd) |

## Repository Structure

```text
backend/            Laravel 12 application (app, routes, config, resources/views, public, storage, composer.json, artisan)
frontend/           Frontend assets (Vite): resources/css and resources/js, built into backend/public/build
database/           Migrations, seeders, and factories (used directly by Laravel from the repository root, without symbolic links)
docker/             Caddyfile, Nginx, PHP-FPM, HAProxy, and entrypoint
tests/              PHPUnit tests (run from backend/: php artisan test)
Dockerfile          Builds the app and web images
docker-compose.yml  Production stack (+ docker-compose.scale.yml for scaling)
.env.example        Production configuration (.env.local.example for local development)
README.md
.gitignore
docs/
deploy/
scripts/
.github/            Documentation, deployment and backup scripts, local development scripts, CI
```

A single `.env` file is located in the **repository root** and is read by both Laravel and Docker Compose.

Run `composer` and `php artisan` commands from `backend/`, and `npm` commands from `frontend/`.

## Quick Start with Docker (Recommended)

```bash
git clone <your-repo-url> vero-store && cd vero-store
cp .env.example .env
echo "APP_KEY=base64:$(openssl rand -base64 32)"   # Paste the generated value into .env as APP_KEY
```

Also configure the following values in `.env`:

- `APP_URL`
- `DOMAIN`
- `DB_PASSWORD`
- `REDIS_PASSWORD`
- `RESEND_API_KEY`
- `MAIL_FROM_ADDRESS`

Start the application:

```bash
docker compose up -d --build
```

Create an administrator account:

```bash
docker compose exec app php artisan vero:create-admin 01000000000 --name="Your Name" --email=you@example.com
```

Optionally, populate the database with sample categories and products:

```bash
docker compose exec app php artisan db:seed --force
```

Point your domain's A record to the server IP address. Caddy will automatically issue an HTTPS certificate.

For complete deployment instructions, including deployment without Docker and GitHub Actions, see [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md).

For multiple servers, use Object Storage and a CDN for images and receipts: [`docs/STORAGE.md`](docs/STORAGE.md).

For actual capacity and performance measurements, see [`docs/SCALING.md`](docs/SCALING.md).

## Verification Codes and Payments

- **Local development only:** Set `APP_ENV=local` and `VERO_VERIFICATION_DELIVERY=local_log`, while leaving `RESEND_API_KEY` empty. Customer registration and administrator login require a randomly generated six-digit, single-use verification code. Codes are stored in `backend/storage/logs/local-verification.log`. This file is private and must never be uploaded or shared. Password recovery and email changes require a real email address, even in local development.

- **Production:** Configure `RESEND_API_KEY` and `MAIL_FROM_ADDRESS` with a verified sender address in Resend. When the API key is present, verification emails are automatically sent through the real email service. If the key is missing, production verification is disabled, and no fallback verification codes are accepted.

  After changing `.env`, recreate the containers:

  ```bash
  docker compose up -d --force-recreate
  ```

  Alternatively, outside Docker, run:

  ```bash
  php artisan config:cache
  ```

  Then restart the application processes.

  The default Docker configuration is intended for production. Use local development mode to test verification logs.

- **Administrator security:** Administrator access requires an additional verification code, even after the employee has logged in through the storefront. The administrator session requires fresh verification after 30 minutes.

  Local verification codes and local email confirmations are not carried over when switching to real email delivery.

  If you are using an existing test database, enable real email delivery first, then access the storefront to reverify your account's email address.

  For production launch, remove the test database and use a separate production database.

- **Payment testing:** Test payments, cancellations, and refunds using test accounts first. The application does not automatically issue refund requests.

  Any unresolved transaction must be reviewed in the payment gateway dashboard before cancelling the order or restoring inventory.

  Refer to the [Deployment Guide](docs/DEPLOYMENT.md) and [Paymob Documentation](docs/PAYMOB.md).

## Local Development (Linux / VS Code, Without Redis or Docker)

Run the following scripts:

```bash
./scripts/local-setup.sh   # Full setup: .env, PostgreSQL, dependencies, migrations, sample data, and admin account
./scripts/local-run.sh     # Start the application at http://127.0.0.1:8000 (Admin: /admin/login)
./scripts/local-test.sh    # PHPUnit + smoke tests + security checks
```

For requirements, detailed instructions, and common troubleshooting issues, see [`docs/FEDORA-LOCAL.md`](docs/FEDORA-LOCAL.md).

## Store Categories

The navigation bar links depend on the following category slugs:

```text
youth
men
women
kids
trends
```

These categories are created by `db:seed`.

When a category is deleted or hidden, its URL returns a 404 response.

Legacy `/menu/...` URLs are automatically redirected using HTTP 301 to `/shop/...` and `/product/...`.

## Documentation

- [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — Deployment, operations, backups, and scaling.
- [`docs/SECURITY-HARDENING.md`](docs/SECURITY-HARDENING.md) — Security hardening measures.
- [`docs/ADMIN.md`](docs/ADMIN.md) — Admin dashboard and permissions guide.
- [`docs/LOCAL-RUN.md`](docs/LOCAL-RUN.md) — Local development (with or without Docker, on any operating system).
- [`docs/LOCAL-ASSISTANT.md`](docs/LOCAL-ASSISTANT.md) — Local assistant documentation (source: `vero-assistant.txt`).
- [`CHANGELOG.md`](CHANGELOG.md) — Changes included in this review.
- [`SECURITY.md`](SECURITY.md) — Security vulnerability reporting.
