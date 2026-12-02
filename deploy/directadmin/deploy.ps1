<#
.SYNOPSIS
  One-command deploy from a Windows PC to a DirectAdmin host - over FTP (no SSH needed) or SSH.

.DESCRIPTION
  Builds the app locally (composer --no-dev + vite), packs a release and ships it.

  transport "ftp" (hosts without SSH): files go up with curl.exe (built into Windows 10+); one
  DirectAdmin cron job (bin/cron.sh, every minute) checks the server, activates the release with
  deploy/cpanel/remote-deploy.sh, does the first install, and runs the app scheduler. This script
  waits for the result and shows the server log.

  transport "ssh": upload with scp and activate directly over ssh.

  Server layout: ~/remindwise/{releases,shared/.env,shared/storage,current,bin,incoming};
  the domain's public_html is a link to ~/remindwise/current/public (5 releases kept for rollback).

  Settings: deploy/directadmin/deploy.config.json (git-ignored; copy of deploy.config.example.json).
  Passwords are asked when needed and never stored in the repository.

.EXAMPLE
  .\deploy\directadmin\deploy.ps1 -Setup      # once: database, owner logins, cron line
  .\deploy\directadmin\deploy.ps1             # build + upload + activate (first deploy and every update)
  .\deploy\directadmin\deploy.ps1 -Check      # server permission / readiness checks
  .\deploy\directadmin\deploy.ps1 -Rollback   # back to the previous release
  .\deploy\directadmin\deploy.ps1 -Log        # show the server deploy log
  .\deploy\directadmin\deploy.ps1 -SkipBuild  # re-upload what is already built
#>
[CmdletBinding()]
param(
    [switch]$Setup,
    [switch]$Check,
    [switch]$Rollback,
    [switch]$Log,
    [switch]$Install,
    [switch]$SkipBuild,
    [switch]$SkipPull
)

$ErrorActionPreference = 'Stop'
$Project = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location $Project

function Step($text) { Write-Host "`n==> $text" -ForegroundColor Cyan }
function Run($exe, [string[]]$arguments) {
    & $exe @arguments
    if ($LASTEXITCODE -ne 0) { throw "$exe failed (exit $LASTEXITCODE)" }
}
function Plain([Security.SecureString]$s) {
    [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($s))
}
function Ask([string]$label, [string]$default = '') {
    $suffix = if ($default) { " [$default]" } else { '' }
    $v = Read-Host "$label$suffix"
    if (-not $v) { $v = $default }
    if (-not $v) { throw "$label is required" }
    $v
}
function AskSecret([string]$label) {
    $a = Plain (Read-Host "$label" -AsSecureString)
    if (-not $a) { throw "$label is required" }
    $b = Plain (Read-Host "$label (again)" -AsSecureString)
    if ($a -ne $b) { throw "${label}: the two entries differ" }
    $a
}
function AskLogin([string]$label) { # matches the default policy: security.password.* settings
    while ($true) {
        $p = AskSecret $label
        if ($p.Length -ge 10 -and $p -cmatch '[a-z]' -and $p -cmatch '[A-Z]' -and $p -match '[0-9]') { return $p }
        Write-Host '  Too weak: use at least 10 characters with an upper-case letter, a lower-case letter and a number.' -ForegroundColor Yellow
    }
}
function B64([string]$s) { [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($s)) }
function WriteLf([string]$path, [string[]]$lines) { [IO.File]::WriteAllText($path, (($lines -join "`n") + "`n")) }

# ---------- configuration ----------
$ConfigFile = Join-Path $PSScriptRoot 'deploy.config.json'
if (-not (Test-Path $ConfigFile)) {
    Copy-Item (Join-Path $PSScriptRoot 'deploy.config.example.json') $ConfigFile
    Write-Host "Created $ConfigFile - fill it in, then run this again." -ForegroundColor Yellow
    exit 1
}
$Cfg = Get-Content $ConfigFile -Raw | ConvertFrom-Json
$Transport = if ($Cfg.transport) { "$($Cfg.transport)".ToLower() } else { 'ssh' }
$required = @('host', 'user', 'remote_root', 'docroot', 'app_url') + $(if ($Transport -eq 'ssh') { @('port', 'php_bin') } else { @() })
foreach ($key in $required) {
    if (-not $Cfg.$key -or "$($Cfg.$key)" -like '*CHANGE*') { throw "Set '$key' in $ConfigFile" }
}
$Root = $Cfg.remote_root
$Php = if ($Cfg.php_bin) { $Cfg.php_bin } else { '' }

