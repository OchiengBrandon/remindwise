<#
.SYNOPSIS
  One-command deploy from a Windows PC to a DirectAdmin (or any SSH) host.

.DESCRIPTION
  Builds the app locally (composer --no-dev + vite), packs a release, uploads it over SSH and
  activates it with deploy/cpanel/remote-deploy.sh (zero-downtime releases, keeps 5 for rollback).
  Server layout: ~/remindwise/{releases,shared/.env,shared/storage,current}; the domain's
  public_html is a link to ~/remindwise/current/public.

  Settings come from deploy/directadmin/deploy.config.json (copy deploy.config.example.json; the
  file is git-ignored). Credentials never leave this PC: ssh asks for the password, or uses your key.

.EXAMPLE
  .\deploy\directadmin\deploy.ps1 -Setup      # once: folders, .env, domain link
  .\deploy\directadmin\deploy.ps1             # build + upload + activate (first deploy and every update)
  .\deploy\directadmin\deploy.ps1 -Install    # once, after the first deploy: platform owner + cron line
  .\deploy\directadmin\deploy.ps1 -Rollback   # back to the previous release
  .\deploy\directadmin\deploy.ps1 -SkipBuild  # re-upload what is already built
  .\deploy\directadmin\deploy.ps1 -Check      # only run the server permission/readiness checks
#>
[CmdletBinding()]
param(
    [switch]$Setup,
    [switch]$Install,
    [switch]$Rollback,
    [switch]$SkipBuild,
    [switch]$SkipPull,
    [switch]$Check
)

$ErrorActionPreference = 'Stop'
$Project = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location $Project

function Step($text) { Write-Host "`n==> $text" -ForegroundColor Cyan }
function Run($exe, [string[]]$arguments) {
    & $exe @arguments
    if ($LASTEXITCODE -ne 0) { throw "$exe $($arguments -join ' ') failed (exit $LASTEXITCODE)" }
}

# ---------- configuration ----------
$ConfigFile = Join-Path $PSScriptRoot 'deploy.config.json'
if (-not (Test-Path $ConfigFile)) {
    Copy-Item (Join-Path $PSScriptRoot 'deploy.config.example.json') $ConfigFile
    Write-Host "Created $ConfigFile - fill in host, user, php_bin and domain, then run this again." -ForegroundColor Yellow
    exit 1
}
$Cfg = Get-Content $ConfigFile -Raw | ConvertFrom-Json
foreach ($key in 'host', 'user', 'port', 'php_bin', 'remote_root', 'docroot', 'app_url') {
    if (-not $Cfg.$key -or "$($Cfg.$key)" -like '*CHANGE*') { throw "Set '$key' in $ConfigFile" }
}
$Target = "$($Cfg.user)@$($Cfg.host)"
$SshArgs = @('-p', "$($Cfg.port)", '-o', 'ConnectTimeout=15')
$ScpArgs = @('-P', "$($Cfg.port)", '-o', 'ConnectTimeout=15')
$Root = $Cfg.remote_root          # e.g. remindwise (relative to the home folder)
$Php = $Cfg.php_bin

function Remote([string]$command, [switch]$Tty) {
    $a = $SshArgs + $(if ($Tty) { @('-t') } else { @() }) + @($Target, $command)
    Run 'ssh' $a
}

# ---------- local tools ----------
$tools = @('ssh', 'scp')
if (-not $Setup -and -not $Install -and -not $Rollback -and -not $Check) {
    $tools += @('tar')
    if (-not $SkipBuild) { $tools += @('git', 'php', 'npm') }
}
foreach ($tool in $tools) {
    if (-not (Get-Command $tool -ErrorAction SilentlyContinue)) { throw "'$tool' is not installed or not on PATH on this PC" }
}

# ---------- server permission / readiness checks (deploy/directadmin/preflight.sh) ----------
function Preflight([string]$mode) {
    Step "Checking the server ($mode)"
    $script = (Get-Content (Join-Path $PSScriptRoot 'preflight.sh') -Raw) -replace "`r`n", "`n"
    $b64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($script))
    $a = $SshArgs + @($Target, "echo $b64 | base64 -d | PHP_BIN='$Php' APP_ROOT=~/$Root DOCROOT='$($Cfg.docroot)' MODE=$mode bash")
    & ssh @a
    if ($LASTEXITCODE -eq 255) {
        throw ("Cannot connect over SSH to $($Cfg.host) port $($Cfg.port). Check the port in deploy.config.json " +
               "(test: Test-NetConnection $($Cfg.host) -Port $($Cfg.port)), that SSH is enabled for your DirectAdmin user, " +
               "and that the host's firewall allows your IP.")
    }
    if ($LASTEXITCODE -ne 0) { throw 'Server checks failed - fix the [FAIL] items above and run again.' }
}

if ($Check) { Preflight 'check'; exit 0 }

