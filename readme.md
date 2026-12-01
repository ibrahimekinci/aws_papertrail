# Paper Trail Books

An online book shop for PGM3002 Cloud Computing. Built with PHP 8.3, MySQL 8.4 and Docker, and runs on AWS (ECS Fargate, RDS, EFS).

## Run it

You need Docker Desktop.

```bash
docker compose up -d --build
```

Open http://127.0.0.1:8080

The local admin login is in `docker-compose.yml` (`ADMIN_SEED_EMAIL` / `ADMIN_SEED_PASSWORD`). Sign up to get a customer account.

Stop it with `docker compose down`.

## What it does

- **Customers:** browse, search, sign up, add to cart, check out, see their orders.
- **Admins:** manage books, categories, customers and orders.
- **Payment is fake.** No card details are collected.

The database sets itself up when the app starts (`docker/db_bootstrap.php`).
