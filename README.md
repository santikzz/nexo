<p align="center">
  <img src="public/logo.png" alt="Nexo" width="72" height="72" />
</p>

<h1 align="center">Nexo</h1>

<p align="center">
  The self-hosted desk for client work.<br />
  Tasks, issues, time, invoices and documents for your team, plus a portal your clients sign in to.
</p>

<p align="center">
  <a href="#features">Features</a> ·
  <a href="#self-hosting">Self-hosting</a> ·
  <a href="#development">Development</a> ·
  <a href="#api-and-mcp">API</a> ·
  <a href="#contributing">Contributing</a>
</p>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-AGPL--3.0-2385c2?style=flat-square&labelColor=18181b" alt="License: AGPL-3.0" /></a>
  <a href="https://laravel.com"><img src="https://img.shields.io/badge/Laravel-12-3f3f46?style=flat-square&logo=laravel&logoColor=FF2D20&labelColor=18181b" alt="Laravel 12" /></a>
  <a href="https://www.php.net"><img src="https://img.shields.io/badge/PHP-8.2+-3f3f46?style=flat-square&logo=php&logoColor=8892BF&labelColor=18181b" alt="PHP 8.2+" /></a>
  <a href="https://react.dev"><img src="https://img.shields.io/badge/React-19-3f3f46?style=flat-square&logo=react&logoColor=61DAFB&labelColor=18181b" alt="React 19" /></a>
  <a href="https://www.typescriptlang.org"><img src="https://img.shields.io/badge/TypeScript-5-3f3f46?style=flat-square&logo=typescript&logoColor=3178C6&labelColor=18181b" alt="TypeScript 5" /></a>
  <a href="https://tailwindcss.com"><img src="https://img.shields.io/badge/Tailwind-4-3f3f46?style=flat-square&logo=tailwindcss&logoColor=06B6D4&labelColor=18181b" alt="Tailwind CSS 4" /></a>
  <a href="https://www.postgresql.org"><img src="https://img.shields.io/badge/PostgreSQL-16-3f3f46?style=flat-square&logo=postgresql&logoColor=699EDF&labelColor=18181b" alt="PostgreSQL 16" /></a>
  <a href="#self-hosting"><img src="https://img.shields.io/badge/Docker-ready-3f3f46?style=flat-square&logo=docker&logoColor=2496ED&labelColor=18181b" alt="Docker ready" /></a>
</p>

<br />

<p align="center">
  <img src="public/screenshot.jpg" alt="The Nexo task board of a project, with columns from Backlog to Done" width="100%" />
</p>

## Features

| Area | What you get |
|---|---|
| **Projects and tasks** | Board, table and calendar views. Custom columns, priorities, tags, planned dates, recurring tasks and goals with measurements |
| **Client portal** | Clients sign in as guests, report issues and follow each issue on a timeline. You share projects, documents and folders per client |
| **Time and billing** | Timers on tasks, manual entries, monthly timesheets, hourly rates, and invoices with payments and PDF export |
| **Documents** | Block editor, folders, sharing, public links, trash, previews for PDF, DOCX and XLSX, and full-text search |
| **Team tools** | Calendar with two-way Google sync, a prompt library with a playground, a personal to-do list, and a vault encrypted with libsodium that unlocks with a password or a passkey |
| **Platform** | Roles with global and per-project permissions, two-factor codes, passkeys, Google sign-in, real-time and Telegram notifications, an audit log, a REST API, an MCP server, English and Spanish |

## Self-hosting

`docker-compose.yml` runs the app (FrankenPHP with Laravel Octane, queue workers, the scheduler and Reverb), PostgreSQL, Redis and Meilisearch.

1. Clone the repository and create the environment file:

   ```bash
   git clone https://github.com/santikzz/nexo.git
   cd nexo
   cp .env.example .env
   ```

2. Set these values in `.env`:

   ```dotenv
   APP_KEY=base64:...        # openssl rand -base64 32
   APP_ENV=production
   APP_DEBUG=false
   DEBUGBAR_ENABLED=false
   LOG_LEVEL=warning
   APP_URL=https://nexo.example.com
   APP_FORCE_HTTPS=true
   DB_PASSWORD=...           # required by the postgres image
   MEILISEARCH_KEY=...       # 16 characters or more
   REVERB_APP_ID=...
   REVERB_APP_KEY=...
   REVERB_APP_SECRET=...
   REVERB_HOST=nexo.example.com
   REVERB_PORT=443
   REVERB_SCHEME=https
   ```

3. Build and start the stack. The container runs the migrations on each start.

   ```bash
   docker compose up -d --build
   ```

4. Create the default roles, the search index settings and the first admin:

   ```bash
   docker compose exec app php artisan db:seed --force
   docker compose exec app php artisan scout:sync-index-settings
   docker compose exec app php artisan user:create --role=admin
   ```

The app listens on `127.0.0.1:8000` and Reverb on `127.0.0.1:8080`. Put a reverse proxy with TLS (Caddy, Nginx or Traefik) in front of both ports. The build compiles the `REVERB_*` values into the frontend, so rebuild the image after you change them.

```bash
docker compose logs -f app                                  # container output
docker compose exec app tail -f storage/logs/laravel.log    # application log
```

### Configuration

Every integration is optional. A feature stays off while its variables are empty.