# ---------- -Setup: folders, .env, domain link ----------
if ($Setup) {
    Preflight 'setup'
    Step 'Creating folders on the server'
    Remote "mkdir -p ~/$Root/releases ~/$Root/shared/storage ~/$Root/incoming && chmod 755 ~/$Root && chmod -R u+rwX ~/$Root/shared/storage"

    Step 'Preparing shared/.env (only if it does not exist yet)'
    $bytes = New-Object byte[] 32
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    $appKey = 'base64:' + [Convert]::ToBase64String($bytes)
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    $hookToken = ([BitConverter]::ToString($bytes) -replace '-', '').ToLower()
    $envLines = (Get-Content 'deploy\cpanel\.env.example') `
        -replace '^APP_KEY=.*', "APP_KEY=$appKey" `
        -replace '^APP_URL=.*', "APP_URL=$($Cfg.app_url)" `
        -replace '^DEPLOY_HOOK_TOKEN=.*', "DEPLOY_HOOK_TOKEN=$hookToken"
    $tmp = Join-Path $env:TEMP 'remindwise.env'
    [IO.File]::WriteAllText($tmp, (($envLines -join "`n") + "`n"))
    Run 'scp' ($ScpArgs + @($tmp, "${Target}:$Root/incoming/env.new"))
    Remove-Item $tmp
    Remote "cd ~/$Root && if [ -f shared/.env ]; then echo 'shared/.env exists - kept'; rm -f incoming/env.new; else mv incoming/env.new shared/.env && chmod 600 shared/.env; fi"

    Step 'Linking the domain to the app'
    $doc = $Cfg.docroot
    Remote "cd ~ && if [ -e '$doc' ] && [ ! -L '$doc' ]; then mv '$doc' '$doc.old-'`$(date +%s); fi && ln -sfn ~/$Root/current/public '$doc' && ls -l '$doc'"

    Step 'Opening shared/.env - set DB_DATABASE, DB_USERNAME, DB_PASSWORD, then Ctrl+O, Enter, Ctrl+X'
    Remote "nano ~/$Root/shared/.env" -Tty

    Write-Host "`nSetup done. Next: .\deploy\directadmin\deploy.ps1   then   .\deploy\directadmin\deploy.ps1 -Install" -ForegroundColor Green
    exit 0
}

# ---------- -Rollback ----------
if ($Rollback) {
    Step 'Rolling back to the previous release'
    Remote "REMINDWISE_ROOT=~/$Root PHP_BIN=$Php bash ~/$Root/current/deploy/cpanel/remote-deploy.sh --rollback"
    exit 0
}

# ---------- -Install: platform owner, clinic, cron line ----------
if ($Install) {
    Step 'Running the installer (asks for the platform owner)'
    Remote "cd ~/$Root/current && $Php artisan remindwise:install" -Tty
    Write-Host @"

Next (once):
  1. Create the clinic:
     ssh $($SshArgs -join ' ') $Target "cd ~/$Root/current && $Php artisan remindwise:create-workspace 'Clinic Name' --type=eye_clinic --branch='Main Branch' --owner-name='Clinic Owner' --owner-email=owner@example.com --owner-password='Strong-Pass-2026'"
  2. DirectAdmin > Cron Jobs, every minute (all fields *):
     cd /home/$($Cfg.user)/$Root/current && $Php artisan schedule:run >> /dev/null 2>&1
  3. DirectAdmin > SSL Certificates: Let's Encrypt for the domain.
"@ -ForegroundColor Green
    exit 0
}

# ---------- deploy: build, pack, upload, activate ----------
Preflight 'deploy'
if (-not $SkipBuild) {
    if (-not $SkipPull) { Step 'git pull'; Run 'git' @('pull', '--ff-only') }

    Step 'Composer (production packages)'
    $composerArgs = @('install', '--no-dev', '--optimize-autoloader', '--ignore-platform-reqs', '--no-interaction')
    if (Test-Path 'composer.phar') { Run 'php' (@('composer.phar') + $composerArgs) }
    elseif (Get-Command composer -ErrorAction SilentlyContinue) { Run 'composer' $composerArgs }
    else { throw 'Composer not found: run  php -r "copy(''https://getcomposer.org/installer'',''composer-setup.php'');"  then  php composer-setup.php' }

    Step 'Frontend build'
    Run 'npm' @('ci', '--no-audit', '--no-fund')
    Run 'npm' @('run', 'build')
}
if (-not (Test-Path 'public\build\manifest.json')) { throw 'public\build is missing: run without -SkipBuild' }
if (-not (Test-Path 'vendor\autoload.php')) { throw 'vendor is missing: run without -SkipBuild' }

Step 'Packing the release'
New-Item -ItemType Directory -Force dist | Out-Null
Remove-Item bootstrap\cache\*.php, public\hot -ErrorAction SilentlyContinue
(git rev-parse --short HEAD) | Set-Content -NoNewline REVISION
$archive = 'dist\release.tar.gz'
Remove-Item $archive -ErrorAction SilentlyContinue
# Windows 10+ ships bsdtar as tar.exe
Run 'tar' @('-czf', $archive,
    '--exclude=./node_modules', '--exclude=./.git', '--exclude=./.github', '--exclude=./tests',
    '--exclude=./docs', '--exclude=./resources/js', '--exclude=./dist', '--exclude=./storage',
    '--exclude=./.env', '--exclude=./public/storage', '--exclude=./public/hot', '--exclude=./patches',
    '--exclude=./.claude', '--exclude=./composer.phar', '--exclude=./deploy/directadmin/deploy.config.json',
    '.')
Remove-Item REVISION
$hash = (Get-FileHash $archive -Algorithm SHA256).Hash.ToLower()
[IO.File]::WriteAllText("$Project\dist\release.tar.gz.sha256", "$hash  release.tar.gz`n")
Write-Host ("{0:N1} MB" -f ((Get-Item $archive).Length / 1MB))

Step 'Uploading'
Run 'scp' ($ScpArgs + @($archive, 'dist\release.tar.gz.sha256', "${Target}:$Root/incoming/"))

Step 'Activating on the server (migrations, settings, caches, switch)'
$remote = "set -e; cd ~/$Root/incoming && tar -xzf release.tar.gz -O ./deploy/cpanel/remote-deploy.sh > remote-deploy.sh && " +
          "REMINDWISE_ROOT=~/$Root PHP_BIN=$Php bash remote-deploy.sh ~/$Root/incoming/release.tar.gz && " +
          "rm -f release.tar.gz release.tar.gz.sha256 remote-deploy.sh"
Remote $remote

Write-Host "`nDeployed: $($Cfg.app_url)" -ForegroundColor Green
