# Sends ONLY the code that changed since the last push to the live server and applies it.
# You type the SSH key's passphrase twice (upload + apply). Nothing else is needed - no zip, no server team.
# Login is with the key %USERPROFILE%\.ssh\softnite_key (since 23 Nov 2026); without that file, the password as before.
#
#   powershell -ExecutionPolicy Bypass -File "C:\erp\softnite-crm\deploy\push-to-server.ps1"
#
# First time (or to choose the starting point):  ... push-to-server.ps1 -Since <commit>
# It never sends .env, storage, logs, tests, notes or the deploy folder.
#
# Sends exactly the last COMMIT (HEAD): files are taken from a clean temporary copy of that commit (git worktree),
# and screens are built there too - so work in progress in this folder (not committed yet) never reaches the server
# and never blocks a push.

param([string]$Since = '')

$ErrorActionPreference = 'Stop'
# Where the CRM lives: deploy\server.json (not in git), e.g.
#   { "host": "1.2.3.4", "port": "22", "user": "crm", "folder": "/var/www/softnite-crm", "key": "softnite_aws" }
$settings = Join-Path $PSScriptRoot 'server.json'
if (-not (Test-Path $settings)) { throw 'Make deploy\server.json first (host, port, user, folder of the live server).' }
$server = Get-Content $settings -Raw | ConvertFrom-Json
$HostIp = $server.host
$Port = $server.port
$User = $server.user
$RemoteApp = $server.folder
# The key: server.json "key" (AWS since 13 Dec 2026: softnite_aws), else softnite_key (the old NTT server)
$Key = Join-Path $env:USERPROFILE ('.ssh\' + $(if ($server.key) { $server.key } else { 'softnite_key' }))
$KeyArgs = @(if (Test-Path $Key) { '-i', $Key })
# Through the WireGuard VPN (13 Dec 2026): "host" is the server's VPN address (10.77.0.1) and "alias" its public IP,
# whose host key known_hosts already has. The tunnel "softnite-aws" must be on in the WireGuard app.
$HostOpts = @(if ($server.alias) { '-o', "HostKeyAlias=$($server.alias)" })

# Laragon is at D:\laragon on the old PC and C:\laragon on the new one - whichever exists is used.
foreach ($lg in 'C:\laragon', 'D:\laragon') {
    if (Test-Path "$lg\bin") { $env:Path = "$lg\bin\php\php-8.3.36-Win32-vs16-x64;$lg\bin\composer;$lg\bin\git\cmd;$lg\bin\nodejs\node-v22;" + $env:Path; break }
}
$root = Split-Path $PSScriptRoot -Parent
Set-Location $root
$marker = Join-Path $PSScriptRoot '.last-pushed'

if (git status --porcelain) { Write-Host '==> Note: this folder has changes that are not committed yet - they are NOT sent (only the last commit is).' -ForegroundColor Yellow }
# The private GitHub copy first, every time (also when the server already has the latest code). A failure there is
# only shown: the server push goes on.
& (Join-Path $PSScriptRoot 'github-copy.ps1')
Set-Location $root
if (-not $Since) {
    if (-not (Test-Path $marker)) { throw 'First push: run again with -Since <commit> (the commit that is already on the server).' }
    $Since = (Get-Content $marker -Raw).Trim()
}
$head = (git rev-parse --short HEAD).Trim()
if ($Since -eq $head) { Write-Host 'Nothing new to send - the server already has the latest code.'; exit 0 }

# Files deleted since the last push: removed on the server too (an old file there can win over the new code, e.g.
# public/favicon.ico). Only plain project paths - never storage, .env or anything outside the app folder.
$gone = @(git diff --no-renames --name-only --diff-filter=D "$Since" HEAD | Where-Object {
    $_ -match '^(app|bootstrap|config|database|lang|public|resources/views|routes)/[A-Za-z0-9_./-]+$' -and $_ -notmatch '\.\.' -and $_ -notmatch '^public/(build|storage)/'
})

# Changed / added files since the last push.
$files = git diff --name-only --diff-filter=ACMR "$Since" HEAD | Where-Object {
    $_ -and $_ -notmatch '^(deploy/|tests/|docs/|scripts/|storage/|\.github/)' -and $_ -notmatch '(^|/)\.env' -and $_ -notmatch '\.md$' -and $_ -notmatch '^(\.gitignore|\.gitattributes|phpunit\.xml)$'
}
$needsBuild = [bool]($files | Where-Object { $_ -match '^(resources/(js|css)/|vite\.config|package(-lock)?\.json)' })
$needsComposer = [bool]($files | Where-Object { $_ -match '^composer\.(json|lock)$' })
$send = @($files | Where-Object { $_ -notmatch '^resources/(js|css)/' -and $_ -notmatch '^(package(-lock)?\.json|vite\.config\..*|tsconfig\.json|eslint\.config\..*)$' })
if (-not $send -and -not $needsBuild) { Write-Host 'Only notes/tests changed - nothing to send.'; Set-Content $marker $head; exit 0 }

# Clean copy of the last commit, next to the project (C:\erp\_softnite-crm-push-<commit>). Not in %TEMP%: the user
# folder is "MY PC", so %TEMP% is the short name C:\Users\MYPC~1\... and Windows PowerShell 5.1's Push-Location
# refuses such a path ("An object at the specified path C:\Users\MYPC~1 does not exist", 11 Dec 2026; the ERP's push
# script had the same fix on 4 Dec).
$work = Join-Path (Split-Path $root -Parent) "_softnite-crm-push-$head"
# A copy left by a stopped push still has links to the real node_modules / vendor: unlink them FIRST (rmdir removes
# only the link), otherwise deleting the copy would empty the real folders (happened 12 Nov).
function Remove-PushLinks([string]$dir) {
    foreach ($j in "$dir\node_modules", "$dir\vendor") {
        if (Test-Path $j) { cmd /c rmdir "$j" | Out-Null }
        if (Test-Path $j) { throw "Could not unlink $j - stop here so the real folder is not touched." }
    }
}
if (Test-Path $work) {
    Remove-PushLinks $work
    git worktree remove --force $work 2>$null
    if (Test-Path $work) { Remove-Item -Recurse -Force $work -ErrorAction SilentlyContinue }
}
git worktree prune
git worktree add --detach $work HEAD | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Could not make a clean copy of the last commit.' }

try {
    if ($needsBuild) {
        Write-Host '==> Screens changed - building them from the last commit...'
        # The build needs node_modules + vendor (wayfinder runs php artisan) and .env - linked / copied locally only.
        cmd /c mklink /J "$work\node_modules" "$root\node_modules" | Out-Null
        cmd /c mklink /J "$work\vendor" "$root\vendor" | Out-Null
        Copy-Item "$root\.env" "$work\.env"
        Push-Location $work
        try { npm run build; $ok = $LASTEXITCODE -eq 0 } finally { Pop-Location }
        if (-not $ok) { throw 'Front-end build failed.' }
        $send += 'public/build'
    }

    Write-Host "==> Sending $($send.Count) item(s) of commit $head changed since $Since :"
    $send | ForEach-Object { Write-Host "    $_" }

    $tmp = Join-Path $PSScriptRoot "_push-$head.tgz"
    $list = Join-Path $PSScriptRoot "_push-$head.txt"
    [IO.File]::WriteAllLines($list, [string[]]$send)
    tar -czf $tmp -C $work -T $list
    Remove-Item $list
    if ($LASTEXITCODE -ne 0) { throw 'Packing the files failed.' }

    Write-Host '==> Upload (type the SSH password):'
    scp @HostOpts @KeyArgs -P $Port $tmp "${User}@${HostIp}:~/softnite-crm-push.tgz"
    if ($LASTEXITCODE -ne 0) { Remove-Item $tmp; throw 'Upload failed.' }
    Remove-Item $tmp

    $composer = if ($needsComposer) { ' && composer install --no-dev --optimize-autoloader --no-interaction' } else { '' }
    $remove = if ($gone) { ' && rm -f -- ' + ($gone -join ' ') } else { '' }
    if ($gone) { Write-Host "==> Removing $($gone.Count) deleted file(s) on the server."; $gone | ForEach-Object { Write-Host "    $_" } }
    $apply = "cd $RemoteApp && tar -xzf ~/softnite-crm-push.tgz && rm ~/softnite-crm-push.tgz$remove$composer && php artisan migrate --force && php artisan tenants:migrate --force && php artisan optimize && echo PUSH-OK"
    Write-Host '==> Apply on the server (type the SSH password again):'
    ssh @HostOpts @KeyArgs -p $Port "${User}@${HostIp}" $apply
    if ($LASTEXITCODE -ne 0) { throw 'Applying on the server failed - read the message above.' }

    Set-Content $marker $head
    Write-Host "==> Done. Server now has commit $head." -ForegroundColor Green
}
finally {
    Set-Location $root
    # Remove the links first so removing the copy never touches the real node_modules / vendor.
    foreach ($j in "$work\node_modules", "$work\vendor") { if (Test-Path $j) { cmd /c rmdir "$j" | Out-Null } }
    if ((Test-Path "$work\node_modules") -or (Test-Path "$work\vendor")) {
        Write-Host "==> Left the temporary copy at $work (a link could not be removed) - delete it by hand later." -ForegroundColor Yellow
    } else {
        git worktree remove --force $work 2>$null
        if (Test-Path $work) { Remove-Item -Recurse -Force $work -ErrorAction SilentlyContinue }
        git worktree prune
    }
}
