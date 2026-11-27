# News Scraper Dashboard

A Laravel-based internal dashboard for continuously collecting Indonesian news articles. The application discovers articles from recurring listing pages, queues new URLs, extracts article metadata and content, stores the results in a database, and provides an authenticated interface for monitoring the collected data.

## Supported sources

| Source | Default recurring target | Content behavior |
| --- | --- | --- |
| Detik | `https://news.detik.com/` | Full article content |
| Kumparan | `https://kumparan.com/` | Full content from page data, JSON-LD, or DOM |
| Merdeka | `https://www.merdeka.com/` | Full article content |
| Media Indonesia | `https://mediaindonesia.com/politik-dan-hukum` | Sitemap metadata; full content when the page is accessible |

Media Indonesia currently protects regular article pages with Cloudflare. The scraper does not bypass this protection. When a page returns HTTP 403, the application stores metadata from the official news sitemap and marks the article as partial.

## Main features

- Authenticated administration dashboard
- Automatic source rotation every minute
- Recurring discovery of new article URLs
- Duplicate prevention using normalized URL hashes
- Full article and metadata extraction where available
- Retry and backoff handling for failed targets
- Search and filtering by source, category, title, and date
- Article detail pages and links to original sources
- Manual deletion of collected news and scraping targets
- Additional manual targets for supported domains
- Console output showing completed article titles

## Requirements

- PHP 8.2 or later
- Composer
- Node.js and npm
- MySQL 8 or SQLite
- PHP DOM, cURL, Mbstring, OpenSSL, PDO, and XML extensions

## Installation

Clone the repository and install its dependencies:

```bash
git clone <repository-url> news-scrap
cd news-scrap
composer install
npm install
```

Create the environment file and application key:

```bash
cp .env.example .env
php artisan key:generate
```

On Windows Command Prompt, use:

```bat
copy .env.example .env
php artisan key:generate
```

## Database configuration

The default `.env.example` uses SQLite. Create the database file if necessary:

```bash
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
```

For MySQL, update `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=db_news_scrap
DB_USERNAME=root
DB_PASSWORD=
```

Run the migrations and create the administrator account:

```bash
php artisan migrate
php artisan db:seed
```

The default development login is:

```text
Email: admin@demo.com
Password: password
```

Set secure credentials before seeding outside local development:

```dotenv
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=use-a-strong-password
```

## Frontend assets

For local development with automatic asset rebuilding:

```bash
npm run dev
```

For a production build:

```bash
npm run build
```

## Running the application

Start the Laravel web server:

```bash
php artisan serve
```

The dashboard is available at `http://127.0.0.1:8000` by default.

In another terminal, start the Laravel scheduler:

```bash
php artisan schedule:work
```

Keep both processes running. The scheduled scraper rotates between Detik, Kumparan, Merdeka, and Media Indonesia. Restart `schedule:work` after changing scheduler or scraper configuration.

## Running the scraper manually

Process all currently eligible targets:

```bash
php artisan scrape:run --limit=30
```

Process a specific source:

```bash
php artisan scrape:run --source=detik --limit=30
php artisan scrape:run --source=kumparan --limit=30
php artisan scrape:run --source=merdeka --limit=30
php artisan scrape:run --source=mediaindonesia --limit=30
```

Use automatic source rotation:

```bash
php artisan scrape:run --source=auto --limit=30
```

Run continuously without Laravel Scheduler:

```bash
php artisan scrape:run --daemon --limit=30 --sleep=10
```

Do not run daemon mode and `schedule:work` simultaneously unless duplicate workers are intentional.

## Production scheduler

Instead of `schedule:work`, production servers can invoke Laravel Scheduler once per minute.

Linux cron example:

```cron
* * * * * cd /path/to/news-scrap && php artisan schedule:run >> /dev/null 2>&1
```

On Windows, create a Task Scheduler job that runs every minute:

```bat
C:\xampp\php\php.exe C:\path\to\news-scrap\artisan schedule:run
```

Set the task's working directory to the project directory.

## How scraping works

1. The scheduler selects one source using automatic rotation.
2. Its recurring listing target discovers current article URLs.
3. New URLs are stored as pending article targets.
4. Subsequent runs fetch article pages and extract metadata and content.
5. News records are inserted or updated using the normalized URL hash.
6. Failed targets use retry delays before becoming terminal failures.

Deleting a news record does not delete its scraping target. When the parent listing runs again, completed targets without a news record are automatically queued for restoration.

## Tests

Run the full test suite:

```bash
php artisan test
```

Or use the Composer shortcut:

```bash
composer test
```

## Useful commands

```bash
php artisan schedule:list
php artisan route:list
php artisan migrate:status
php artisan optimize:clear
php artisan view:clear
```

## Responsible use

Use this application only where collection is permitted. Respect publisher terms, robots directives, copyright, rate limits, and access controls. The application must not be modified to bypass authentication, paywalls, CAPTCHAs, or anti-bot protections.
