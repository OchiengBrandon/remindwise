# Remindwise

SMS and email engagement and automation for businesses that run on appointments, visits, orders
and recalls: reminders, recalls, two-way inbox, groups, recurring messages and bulk sends.
Every business type is a *business pack* (data, not code). The first pack is an eye clinic.

> The name shown to users comes from the platform setting `platform.product_name`; this README
> uses the default.

## Features

- **Patients / customers**: list and search, profile, consent per channel and category, CSV/Excel
  import and export, groups (fixed lists and smart groups).
- **Scheduling**: appointment types, calendar, Today board, statuses, visits, recall dates.
- **Orders**: board with stages from settings (spectacle orders for the eye clinic pack).
- **SMS**: Onfon Media and a log driver for testing, delivery reports, sender IDs, balance.
- **Messaging**: templates (English and Swahili) with variables, Quick and bulk send with review,
  message log, STOP/START opt-out, quiet hours, reminder rules, recurring messages.
- **Inbox**: two-way SMS; YES/NO/R replies confirm, decline or ask to reschedule appointments with
  automatic acknowledgements; assign, snooze, resolve.
- **Administration**: workspaces, branches, users, roles and permissions, settings with scopes,
  audit log, 2FA and passkeys, platform area for operators.
- **What's new**: the changelog, readable in the app from the user menu.

## Stack

Laravel 13 (PHP 8.3+), Inertia 2 + React 19 + TypeScript, Tailwind CSS v4 + shadcn/ui,
MySQL 8 (PostgreSQL 16 compatible), Pest, Vitest, Larastan level 8.
Runs on shared hosting (cPanel / DirectAdmin, one cron line) and on a VPS (Redis, Horizon).

## Local development

```bash
composer install
```

```bash
npm ci
```

```bash
cp .env.example .env && php artisan key:generate
```

```bash
php artisan migrate --seed
```

```bash
composer run dev
```

Demo sign-in after seeding: `demo@example.com` / `password` (development only).

## Quality checks

```bash
composer lint
```

```bash
composer test
```

```bash
npm run check
```

## Deploying

- DirectAdmin (no SSH needed): [docs/DEPLOY_DIRECTADMIN.md](docs/DEPLOY_DIRECTADMIN.md)
- cPanel: [docs/DEPLOY_CPANEL.md](docs/DEPLOY_CPANEL.md)
- Operations: [docs/RUNBOOK.md](docs/RUNBOOK.md)

## Documentation

Specifications are in [docs/spec](docs/spec), decisions in [docs/DECISIONS.md](docs/DECISIONS.md),
release notes in [CHANGELOG.md](CHANGELOG.md).

## Owner and licence

Created and owned by **Ochieng Brandon**. Proprietary software — see [LICENSE](LICENSE).
All rights reserved.