# ---------- transport: SSH ----------
$Target = "$($Cfg.user)@$($Cfg.host)"
$SshPort = if ($Cfg.port) { "$($Cfg.port)" } else { '22' }
$SshArgs = @('-p', $SshPort, '-o', 'ConnectTimeout=15')
$ScpArgs = @('-P', $SshPort, '-o', 'ConnectTimeout=15')
$NoSsh = "Cannot connect over SSH to $($Cfg.host) port $SshPort - set ""transport"": ""ftp"" in deploy.config.json if the host has no SSH."
function Remote([string]$command, [switch]$Tty) {
    $a = $SshArgs + $(if ($Tty) { @('-t') } else { @() }) + @($Target, $command)
    & ssh @a
    if ($LASTEXITCODE -eq 255) { throw $NoSsh }
    if ($LASTEXITCODE -ne 0) { throw "Remote command failed (exit $LASTEXITCODE)" }
}

# ---------- transport: FTP (curl.exe) ----------
$FtpHost = if ($Cfg.ftp_host) { $Cfg.ftp_host } else { $Cfg.host }
$FtpPort = if ($Cfg.ftp_port) { $Cfg.ftp_port } else { 21 }
$FtpUser = if ($Cfg.ftp_user) { $Cfg.ftp_user } else { $Cfg.user }
$FtpTls = switch ("$($Cfg.ftp_tls)".ToLower()) {
    'none' { @() }
    'insecure' { @('--ssl-reqd', '--insecure') }
    default { @('--ssl-reqd') }
}
$script:CurlConfig = $null
function FtpLogin {
    if ($script:CurlConfig) { return }
    $pw = $env:REMINDWISE_FTP_PASSWORD
    if (-not $pw -and $Cfg.ftp_password) { $pw = "$($Cfg.ftp_password)" }   # deploy.config.json is git-ignored and never packed
    if (-not $pw) { $pw = Plain (Read-Host "FTP password for $FtpUser on $FtpHost" -AsSecureString) }
    $escaped = ("${FtpUser}:$pw") -replace '\\', '\\' -replace '"', '\"'
    $script:CurlConfig = Join-Path $env:TEMP ('rw-curl-' + [guid]::NewGuid().ToString('N') + '.cfg')
    WriteLf $script:CurlConfig @("user = ""$escaped""")
}
function FtpUrl([string]$path) { "ftp://${FtpHost}:$FtpPort/$path" }
function FtpPut([string]$local, [string]$remote) {
    FtpLogin
    $a = @('-sS', '--fail', '--ftp-create-dirs', '-K', $script:CurlConfig) + $FtpTls + @('-T', $local, (FtpUrl $remote))
    & curl.exe @a
    if ($LASTEXITCODE -ne 0) {
        $hint = ''
        if ($LASTEXITCODE -in 35, 60, 64) { $hint = ' (TLS problem: set "ftp_tls": "insecure" in deploy.config.json if the certificate does not match the host)' }
        if ($LASTEXITCODE -eq 67) { $hint = ' (wrong FTP user or password)' }
        if ($LASTEXITCODE -in 7, 28) { $hint = ' (cannot reach the FTP server: check host and ftp_port)' }
        throw "FTP upload of $local failed (curl exit $LASTEXITCODE)$hint"
    }
}
function FtpGet([string]$remote) {
    FtpLogin
    $a = @('-s', '--fail', '-K', $script:CurlConfig) + $FtpTls + @((FtpUrl $remote))
    $ErrorActionPreference = 'Continue'   # a missing file is a normal answer here (Windows PowerShell turns curl's stderr into errors)
    $out = & curl.exe @a 2>$null
    if ($LASTEXITCODE -ne 0) { return $null }
    ($out -join "`n")
}
function FtpDelete([string]$remote) {
    FtpLogin
    $dir = ((Split-Path $remote -Parent) -replace '\\', '/')
    $name = Split-Path $remote -Leaf
    $url = (FtpUrl $dir) + '/'
    $a = @('-s', '-K', $script:CurlConfig) + $FtpTls + @('-Q', "DELE $name", $url)
    $ErrorActionPreference = 'Continue'   # deleting a file that does not exist yet is fine
    & curl.exe @a 2>$null | Out-Null
}
function FtpRequest([string]$name) {
    $tmp = Join-Path $env:TEMP $name
    WriteLf $tmp @((Get-Date).ToString('o'))
    FtpPut $tmp "$Root/incoming/$name"
    Remove-Item $tmp
}
function CronLine { "/bin/bash /home/$($Cfg.user)/$Root/bin/cron.sh >/dev/null 2>&1" }
function WaitFor([scriptblock]$done, [string]$what, [int]$minutes = 10) {
    $deadline = (Get-Date).AddMinutes($minutes)
    while ((Get-Date) -lt $deadline) {
        Start-Sleep -Seconds 10
        $r = & $done
        if ($r) { return $r }
        Write-Host '.' -NoNewline
    }
    Write-Host ''
    throw "No $what after $minutes minutes. Is the cron job set up in DirectAdmin > Cron Jobs (every minute)?`n  $(CronLine)"
}
function Preflight([string]$mode) {
    Step "Checking the server ($mode)"
    if ($Transport -eq 'ftp') {
        FtpDelete "$Root/incoming/check.log"
        FtpRequest 'check.request'
        Write-Host 'Waiting for the cron job to run the checks' -NoNewline
        $out = WaitFor { FtpGet "$Root/incoming/check.log" } 'check result' 3
        Write-Host "`n$out"
        if ($out -match '\[FAIL\]') { throw 'Server checks failed - fix the [FAIL] items above and run again.' }
        return
    }
    $sh = (Get-Content (Join-Path $PSScriptRoot 'preflight.sh') -Raw) -replace "`r`n", "`n"
    $b64 = B64 $sh
    $a = $SshArgs + @($Target, "echo $b64 | base64 -d | PHP_BIN='$Php' APP_ROOT=~/$Root DOCROOT='$($Cfg.docroot)' MODE=$mode bash")
    & ssh @a
    if ($LASTEXITCODE -eq 255) { throw $NoSsh }
    if ($LASTEXITCODE -ne 0) { throw 'Server checks failed - fix the [FAIL] items above and run again.' }
}
function StatusChanged([string]$before) {
    $s = FtpGet "$Root/incoming/STATUS"
    if ($s -and $s -ne $before -and $s -notmatch '^RUNNING') { return $s }
    return $null
}

