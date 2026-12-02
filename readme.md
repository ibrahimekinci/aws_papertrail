# Paper Trail Books

**Course:** PGM3002 Cloud Computing

Paper Trail Books is a small online book shop for tech books. You can look at books, read reviews, put books in a cart and place an order. It runs in Docker. On AWS it runs on ECS Fargate, with the database on RDS MySQL 8.4 and uploaded covers on EFS.

## Quick answers

### 1.1 What do we want to accomplish with our application?
We want the website to be reliable, fast and keep running when heaps of customers are visiting at the same time by running it on a cloud server (AWS). Our main goal is to ease the staff and customers by automating the manual bookshop work. We want customers to find books, check its price, stock and order it in just a couple clicks. We also want to let staff monitor books, add books with ease, update stock, get customer details in one place.

### 1.2 What is its purpose?
The main purpose is to make buying and selling books quicker and easier for its staff and the customers. Our implementation demonstrates a secure cloud, cost effective cloud design, a managed database, shared file storage, and encrypted connections. As per the business want and need (Australian Institute of Technology, n.d.).

### 1.3 Whom does it serve?
The application mostly serves two user groups which are customers and administrators. The customers can browse, search, learn about books and buy books with ease. The authorised staff can add, remove or update books details. Other than that, business owners will also be in advantage as research shows that a good website builds customer loyalty (Otim & Grover, 2006).

### 1.4 What kind of data will it collect?
The database keeps book titles, authors, categories, book relationships, user accounts, password hashes, favourites, reviews, cart and login sessions. Uploaded images are stored as files in the cloud rather than in the database. It also keeps customer contact numbers and shipping addresses, and every order with its books, prices, total and delivery address. A complete bookstore will also need a secure payment, however we haven’t finished the payment technical side. That being said, real card numbers are not collected by this demonstrated version.

### 1.5 Where is the user base located
Most of our customers are in Australia, so prices are shown in Australian dollars. The AWS infrastructure is hosted in Stockholm, the main reason is because the university AWS account blocks the Sydney region through AWS.

## What it can do

- **Browse and search.** Look by category, sort by Top Rated, Newest or A-Z, and search by title, author or ISBN. Every book shows its price. The book page also shows the publisher, edition and whether it's in stock.
- **Accounts.** Sign up with your name, email, contact number and shipping address. Log in, log out, and change your details and password on your profile.
- **Favourites and reviews.** Tap the heart to save a book. Write, edit or delete your own reviews.
- **Shopping cart.** On a book page, press **Add to cart**. Guests see **Login to buy** instead. You can have up to 20 copies of one book, and never more than the shop has in stock. Sold-out books show **Out of stock** and can't be added. In the cart (`cart.php`) you can change how many you want or remove a book. A summary box shows the total.
- **Checkout.** `checkout.php` asks for your full name and delivery address. Your saved address is already filled in. If a book sells out while it's in your cart, checkout stops and tells you.
- **My Orders.** `orders.php` shows your past orders with a coloured status badge.
- **Admin: books.** `admin_books.php` lists every book with its price and stock. From there an admin can **add** (`admin.php`), **edit** (`admin_book_edit.php`) or **delete** a book. Admins can set the title, authors, category, price, stock, publisher, edition, year, ISBN, description and cover.
- **Admin: categories.** `admin_categories.php` adds, renames and deletes categories. A category can only be deleted when no books are in it.
- **Admin: customers.** `admin_customers.php` lists customers with their contact details and orders. An admin can edit a customer's details (`admin_customer_edit.php`) or **deactivate** the account. A deactivated customer is logged out and can't log back in, but their orders are kept. They can be reactivated later.
- **Admin: orders.** `admin_orders.php` lists every order with the customer, the books and the total. The admin picks a new status from a dropdown and presses Save. Cancelling an order puts the books back in stock, and a cancelled order can't be reopened.
- **Header.** Customers see a **Cart** button with a number on it. Admins see a **Manage** menu (Books, Categories, Customers, Orders) and **+ Add Book**. "My Orders" is in the account menu.

### Things the scenario asks for that we left out

The scenario's admin diagram has "add/delete credit card". We didn't build it on purpose. Payment is simulated, so the shop never stores card details at all (see below).

### The payment is pretend

There is no real payment. The checkout never asks for a card and nothing is charged. A note on the page says so. When you press "Place order", the order is saved and that's all.

A real shop should not take card numbers on its own server. It would send people to a hosted payment page, like Stripe Checkout, and only save the result.

## The new shop tables

`docker/db_bootstrap.php` makes these by itself when the container starts. You don't need to run any SQL. It is safe to run again and again. It only adds what is missing and never deletes your data.

| Table / column | What it holds |
|---|---|
| `books.price` | Price in AUD, `decimal(8,2)`, default 29.95. Old books get demo prices the first time this column is added. |
| `books.stock` | How many copies are left. Default 10. Goes down when someone orders and back up when an order is cancelled. |
| `books.publisher`, `books.edition` | Text, can be empty. Admins fill them in on the Edit page. |
| `users.phone`, `users.address` | The customer's contact number and shipping address. Asked for at sign-up. Older accounts start empty and fill them in on their profile. |
| `cart_items` | `user_id`, `book_id`, `quantity` (1 to 20). One row per user and book. |
| `orders` | `id`, `user_id`, `customer_name`, `address`, `total`, `status`, `created_at`. Status is `placed`, `shipped`, `completed` or `cancelled`. |
| `order_items` | `order_id`, `book_id`, `title`, `unit_price`, `quantity`. Title and price are copied when you order, so old orders stay right even if a book changes or gets deleted. |

All of them use foreign keys. When `DB_FORCE_REINIT=true`, these tables are dropped too, along with the rest.

## How it stays safe

- Every database query uses prepared statements.
- Every form that changes something (POST) has a CSRF token, including login and sign-up. A POST without a good token gets `403`.
- Everything shown on a page is escaped with `htmlspecialchars`.
- Prices come from the `books` table when you order. Prices sent by the browser are ignored.
- The whole order is saved in one transaction, stock included. It saves all of it or none of it, and two people can't buy the last copy at the same time.
- Admins can't buy. Customers can't open admin pages. Admins can't see passwords.
- Every page checks that the logged-in account is still active.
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
- Want to see "Out of stock"? Edit a book and set **Copies in stock** to 0.
- Passwords need at least 8 characters.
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

## References

Australian Institute of Technology (n.d.) *PGM3002 Cloud Computing, Assessment Briefs 1–3: Paper Trail Books*. Unpublished course material.

Otim, S. and Grover, V. (2006) 'An empirical study on Web-based services and customer loyalty', *European Journal of Information Systems*, 15(6), pp. 527–541. doi:10.1057/palgrave.ejis.3000652.
