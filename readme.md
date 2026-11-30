# Paper Trail Books

**Course:** PGM3002 Cloud Computing

## Overview

Paper Trail Books is a containerized PHP 8.3 + MySQL 8.4 technical book catalog and community review web application engineered for stateless deployment on AWS ECS Fargate behind an Application Load Balancer, backed by Amazon RDS MySQL 8.4 and Amazon EFS.

### Implemented Features
- **Catalog & Search:** Browse books by category, sort (`Top Rated`, `Newest`, `A-Z`), and search by title, author, or ISBN (`index.php`, `search_results.php`, `book_detail.php`).
- **Customer Accounts & Community:** Register (`customer` role), sign in/out (`login.php`, `logout.php`), manage profile/password (`profile.php`), toggle favorites (`favorites.php`, `toggle_favorite.php`), and submit/edit/delete book reviews (`submit_review.php`, `my_reviews.php`).
- **Minimal Admin Workflow:**
  - Admin accounts redirect directly to `admin.php` (**Add Book**) upon login.
  - Admins can add books with cover images stored in `UPLOAD_DIR/covers` (`/mnt/papertrail-uploads/covers`) and served via `image.php?f=...` alongside baked-in covers in `images/book_covers/`.
  - Admins can delete books directly from `book_detail.php` via a CSRF-protected `POST` action (`delete_book.php`), which also unlinks any associated runtime-uploaded cover file.

## Local Development (Docker Compose)

1. Copy `.env.example` if needed or run directly with `docker-compose.yml` (local sample credentials only):
   ```bash
   docker compose up -d --build
   ```
2. Open `http://127.0.0.1:8080` in your browser (`http://127.0.0.1:8080/health.php` returns `OK`).
3. On first startup against an empty MySQL volume, `docker/db_bootstrap.php` acquires a `GET_LOCK` advisory lock, imports `init_db/papertrail.sql`, ensures `php_sessions`, and idempotently seeds the admin user when `ADMIN_SEED_EMAIL` and `ADMIN_SEED_PASSWORD` are set.
4. To reset the local database from scratch:
   ```bash
   DB_FORCE_REINIT=true docker compose up -d --force-recreate app
   docker compose up -d --force-recreate app
   ```

## Environment Variables

| Variable | Purpose | Default / Example |
|---|---|---|
| `DB_HOST` | MySQL / RDS endpoint hostname | `db` (local) |
| `DB_PORT` | MySQL TCP port | `3306` |
| `DB_NAME` | Target application database | `papertrail_books` |
| `DB_USER` | Database username | Inject via Secrets Manager in AWS |
| `DB_PASSWORD` | Database password | Inject via Secrets Manager in AWS |
| `DB_SSL_CA` | Path to AWS RDS global CA bundle (`rds-global-bundle.pem`) | Empty locally; `/usr/local/share/ca-certificates/rds-global-bundle.pem` on AWS |
| `DB_SSL_VERIFY` | Enforce server certificate & hostname verification (`VERIFY_IDENTITY`) | `true` |
| `DB_FORCE_REINIT` | Drop and re-import schema/seed only when strictly `"true"` | `false` |
| `UPLOAD_DIR` | Shared EFS mount path for uploaded book covers | `/mnt/papertrail-uploads` |
| `ADMIN_SEED_EMAIL` | Optional startup admin email to seed/verify idempotently | Empty in `.env.example` |
| `ADMIN_SEED_PASSWORD` | Optional startup admin password (never logged) | Inject via Secrets Manager in AWS |

## AWS ECS Fargate / RDS / EFS Architecture Readiness

- **Stateless Sessions:** `includes/DbSessionHandler.php` stores PHP sessions in RDS MySQL (`php_sessions`) with ALB `X-Forwarded-Proto`-aware cookie security.
- **Shared Storage:** `UPLOAD_DIR` (`/mnt/papertrail-uploads`) targets an Amazon EFS Access Point enforcing `www-data` (`33:33`, `0770`) while preserving baked-in `images/book_covers/*.jpg` inside the container image.
- **Health Check & Logging:** `health.php` returns HTTP `200 OK` without blocking on RDS/EFS; `includes/Logger.php` and PHP `error_log` stream to `stderr` for CloudWatch `awslogs`.
