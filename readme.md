# Paper Trail Books

**Course:** PGM3002 Cloud Computing

Paper Trail Books is a small online book shop for tech books. You can look at books, read reviews, put books in a cart and place an order. It runs in Docker. On AWS it runs on ECS Fargate, with the database on RDS MySQL 8.4 and uploaded covers on EFS.

## Quick answers

**What is it?**
A website that sells tech books. It is built with PHP 8.3, Apache, MySQL 8.4 and Bootstrap 4.6.

**What is it for?**
It is a class project. It shows how a normal web app can run in the cloud without keeping anything on one server. Sessions live in the database and uploaded pictures live on shared storage, so you can run many copies of the app at the same time.

**Who uses it?**
- **Customers** look at books, save favourites, write reviews, fill a cart and place orders.
- **Admins** add and delete books, set prices and move orders along (placed, shipped, completed, cancelled).
- **Guests** (not logged in) can look and search, but must log in to buy.

**What data does it keep?**
- Books, authors, categories and prices
- User accounts (name, email, role) and password hashes, never plain passwords
- Favourites and reviews
- Carts and orders (the name and delivery address typed at checkout, the books, prices and total)
- Login sessions
- **No card or bank details.** Payment is fake (see below).

**Where are the users?**
Mostly in Australia, so prices are in AUD. The app itself runs in one AWS region, set when you deploy it.

## What it can do

- **Browse and search.** Look by category, sort by Top Rated, Newest or A-Z, and search by title, author or ISBN. Every book shows its price.
- **Accounts.** Sign up, log in, log out, change your profile and password.
- **Favourites and reviews.** Tap the heart to save a book. Write, edit or delete your own reviews.
- **Shopping cart.** On a book page, press **Add to cart**. Guests see **Login to buy** instead. You can have up to 20 copies of one book. In the cart (`cart.php`) you can change how many you want or remove a book. A summary box shows the total.
- **Checkout.** `checkout.php` asks for your full name and delivery address. That's it.
- **My Orders.** `orders.php` shows your past orders with a coloured status badge.
- **Admin: books.** `admin.php` adds a book with a cover picture and a **Price (AUD)** from 0.01 to 9999. Admins can delete a book from its page.
- **Admin: orders.** `admin_orders.php` lists every order with the customer, the books and the total. The admin picks a new status from a dropdown and presses Save.
- **Header.** Customers see a **Cart** button with a number on it. Admins see an **Orders** button. "My Orders" is in the account menu.

### The payment is pretend

There is no real payment. The checkout never asks for a card and nothing is charged. A note on the page says so. When you press "Place order", the order is saved and that's all.

A real shop should not take card numbers on its own server. It would send people to a hosted payment page, like Stripe Checkout, and only save the result.

## The new shop tables

`docker/db_bootstrap.php` makes these by itself when the container starts. You don't need to run any SQL. It is safe to run again and again. It only adds what is missing and never deletes your data.

| Table / column | What it holds |
|---|---|
| `books.price` | Price in AUD, `decimal(8,2)`, default 29.95. Old books get demo prices the first time this column is added. |
| `cart_items` | `user_id`, `book_id`, `quantity` (1 to 20). One row per user and book. |
| `orders` | `id`, `user_id`, `customer_name`, `address`, `total`, `status`, `created_at`. Status is `placed`, `shipped`, `completed` or `cancelled`. |
| `order_items` | `order_id`, `book_id`, `title`, `unit_price`, `quantity`. Title and price are copied when you order, so old orders stay right even if a book changes or gets deleted. |

All of them use foreign keys. When `DB_FORCE_REINIT=true`, these tables are dropped too, along with the rest.

## How it stays safe

- Every database query uses prepared statements.
- Every form that changes something (POST) has a CSRF token. A POST without a good token gets `403`.
- Everything shown on a page is escaped with `htmlspecialchars`.
- Prices come from the `books` table when you order. Prices sent by the browser are ignored.
- The whole order is saved in one transaction. It saves all of it or none of it.
- Admins can't buy. Customers can't open admin pages.
- No passwords or keys are in the code. Put them in environment variables. On AWS use Secrets Manager. Don't commit `.env`.

## What you need

- Docker Desktop (or Docker Engine) with Docker Compose v2
- About 2 GB of free disk space for the images
- A web browser
- Port `8080` free on your computer

For AWS you also need an ECS Fargate service, an RDS MySQL 8.4 database, an EFS file system for covers and an Application Load Balancer.

## How to run it on your computer

1. Open a terminal in this folder.
2. Start it:
   ```bash
   docker compose up -d --build
   ```
3. Wait about 30 seconds the first time. The database needs to start and the seed data needs to load.
4. Open `http://127.0.0.1:8080` in your browser. `http://127.0.0.1:8080/health.php` should say `OK`.
5. Sign up to get a customer account. The local admin login comes from `ADMIN_SEED_EMAIL` and `ADMIN_SEED_PASSWORD` in `docker-compose.yml` (local only, never use those on AWS).
6. To stop it:
   ```bash
   docker compose down
   ```

To start over with a clean database:
```bash
DB_FORCE_REINIT=true docker compose up -d --force-recreate app
docker compose up -d --force-recreate app
```
Run the second line too, so the next restart does not wipe everything again.

## Tips

- See what the startup script did: `docker compose logs app`. Look for lines with `[db_bootstrap]`.
- If the page says it can't reach the database, wait a bit and refresh. MySQL is slow the first time.
- Port 8080 busy? Change `127.0.0.1:8080:80` in `docker-compose.yml` to something like `127.0.0.1:8081:80`.
- Want to test as an admin and a customer at once? Use one normal window and one private window.
- Admin accounts don't get a cart. Use a customer account to try buying.
- Keep `DB_FORCE_REINIT` set to `false` on AWS, or every new task will wipe the database.

## Environment variables

| Variable | What it does | Example |
|---|---|---|
| `DB_HOST` | Database host name | `db` (local) |
| `DB_PORT` | Database port | `3306` |
| `DB_NAME` | Database name | `papertrail_books` |
| `DB_USER` | Database user | From Secrets Manager on AWS |
| `DB_PASSWORD` | Database password | From Secrets Manager on AWS |
| `DB_SSL_CA` | Path to the RDS CA bundle | Empty locally, `/usr/local/share/ca-certificates/rds-global-bundle.pem` on AWS |
| `DB_SSL_VERIFY` | Check the database's TLS certificate | `true` |
| `DB_FORCE_REINIT` | Wipe and reload the database, only when exactly `"true"` | `false` |
| `UPLOAD_DIR` | Where uploaded covers go (EFS on AWS) | `/mnt/papertrail-uploads` |
| `ADMIN_SEED_EMAIL` | Admin account made at startup (optional) | Empty in `.env.example` |
| `ADMIN_SEED_PASSWORD` | Password for that admin (never logged) | From Secrets Manager on AWS |

## How it runs on AWS

- **Sessions in the database.** `includes/DbSessionHandler.php` keeps logins in the `php_sessions` table, so any copy of the app can serve any user. Cookies are marked secure when the load balancer says the request was HTTPS.
- **Shared covers.** Uploaded covers go to `UPLOAD_DIR`, which is an EFS mount. The covers that ship with the app stay in `images/book_covers/`.
- **Health and logs.** `health.php` answers `200 OK` without touching the database. Logs go to stderr, so CloudWatch picks them up.
- **Safe startup.** The startup script takes a MySQL lock first, so two tasks starting together don't both try to set up the database.
