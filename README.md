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

## Admin access

Run migrations, then supply an initial admin email and password through the environment
before running `php artisan db:seed --class=AdminSeeder`. Set these variables before
caching Laravel configuration. The seeder does not change an existing admin password
or promote an existing non-admin account. `php artisan db:seed` also runs this seeder.

Visit `/admin/login` (or `/login`) to sign in. Use a strong password and keep it out of source control.
Change the supplied default password before using the application for an event.

Any admin can operate the raffle. There is no separate approval step; arrange
independent oversight if required. The developer must not operate the official draw.

## Employee import

The admin dashboard accepts CSV files and Excel workbooks (`.xlsx`) using the
Employee Master column names from the raffle reference workbook. A CSV template is
available on the dashboard. Employee ID, name, category, core-service flag and
president status must be valid; blank reported service is accepted for review.
Re-imports match by employee ID and retain existing registration and winner status.
Earlier participants without a spreadsheet ID remain historical and are excluded
from the current registration pool. Attendance and general status in the workbook
are not imported as check-ins or winner records.
Use the dashboard's employee list to search and filter registered attendees, or
edit imported employee details before the raffle is locked. The employee ID,
check-in and winner records are preserved; re-importing the same employee ID can
overwrite edited roster details.

## Special draw

From the admin dashboard, open **Special draw and ranking**, enter a title and up
to 100 names (one per line), then draw to randomly rank every entry. The result
and previous special draws remain available after refresh. Identical names are
separate entries. Special draws do not change official raffle winners, eligibility,
prize stock, or quotas. Run the new database migration when deploying the update.

## Official raffle

1. Import the employee master and have attendees check in on the registration page.
2. Open **Prize Configuration** on the admin dashboard. Enter each prize's ID, name,
   category, quantity and unit value, and mark purchased items confirmed.
3. Enter and save planned counts before check-in in the full-roster planning table.
   The actual-winners table below reflects the saved counts. Edit the same planning
   table after a draw to revise them.
   The plan must follow group eligibility and not exceed the eligible roster.
   Draws are limited by confirmed stock and checked-in eligible employees. When
   stock is below the plan, groups share the available prizes and not every planned
   winner can be drawn. Only checked-in employees can win. Some attendees may not win, and some
   prizes may remain unused. If no plan is saved, automatic allocation requires
   enough matching inventory for every attendee with a valid category and core-service
   flag. Invalid records do not block the draw but are excluded from the eligible pool.
   An older-system winner flag does not exclude someone without a win in the current
   raffle round. Admins may later adjust the
   plan and prize inventory without reducing counts below recorded wins. Prizes can
   be added or edited after drawing starts; awarded prize IDs, names and categories
   cannot change. Refresh the draw screen after inventory changes. If the selected
   prize changes during a shuffle, start a new shuffle.
   Changes are audited; a shortage in one category does not block other draws.
4. Open **Separate Raffle Screen** from the dashboard. Select the expected number
   of winners for the current prize, then shuffle and stop. The first shuffle
   validates the plan and locks roster edits and imports automatically. Late
   check-ins remain open and enter the next shuffle, not one already in progress;
   eligibility still depends on category, planned counts, and remaining prizes.
   Each shuffle records its eligible pool in the audit before the draw.
   Choose manual stop or set an automatic stop time in seconds; automatic stop also
   waits until every name has appeared once. Manual Stop remains available in either
   mode. Keep the draw page open: inactive tabs may delay timers.
   The drum cycles through all checked-in employees who have not won the current
   round, even if they are ineligible for the selected prize; the server selects
   winners only from that prize's eligible pool.
   The winners jar shows the current draw's winners and clears when the next
   shuffle starts; the full history remains in Prize Configuration and the audit.
   Use Full screen for a simplified display; Escape or Exit full screen restores it.
   General prizes can be drawn in any order; President prizes follow
   the general draw. Each attendee can win once in the general draw, and eligible
   category 2 attendees can also win once in the President draw, including previous
   general winners. The pool choice is recorded in the audit and cannot change
   when retrying a saved draw.
   The next available prize is selected automatically, including President after
   the general draw. The drumroll plays while shuffling and winner music starts at
   0:31 when results appear. A local file can optionally replace the drumroll until
   the page is reloaded; browsers may require pressing Play music.
5. View the attendance-based allocation table and recorded winners by prize category
   in Prize Configuration. Download the audit there; it includes the locked inputs,
   remaining quotas, recorded changes and draw details.

In Prize Configuration, separate confirmation-protected controls reset official
winners or imported employees' check-ins. Reset winners first if any exist.
These controls unlock the raffle and keep prize settings and planned counts.
Previous records remain in the downloadable audit; stale draw requests are rejected.
Run `php artisan migrate` before using these controls after updating the application.

The draw is selected on the server. If a response is interrupted, use **Retry saved
draw** in the same browser rather than starting another draw. Recent winners remain
visible after reloading. The saved request is local to that browser.

## Isolated test mode

Test mode uses `storage\app\raffle-test.sqlite`, separate accounts and a separate
session cookie. It requires PHP's `pdo_sqlite` extension. Do not use cached
configuration for test mode. In a separate PowerShell session, set `RAFFLE_MODE`
to `test`, verify that the default connection is `raffle_test`, create the SQLite
file if it does not already exist, and run migrations:

```powershell
$env:RAFFLE_MODE = 'test'
php artisan config:show database.default
New-Item -ItemType File -Path storage\app\raffle-test.sqlite
php artisan migrate --no-interaction
```

If the test database already exists, do not overwrite it; reuse it only if appropriate.
Stop if the connection is not `raffle_test`. Seed separate test admins and designate
their roles before starting a separate test server. Confirm the red **TEST MODE**
banner is visible. Never use real employee data for practice.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
