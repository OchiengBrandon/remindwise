# Go-live on DirectAdmin (eye clinic)

The same release and deploy script as cPanel (`docs/DEPLOY_CPANEL.md`); only the panel steps differ.
Menu names below are DirectAdmin's *Evolution* skin; the older *Enhanced* skin has the same items
under similar names.

Replace `USER` with your DirectAdmin username and `app.clinic.co.ke` with your (sub)domain.

## Fastest: one-command deploy from Windows (FTP - no SSH needed)

`deploy/directadmin/deploy.ps1` builds on your PC, uploads over FTP (curl.exe, built into Windows),
and one DirectAdmin cron job (`~/remindwise/bin/cron.sh`, every minute) does the server side:
checks, zero-downtime activation, first install, and the app scheduler. Hosts with SSH can use
`"transport": "ssh"` instead. In PowerShell, in the project folder:

1. `powershell -ExecutionPolicy Bypass -File deploy\directadmin\deploy.ps1` creates
   `deploy\directadmin\deploy.config.json` (git-ignored). Fill in `host`, `user` (DirectAdmin user,
   also the FTP login), `docroot` (`domains/<domain>/public_html`, or
   `domains/<parent>/public_html/<sub>` for a subdomain) and `app_url`. `php_bin` may stay empty:
   the server finds PHP 8.3+ itself.
