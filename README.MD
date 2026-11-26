# Foorumi

Foorumi is a small, beginner-friendly PHP forum. It uses PHP 8.5, MySQL, and Apache without an external PHP framework.

## Local setup

1. Copy `.env.example` to `.env` and set the MySQL connection values.
2. Create a database and run `database/schema.sql`, then `database/seed.sql`.
3. Configure Apache's document root to `public/` (see `apache/foorumi.conf`).
4. Ensure PHP has the `pdo_mysql` extension enabled.
5. Open the configured local host in a browser.

The project is suitable for `http://localhost/foorumi` when the repository is below the Apache document root. For a quick development server, run `php -S 127.0.0.1:8080 -t public` after setting the environment variables.

The first seeded account is `admin@example.test` / `ChangeMe123!`; change it immediately in a real environment.

## Project layout

- `public/` — the web entry point and static assets
- `src/` — small, explicit application classes
- `database/` — schema and seed SQL
- `apache/` — deployment example
- `tests/` — dependency-free smoke tests

This project intentionally favors readable PHP over framework magic. User content is escaped and Markdown is restricted to safe inline formatting and fenced code blocks.
