<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

---

## Telegram bot (long polling)

This project runs a Telegram bot using **long polling** (`getUpdates`) via the
[`irazasyed/telegram-bot-sdk`](https://github.com/irazasyed/telegram-bot-sdk)
package. No public webhook or HTTPS endpoint is required.

### Setup

1. Create a bot with [@BotFather](https://core.telegram.org/bots#botfather) and copy the token.
2. Add the token to `.env`:

   ```dotenv
   TELEGRAM_BOT_TOKEN=123456:ABC-DEF...
   ```

3. Make sure the database is migrated (needed for the cache-backed offset):

   ```bash
   php artisan migrate
   ```

### Run the bot

```bash
php artisan telegram:poll
```

Useful options:

| Option        | Description                                                  |
|---------------|--------------------------------------------------------------|
| `--once`      | Process the pending updates once and exit.                   |
| `--timeout=`  | Long-polling timeout in seconds (default: `TELEGRAM_POLL_TIMEOUT`). |
| `--sleep=`    | Seconds to wait before retrying after a failed request.      |

The update offset is stored in the cache under `telegram:poll:offset`, so a
restart does not re-process already handled updates. In production, keep the
command alive with Supervisor, systemd, or a similar process manager.

### Code structure

Telegram-specific code lives in a single feature namespace (`App\Telegram`):

```text
app/
├─ Console/Commands/TelegramPoll.php     # thin Artisan entry point
├─ Http/Controllers/Api/
│  └─ TelegramStatusController.php       # monitoring endpoint
└─ Telegram/
   ├─ Commands/                          # bot commands registered in config/telegram.php
   │  ├─ StartCommand.php
   │  ├─ InfoCommand.php
   │  ├─ StatusCommand.php
   │  ├─ UsersCommand.php
   │  └─ AddUserCommand.php
   ├─ Conversations/                     # multi-step flows (state kept in cache)
   │  ├─ AddUserConversation.php
   │  └─ ConversationStore.php
   ├─ Support/
   │  └─ AdminGate.php                   # TELEGRAM_ADMIN_IDS allow-list
   ├─ UpdateHandler.php                  # routes an update to commands / replies
   ├─ LongPolling.php                    # the getUpdates loop (callback driven)
   └─ OffsetStore.php                    # persists the update offset
```

Artisan commands stay in `app/Console/Commands` (Laravel auto-discovers them).
Bot commands live next to the rest of the Telegram domain rather than under a
generic `app/Commands` directory, which would compete with the console one.

### Commands

- `/start` — welcome message.
- `/info` — bot identity, **your user ID / chat ID** and whether you have admin
  access, plus the list of commands.
- `/status` — bot information (`getMe`).
- `/users` — application users, newest first (name, email, phone).
- `/adduser` — guided creation of a user (name → email → phone → password → confirm).
- `/help` — generated list of available commands (built into the SDK).

`/users` and `/adduser` expose or modify personal data, so set
`TELEGRAM_ADMIN_IDS` (comma separated Telegram user IDs) to limit who can run
them. When the list is empty the check is skipped — fine locally, not for
production.

A denied user is not left guessing: the refusal message points to `/info`, which
prints their user ID and their current access status, so they can send that ID to
the admin to be added.

### Guided flows (`/adduser`)

Telegram updates are stateless, so `/adduser` stores its progress in the cache
under `telegram:conversation:{chat_id}` (see `TELEGRAM_CONVERSATION_TTL`,
default 900s). Each answer is validated with the same rules the default Laravel
registration uses (`required`, `max:255`, `lowercase`, `email`,
`unique:users`, `Password::defaults()`), including password confirmation.

- Errors are reported immediately and the same question is asked again.
- `/skip` leaves the phone empty, `/cancel` aborts and forgets everything.
- The plain password is never cached — only its hash, which is checked against
  the confirmation entry.
- Other commands (`/start`, `/help`, ...) keep working mid-flow.

Plain text messages are echoed back as a starting point.

### HTTP API

The bot itself does not need HTTP, but a tiny API is available for monitoring:

- `GET /api/health` — `{"status":"ok","time":"..."}`
- `GET /api/telegram/status` — configured state and last polling offset.

Configuration lives in `config/telegram.php`; the long-polling settings are
read from `TELEGRAM_POLL_TIMEOUT` and `TELEGRAM_ALLOWED_UPDATES` in `.env`.
