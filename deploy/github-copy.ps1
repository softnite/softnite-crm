# Sends every branch to the private online copy of the CRM's code on GitHub (softnite/softnite-crm).
# push-to-server.ps1 runs it first on every push (18 Dec 2026: the CRM's pushes did not, so GitHub was 3 commits
# behind); it can also be run on its own:
#
#   powershell -ExecutionPolicy Bypass -File "C:\erp\softnite-crm\deploy\github-copy.ps1"
#
# The same as the ERP's deploy\github-copy.ps1. It uses the repository's own deploy key (the "github-softnite-crm"
# entry in %USERPROFILE%\.ssh\config), so nothing is typed. Only commits go: work not committed yet stays on this PC.
# It never forces: if GitHub has something this PC does not, it stops and says so. Exit code 0 = up to date.

$ErrorActionPreference = 'Continue' # git writes its progress to stderr; that alone is not an error

foreach ($lg in 'C:\laragon', 'D:\laragon') {
    if (Test-Path "$lg\bin\git") { $env:Path = "$lg\bin\git\cmd;" + $env:Path; $laragonSsh = "$lg\bin\git\usr\bin\ssh.exe"; break }
}
Set-Location (Split-Path $PSScriptRoot -Parent)

if (-not (git config --get remote.origin.url)) {
    Write-Host '==> GitHub copy: not set up on this PC (no git remote "origin") - skipped.' -ForegroundColor Yellow
    exit 1
}
# Laragon's ssh: Windows' own ssh does not agree on a connection with GitHub on this laptop (8 Dec 2026).
if ($laragonSsh -and (Test-Path $laragonSsh)) {
    $env:GIT_SSH_COMMAND = ($laragonSsh -replace '\\', '/') + ' -o BatchMode=yes -o ConnectTimeout=20'
}

Write-Host '==> GitHub copy: sending every branch to the private repository...'
git push origin --all
if ($LASTEXITCODE -ne 0) {
    Write-Host '==> GitHub copy FAILED - read the message above. Nothing on GitHub was overwritten.' -ForegroundColor Yellow
    exit 1
}
Write-Host '==> GitHub copy is up to date.' -ForegroundColor Green
