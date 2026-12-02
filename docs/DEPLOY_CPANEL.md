# Go-live on cPanel (eye clinic)

A step-by-step checklist to put the clinic on a cPanel account and start sending SMS through Onfon.
Background and other options (VPS, FTP-only hosts, CI deploys) are in `docs/RUNBOOK.md`; DirectAdmin hosts: `docs/DEPLOY_DIRECTADMIN.md`.

## 0. What you need

- cPanel account with **SSH/Terminal**, PHP **8.3 or 8.4**, MySQL 8 / MariaDB 10.6+, AutoSSL.
- A (sub)domain for the app, e.g. `app.clinic.co.ke`.
- Onfon Media account details: **ApiKey**, **ClientId**, **AccessKey** and an approved **Sender ID**.
- On your computer: PHP 8.3+, Composer, Node 22 (to build the release once).

## 1. Build the release (on your computer)

```bash
composer install --no-dev --optimize-autoloader
```

```bash
npm ci && npm run build
```

```bash
deploy/cpanel/package.sh dist
```

This produces `dist/release.tar.gz` and its `.sha256`. (Pushing a `v*` tag runs the same build in
GitHub Actions and deploys it — see RUNBOOK §7.)

## 2. Prepare cPanel

1. **Databases → MySQL® Databases**: create a database and a user; add the user with ALL PRIVILEGES.
2. **Software → MultiPHP Manager**: PHP 8.3 or 8.4 for the domain. **MultiPHP INI Editor**:
   `memory_limit 256M`, `max_execution_time 60`, `upload_max_filesize 20M`.
3. **Advanced → Terminal** (or SSH):
   ```bash
   mkdir -p ~/remindwise/releases ~/remindwise/shared/storage ~/remindwise/incoming
   ```
4. Create `~/remindwise/shared/.env` from `deploy/cpanel/.env.example`: set `APP_URL=https://app.clinic.co.ke`,
   the `DB_*` values, `REMINDWISE_RUNTIME_MODE=shared` and a long random `DEPLOY_HOOK_TOKEN`.
   Leave `APP_KEY` empty — the installer fills it.
5. **Domains → Domains → Manage**: document root `remindwise/current/public`.
   **Security → SSL/TLS Status → Run AutoSSL**.

## 3. Upload and activate

Upload `release.tar.gz` and `release.tar.gz.sha256` to `~/remindwise/incoming/` (File Manager or
`scp`), then in the Terminal:

```bash
cd ~/remindwise/incoming && tar -xzf release.tar.gz -O ./deploy/cpanel/remote-deploy.sh > remote-deploy.sh
```

```bash
REMINDWISE_ROOT=$HOME/remindwise bash remote-deploy.sh $HOME/remindwise/incoming/release.tar.gz
```

## 4. Install and create the clinic

```bash
cd ~/remindwise/current && php artisan remindwise:install
```

The installer generates the key, migrates, seeds settings, creates the **platform owner** and prints
the cron line. Then create the clinic workspace with its owner login (applies the eye-clinic pack:
wording, appointment types, spectacle order stages, English + Swahili templates and reminders):

```bash
php artisan remindwise:create-workspace "Eldoret Eye Centre" --type=eye_clinic --branch="Eldoret Town" --owner-name="Clinic Owner" --owner-email=owner@clinic.co.ke --owner-password='Choose-a-strong-one-2026'
```

## 5. Cron (one line)

**Advanced → Cron Jobs → Once Per Minute** with the line printed by the installer, for example:

```
* * * * * cd /home/USER/remindwise/current && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

It sends due messages, runs reminders and recurring schedules, marks no-shows and drains the queue.
Check with:

```bash
php artisan remindwise:doctor
```

## 6. Connect Onfon

1. Sign in at `https://app.clinic.co.ke/login` as the clinic owner.
2. **SMS providers → Add provider**: driver *Onfon Media*, name, **Sender ID**, ApiKey, ClientId,
   AccessKey. Keep *Default provider* on.
3. Press **Test & balance** — it shows your Onfon credit. Then **Send test SMS** to your phone.
4. Copy the **Delivery report URL** from the provider card into the Onfon portal
   (*HTTP Web push DLR*). Delivery statuses then appear in the **Message log**.

If Onfon changes an endpoint, edit *Advanced configuration* on the provider (base URL, paths, status
map) — no redeploy needed.

## 7. Clinic settings to review (Settings screen)

- **General**: business name, support phone and email, address (used in messages).
- **Messaging → Quiet hours**: window and days when reminders and promotions wait.
- **Messaging → Reply keywords**: STOP/START words (multi-language).
- **SMS**: maximum parts per message, marketing footer.
- **Scheduling**: no-show grace period, slot length.
- **Appointment types**, **SMS templates**, **Reminders** and **Recurring messages** each have their
  own screen; everything is editable.

## 8. Daily use

| Task | Where |
|---|---|
| Register a patient / import a spreadsheet | Patients → Add / Import |
| Book, move, cancel an appointment | Calendar (or Today → Walk-in) |
| Check patients in and out | Today board |
| Track spectacles: ordered → lab → ready → collected | Spectacle Orders |
| Send a message to one person, a group or typed numbers | Send SMS |
| See what was sent and delivered; retry failures | Message log |

Moving an order to **Ready for collection** sends the "spectacles ready" SMS and schedules the 7- and
30-day reminders; marking it **Collected** stops them. Booking sends a confirmation and schedules the
2-day and same-day reminders; moving or cancelling the appointment updates them.

## 9. Updating later

Build a new release (step 1), upload to `incoming/`, and run step 3 again. Roll back with:

```bash
~/remindwise/current/deploy/cpanel/remote-deploy.sh --rollback
```
