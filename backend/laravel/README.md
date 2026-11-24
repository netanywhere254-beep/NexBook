# NexBook backend

Laravel 13 / PHP 8.3 application. The repository root contains product documentation and the browser prototype.

## Install

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan test
php artisan serve
```

Configure a dedicated database in `.env` first. The default sample uses MySQL. Do not use production credentials in local development.

The active organization middleware is registered as `organization.active`. All NexBook financial routes require an authenticated, email-verified user and active organization membership.