2. Create the database in DirectAdmin > MySQL Management.
3. `... deploy.ps1 -Setup` asks for the database login, your platform-owner login and the clinic
   (name, branch, owner login), and uploads them with the cron runner. Then, once in DirectAdmin:
   **Cron Jobs**, every minute: `/bin/bash /home/<user>/remindwise/bin/cron.sh >/dev/null 2>&1`,
   and **SSL Certificates** (Let's Encrypt).
4. `... deploy.ps1 -Check` - server checks (PHP, extensions, `proc_open`, write access, folder
   modes, domain folder, `.env`, database login, disk space).
5. `... deploy.ps1` - first deploy and **every update**: git pull, composer, npm build, upload, then
   waits for the server and prints its log. The first deploy also creates the logins and the clinic
   (the uploaded answers are deleted afterwards).
6. `... deploy.ps1 -Rollback` - previous release. `... deploy.ps1 -Log` - server deploy log.

FTP over TLS is required by default; if the host's certificate does not match its IP, set
`"ftp_tls": "insecure"`. To skip the password prompt, add `"ftp_password"` to `deploy.config.json` (git-ignored, never packed into a release) or set `REMINDWISE_FTP_PASSWORD` in your session.

The manual steps below are for hosts with SSH.

## 0. What you need

- DirectAdmin account with **SSH access** (ask the host to enable it if *SSH Keys* is missing),
  PHP **8.3 or 8.4**, MySQL 8 / MariaDB 10.6+.
- Onfon Media: **ApiKey**, **ClientId**, **AccessKey** and an approved **Sender ID**.
- On your computer: PHP 8.3+, Composer, Node 22.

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

You get `dist/release.tar.gz` and `dist/release.tar.gz.sha256`.

## 2. Prepare DirectAdmin

1. **Domain**: *Account Manager → Domain Setup → Add New* → `app.clinic.co.ke`
   (or use a subdomain under *Subdomain Management*).
2. **PHP version**: *Account Manager → Domain Setup → (your domain) → PHP Version* → 8.3 or 8.4.
   On CloudLinux hosts use *Select PHP Version* instead and tick these extensions:
   `bcmath, ctype, curl, dom, fileinfo, gd, intl, mbstring, openssl, pdo_mysql, sodium, tokenizer, xml, zip, exif`.
   Set `memory_limit 256M`, `max_execution_time 60`, `upload_max_filesize 20M` (*PHP Settings* / *Options*).
3. **Database**: *Account Manager → MySQL Management → Create New Database*. DirectAdmin prefixes
   names with your username, e.g. `USER_remindwise` / user `USER_remindwise`. Note the password.
4. **SSL**: *Account Manager → SSL Certificates → Free & automatic certificate from Let's Encrypt*
   for the domain.
5. **SSH**: *Account Manager → SSH Keys* → add your public key, then `ssh USER@your-server`.

## 3. Find the PHP command-line binary

DirectAdmin often has several PHP versions; plain `php` may be an older one. In SSH:

```bash
ls /usr/local/php8*/bin/php /opt/alt/php8*/usr/bin/php 2>/dev/null
```

Pick the 8.3 or 8.4 one (e.g. `/usr/local/php84/bin/php` or `/opt/alt/php84/usr/bin/php`) and save it:

```bash
echo 'export PHP_BIN=/usr/local/php84/bin/php' >> ~/.bashrc && source ~/.bashrc && $PHP_BIN -v
```

## 4. Folders and settings file

```bash
mkdir -p ~/remindwise/releases ~/remindwise/shared/storage ~/remindwise/incoming
```

Upload `release.tar.gz` and `release.tar.gz.sha256` to `~/remindwise/incoming/` (File Manager or `scp`), then:

```bash
cd ~/remindwise/incoming && tar -xzf release.tar.gz -O ./deploy/cpanel/.env.example > ~/remindwise/shared/.env
```

Edit `~/remindwise/shared/.env` (File Manager → Edit, or `nano`): `APP_URL=https://app.clinic.co.ke`,
`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` from step 2.3, `REMINDWISE_RUNTIME_MODE=shared`, and a long
random `DEPLOY_HOOK_TOKEN`. Leave `APP_KEY` empty.

## 5. Activate the release

```bash
cd ~/remindwise/incoming && tar -xzf release.tar.gz -O ./deploy/cpanel/remote-deploy.sh > remote-deploy.sh
```

```bash
REMINDWISE_ROOT=$HOME/remindwise PHP_BIN=$PHP_BIN bash remote-deploy.sh $HOME/remindwise/incoming/release.tar.gz
```

## 6. Point the domain at the app

DirectAdmin serves `~/domains/app.clinic.co.ke/public_html`. Replace that folder with a link to the
app's `public` folder (keep the old one as a backup):

```bash
cd ~/domains/app.clinic.co.ke && mv public_html public_html.old && ln -s ~/remindwise/current/public public_html
```

For a subdomain created under *Subdomain Management*, the folder is
`~/domains/clinic.co.ke/public_html/app` — link that path instead.
Every later deploy only switches `~/remindwise/current`, so the link keeps working.

## 7. Install and create the clinic

```bash
cd ~/remindwise/current && $PHP_BIN artisan remindwise:install
```

```bash
$PHP_BIN artisan remindwise:create-workspace "Eldoret Eye Centre" --type=eye_clinic --branch="Eldoret Town" --owner-name="Clinic Owner" --owner-email=owner@clinic.co.ke --owner-password='Choose-a-strong-one-2026'
```

## 8. Cron (one line)

*Advanced Features → Cron Jobs → Create Cron Job*: Minute `*`, Hour `*`, Day of Month `*`, Month `*`,
Day of Week `*`, Command (use your PHP path from step 3):

```
cd /home/USER/remindwise/current && /usr/local/php84/bin/php artisan schedule:run >> /dev/null 2>&1
```

It sends due messages, runs reminders and recurring schedules, marks no-shows and drains the queue.
After two minutes check:

```bash
cd ~/remindwise/current && $PHP_BIN artisan remindwise:doctor
```

## 9. Connect Onfon and review settings

Same as `docs/DEPLOY_CPANEL.md` §6–§8: sign in as the clinic owner → **SMS providers → Add provider**
(Onfon Media, Sender ID, ApiKey, ClientId, AccessKey) → **Test & balance** → **Send test SMS** → copy
the **Delivery report URL** into the Onfon portal. Then in **Settings → General** set the clinic's
**support phone** (used in messages like "call us on …").

## 10. Updating later

Build a new release (step 1), upload to `~/remindwise/incoming/`, run step 5 again. Roll back with:

```bash
REMINDWISE_ROOT=$HOME/remindwise PHP_BIN=$PHP_BIN bash ~/remindwise/current/deploy/cpanel/remote-deploy.sh --rollback
```

## Troubleshooting

| Symptom | Fix |
|---|---|
| 403 Forbidden on the site | The host disallows symlinks for the document root: ask support to set the domain's document root to `/home/USER/remindwise/current/public`, or to allow `SymLinksIfOwnerMatch`. |
| 500 error, blank page | `tail -50 ~/remindwise/shared/storage/logs/laravel.log`; run `$PHP_BIN artisan remindwise:doctor`. |
| "PHP version" / missing extension errors in SSH | You ran plain `php`; use `$PHP_BIN` (step 3). |
| SMS stay *Scheduled* | Cron not running or wrong PHP path in the cron command (step 8). |
| No SSH at all | Use the FTP + deploy-hook flow in `docs/RUNBOOK.md` ("FTP-only hosts"); the first install then needs a one-off cron job running `artisan remindwise:install --no-interaction --owner-name=… --owner-email=… --owner-password=…` (remove it after it ran), or the host's help. |