| Feature | Variables | Notes |
|---|---|---|
| Email | `MAIL_*` | Invitations, verification, password reset and sign-in codes. `MAIL_FROM_ADDRESS` is also the contact address on `/privacy` and `/tos` |
| Google sign-in | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Redirect URI: `{APP_URL}/auth/google/callback` |
| Google Calendar sync | the Google variables, `GOOGLE_CALENDAR_REDIRECT_URI` | Turn on the Google Calendar API in your Google Cloud project |
| Telegram notifications | `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME`, `TELEGRAM_WEBHOOK_SECRET` | See the setup below |
| Captcha on sign-up | `TURNSTILE_ENABLED`, `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` | Cloudflare Turnstile |
| S3 or R2 storage | `MEDIA_PUBLIC_DISK`, `MEDIA_PRIVATE_DISK`, `AWS_*` or `R2_*` | The disks are in `config/filesystems.php` |

<details>
<summary><b>Telegram bot setup</b></summary>
<br />

1. Create a bot with [@BotFather](https://t.me/BotFather) (`/newbot`).
2. Set `TELEGRAM_BOT_TOKEN` and `TELEGRAM_BOT_USERNAME` (without the `@`).
3. Set `TELEGRAM_WEBHOOK_SECRET` to a random value. Make sure that `APP_URL` is the public HTTPS URL.
4. Run `php artisan telegram:webhook`. Run it again when `APP_URL` or the secret changes.

Each person then connects a chat in **My account > Notifications**.

A bot has one webhook. For local development, use a second bot and a tunnel, because Telegram cannot reach `localhost`:

```bash
cloudflared tunnel --url http://localhost:8000
php artisan telegram:webhook --url=https://<name>.trycloudflare.com
```

</details>

## Development

**Requirements:** PHP 8.2+ with the `redis`, `gd`, `pdo_pgsql` and `sodium` extensions, Composer, Node.js with pnpm, Bun, PostgreSQL 16, Redis 7 and Meilisearch 1.15. Nexo uses PostgreSQL features such as `ILIKE`, so MySQL does not work.

1. Install the dependencies:

   ```bash
   git clone https://github.com/santikzz/nexo.git
   cd nexo
   composer install
   pnpm install
   cp .env.example .env
   php artisan key:generate
   ```

2. Point `.env` to your local services:

   ```dotenv
   DB_HOST=127.0.0.1
   DB_PASSWORD=your-password
   REDIS_HOST=127.0.0.1
   MEILISEARCH_HOST=http://127.0.0.1:7700
   TURNSTILE_ENABLED=false
   REVERB_APP_ID=nexo
   REVERB_APP_KEY=any-random-string
   REVERB_APP_SECRET=another-random-string
   ```

3. Create the database, the search index settings and the first admin:

   ```bash
   php artisan migrate --seed
   php artisan storage:link
   php artisan scout:sync-index-settings
   php artisan user:create --role=admin
   ```

4. Start the server, Vite, the queue worker and Reverb, then open http://localhost:8000:

   ```bash
   bun run dev:all
   ```

Run the checks before you push:

```bash
php artisan test
pnpm types
pnpm lint
./vendor/bin/pint
```

<details>
<summary><b>Rebuild the search index from existing data</b></summary>
<br />

```bash
php artisan documents:backfill-search-text
php artisan scout:import "App\Models\Document"
php artisan scout:import "App\Models\Prompt"
php artisan scout:import "App\Models\Task"
```

</details>

<details>
<summary><b>Troubleshooting on Windows</b></summary>
<br />

**`Redis PHP extension is not installed`**
Download `php_redis.dll` from [PECL](https://pecl.php.net/package/redis) (x64, non-thread-safe, for your PHP version). Put it in the PHP `ext` folder, add `extension=redis` to `php.ini`, then run `php artisan redis:check`.

**`cURL error 60: SSL certificate problem`**
Download [`cacert.pem`](https://curl.se/ca/cacert.pem) to your PHP folder and add `curl.cainfo = "C:\php\cacert.pem"` to `php.ini`.

</details>

## API and MCP

Each person creates personal access tokens in **Settings**. Admins decide who can use the API through permissions.

- **REST API** at `/api`, with OpenAPI docs at `/docs/api`
- **MCP server** at `/mcp` for Claude Code, Codex, Cursor and other MCP clients. Send the token as `Authorization: Bearer <token>`

## Built with

| Layer | Stack |
|---|---|
| Backend | Laravel 12, Octane on FrankenPHP, Sanctum, Reverb, Scout, Spatie Permission |
| Frontend | React 19, TypeScript, Inertia, Tailwind CSS 4, shadcn/ui, TanStack Query and Table |
| Editors | BlockNote, Tiptap |
| Data | PostgreSQL 16, Redis 7, Meilisearch |
| Tests | Pest |

## Contributing

Issues and pull requests are welcome. Add or update the tests for your change, and run the checks from [Development](#development) before you open a pull request.

[CLAUDE.md](CLAUDE.md) describes the code conventions and [DESIGN.md](DESIGN.md) describes the design system.

## License

Nexo is free software under the [GNU Affero General Public License v3.0](LICENSE). If you run a modified version of Nexo as a network service, you must give its users the source code of that version.

<sub>Copyright © <a href="https://github.com/nebulasolutionsx">Nebula Solutions</a></sub>