try {
    # ---------- local tools ----------
    [string[]]$tools = if ($Transport -eq 'ftp') { @('curl.exe') } else { @('ssh', 'scp') }
    if (-not ($Setup -or $Check -or $Rollback -or $Log -or $Install)) {
        $tools += @('tar')
        if (-not $SkipBuild) { $tools += @('git', 'php', 'npm') }
    }
    foreach ($tool in $tools) {
        if (-not (Get-Command $tool -ErrorAction SilentlyContinue)) { throw "'$tool' is not installed or not on PATH on this PC" }
    }

    if ($Log) {
        if ($Transport -eq 'ftp') {
            $l = FtpGet "$Root/incoming/deploy.log"
            if ($l) { Write-Host (($l -split "`n" | Select-Object -Last 80) -join "`n") } else { Write-Host 'No deploy log yet.' }
        }
        else { Remote "tail -n 80 ~/$Root/incoming/deploy.log 2>/dev/null || echo 'No deploy log (ssh deploys print to the console).'" }
        exit 0
    }
    if ($Check) { Preflight 'check'; exit 0 }

    # ---------- -Setup ----------
    if ($Setup) {
        $bytes = New-Object byte[] 32
        $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
        $rng.GetBytes($bytes); $appKey = 'base64:' + [Convert]::ToBase64String($bytes)
        $rng.GetBytes($bytes); $hookToken = ([BitConverter]::ToString($bytes) -replace '-', '').ToLower()

        if ($Transport -eq 'ftp') {
            Step 'Database (DirectAdmin > MySQL Management)'
            $dbName = Ask 'Database name' "$($Cfg.user)_remindwise"
            $dbUser = Ask 'Database user' $dbName
            $dbPass = AskSecret 'Database password'

            Step 'Platform owner (you - manages the whole system)'
            $oName = Ask 'Name'
            $oEmail = Ask 'Email'
            $oPass = AskLogin 'Password (10+ characters, upper and lower case, a number)'

            Step 'Clinic workspace'
            $wName = Ask 'Clinic name'
            $wBranch = Ask 'Main branch name' 'Main Branch'
            $wType = Ask 'Business type' 'eye_clinic'
            $wOwner = Ask 'Clinic owner name'
            $wEmail = Ask 'Clinic owner email (login)'
            $wPass = AskLogin 'Clinic owner password (10+ characters, upper and lower case, a number)'

            $quotedDbPass = '"' + ($dbPass -replace '\\', '\\' -replace '"', '\"') + '"'
            $envLines = (Get-Content 'deploy\cpanel\.env.example') | ForEach-Object {
                if ($_ -match '^APP_KEY=') { "APP_KEY=$appKey" }
                elseif ($_ -match '^APP_URL=') { "APP_URL=$($Cfg.app_url)" }
                elseif ($_ -match '^DB_DATABASE=') { "DB_DATABASE=$dbName" }
                elseif ($_ -match '^DB_USERNAME=') { "DB_USERNAME=$dbUser" }
                elseif ($_ -match '^DB_PASSWORD=') { "DB_PASSWORD=$quotedDbPass" }
                elseif ($_ -match '^DEPLOY_HOOK_TOKEN=') { "DEPLOY_HOOK_TOKEN=$hookToken" }
                else { $_ }
            }
            $tmpEnv = Join-Path $env:TEMP 'rw-env.new'
            WriteLf $tmpEnv $envLines
            $tmpInstall = Join-Path $env:TEMP 'rw-install.env'
            WriteLf $tmpInstall @(
                "OWNER_NAME='$(B64 $oName)'", "OWNER_EMAIL='$(B64 $oEmail)'", "OWNER_PASSWORD='$(B64 $oPass)'",
                "WS_NAME='$(B64 $wName)'", "WS_TYPE='$(B64 $wType)'", "WS_BRANCH='$(B64 $wBranch)'",
                "WS_OWNER_NAME='$(B64 $wOwner)'", "WS_OWNER_EMAIL='$(B64 $wEmail)'", "WS_OWNER_PASSWORD='$(B64 $wPass)'")
            $tmpConf = Join-Path $env:TEMP 'rw-deploy.conf'
            WriteLf $tmpConf @("DOCROOT='$($Cfg.docroot)'", "PHP_BIN='$Php'")

            Step 'Uploading setup files'
            try {
                FtpPut (Join-Path $PSScriptRoot 'cron.sh') "$Root/bin/cron.sh"
                FtpPut (Join-Path $PSScriptRoot 'preflight.sh') "$Root/bin/preflight.sh"
                FtpPut $tmpConf "$Root/bin/deploy.conf"
                FtpPut $tmpEnv "$Root/incoming/env.new"
                FtpPut $tmpInstall "$Root/incoming/install.env"
            }
            finally { Remove-Item $tmpEnv, $tmpInstall, $tmpConf -ErrorAction SilentlyContinue }

            Write-Host @"

Setup files uploaded. Now, once, in DirectAdmin:
  1. Cron Jobs > Create: Minute *  Hour *  Day of Month *  Month *  Day of Week *  Command:
       $(CronLine)
  2. SSL Certificates: free Let's Encrypt certificate for the domain.
Then, after a minute:
  powershell -ExecutionPolicy Bypass -File deploy\directadmin\deploy.ps1 -Check
  powershell -ExecutionPolicy Bypass -File deploy\directadmin\deploy.ps1
(the first deploy creates the database tables, the logins and the clinic).
"@ -ForegroundColor Green
            exit 0
        }

        # SSH setup
        Preflight 'setup'
        Step 'Creating folders on the server'
        Remote "mkdir -p ~/$Root/releases ~/$Root/shared/storage ~/$Root/incoming ~/$Root/bin && chmod 755 ~/$Root && chmod -R u+rwX ~/$Root/shared/storage"
        Step 'Preparing shared/.env (only if it does not exist yet)'
        $envLines = (Get-Content 'deploy\cpanel\.env.example') `
            -replace '^APP_KEY=.*', "APP_KEY=$appKey" `
            -replace '^APP_URL=.*', "APP_URL=$($Cfg.app_url)" `
            -replace '^DEPLOY_HOOK_TOKEN=.*', "DEPLOY_HOOK_TOKEN=$hookToken"
        $tmp = Join-Path $env:TEMP 'remindwise.env'
        WriteLf $tmp $envLines
        Run 'scp' ($ScpArgs + @($tmp, "${Target}:$Root/incoming/env.new"))
        Remove-Item $tmp
        Remote "cd ~/$Root && if [ -f shared/.env ]; then echo 'shared/.env exists - kept'; rm -f incoming/env.new; else mv incoming/env.new shared/.env && chmod 600 shared/.env; fi"
        Run 'scp' ($ScpArgs + @((Join-Path $PSScriptRoot 'cron.sh'), "${Target}:$Root/bin/cron.sh"))
        Step 'Linking the domain to the app'
        $doc = $Cfg.docroot
        Remote "cd ~ && if [ -e '$doc' ] && [ ! -L '$doc' ]; then mv '$doc' '$doc.old-'`$(date +%s); fi && ln -sfn ~/$Root/current/public '$doc' && ls -l '$doc'"
        Step 'Opening shared/.env - set DB_DATABASE, DB_USERNAME, DB_PASSWORD, then Ctrl+O, Enter, Ctrl+X'
        Remote "nano ~/$Root/shared/.env" -Tty
        Write-Host "`nSetup done. Next: deploy.ps1, then deploy.ps1 -Install. Cron (every minute): $(CronLine)" -ForegroundColor Green
        exit 0
    }

    # ---------- -Rollback ----------
    if ($Rollback) {
        Step 'Rolling back to the previous release'
        if ($Transport -eq 'ftp') {
            $before = FtpGet "$Root/incoming/STATUS"
            FtpRequest 'rollback.request'
            Write-Host 'Waiting for the cron job' -NoNewline
            $st = WaitFor { StatusChanged $before } 'rollback result' 5
            Write-Host "`n$st"
        }
        else { Remote "REMINDWISE_ROOT=~/$Root PHP_BIN=$Php bash ~/$Root/current/deploy/cpanel/remote-deploy.sh --rollback" }
        exit 0
    }

    # ---------- -Install (SSH only; FTP installs during the first deploy) ----------
    if ($Install) {
        if ($Transport -eq 'ftp') { Write-Host 'With FTP the install runs automatically on the first deploy (answers given in -Setup).'; exit 0 }
        Step 'Running the installer (asks for the platform owner)'
        Remote "cd ~/$Root/current && $Php artisan remindwise:install" -Tty
        Write-Host @"

Next (once):
  1. Create the clinic:
     ssh -p $SshPort $Target "cd ~/$Root/current && $Php artisan remindwise:create-workspace 'Clinic Name' --type=eye_clinic --branch='Main Branch' --owner-name='Clinic Owner' --owner-email=owner@example.com --owner-password='Strong-Pass-2026'"
  2. DirectAdmin > Cron Jobs, every minute:  $(CronLine)
  3. DirectAdmin > SSL Certificates: Let's Encrypt for the domain.
"@ -ForegroundColor Green
        exit 0
    }

    # ---------- deploy: build, pack, upload, activate ----------
    if ($Transport -eq 'ssh') { Preflight 'deploy' }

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
    WriteLf "$Project\dist\release.tar.gz.sha256" @("$hash  release.tar.gz")
    Write-Host ('{0:N1} MB' -f ((Get-Item $archive).Length / 1MB))

    if ($Transport -eq 'ftp') {
        $before = FtpGet "$Root/incoming/STATUS"
        Step 'Uploading over FTP'
        FtpPut $archive "$Root/incoming/release.tar.gz"
        FtpPut 'dist\release.tar.gz.sha256' "$Root/incoming/release.tar.gz.sha256"   # last: marks the upload complete
        Step 'Waiting for the server (the cron job runs every minute)'
        $st = WaitFor { StatusChanged $before } 'deploy result' 15
        Write-Host ''
        $l = FtpGet "$Root/incoming/deploy.log"
        if ($l) { Write-Host (($l -split "`n" | Select-Object -Last 40) -join "`n") }
        if ($st -match '^OK') { Write-Host "`nDeployed: $($Cfg.app_url)  ($st)" -ForegroundColor Green }
        else { throw "Deploy failed ($st) - the log above says why; the previous version is still live." }
        exit 0
    }

    Step 'Uploading'
    Run 'scp' ($ScpArgs + @($archive, 'dist\release.tar.gz.sha256', "${Target}:$Root/incoming/"))
    Step 'Activating on the server (migrations, settings, caches, switch)'
    Remote ("set -e; cd ~/$Root/incoming && tar -xzf release.tar.gz -O ./deploy/cpanel/remote-deploy.sh > remote-deploy.sh && " +
            "REMINDWISE_ROOT=~/$Root PHP_BIN=$Php bash remote-deploy.sh ~/$Root/incoming/release.tar.gz && " +
            "rm -f release.tar.gz release.tar.gz.sha256 remote-deploy.sh")
    Write-Host "`nDeployed: $($Cfg.app_url)" -ForegroundColor Green
}
finally {
    if ($script:CurlConfig -and (Test-Path $script:CurlConfig)) { Remove-Item $script:CurlConfig }
}
