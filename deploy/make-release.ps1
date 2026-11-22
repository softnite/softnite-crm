# Makes the upload file for the server:  deploy\softnite-crm-<date>.zip
# It has the code of the last commit + the built screens (public/build), in a folder "softnite-crm/".
# NOT inside (on purpose): .env, vendor, node_modules, storage data, databases, tests, internal notes.
#   powershell -ExecutionPolicy Bypass -File deploy\make-release.ps1

$ErrorActionPreference = 'Stop'
$laragon = if (Test-Path 'C:\laragon\bin') { 'C:\laragon' } else { 'D:\laragon' }
$env:Path = "$laragon\bin\php\php-8.3.36-Win32-vs16-x64;$laragon\bin\git\cmd;$laragon\bin\nodejs\node-v22;" + $env:Path
$root = Split-Path $PSScriptRoot -Parent
Set-Location $root

if (git status --porcelain) { throw 'Commit your changes first - the release is made from the last commit.' }

npm run build
if ($LASTEXITCODE -ne 0) { throw 'Building the screens failed.' }

$zip = Join-Path $root ("deploy\softnite-crm-{0}.zip" -f (Get-Date -Format 'yyyyMMdd-HHmm'))
git archive --format=zip --prefix=softnite-crm/ -o $zip HEAD
if ($LASTEXITCODE -ne 0) { throw 'git archive failed.' }

# The built screens are not in git: add them with "/" in the paths, so Linux unpacks them correctly.
Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem
$archive = [IO.Compression.ZipFile]::Open($zip, [IO.Compression.ZipArchiveMode]::Update)
try {
    $build = Join-Path $root 'public\build'
    Get-ChildItem $build -Recurse -File | ForEach-Object {
        $name = $_.FullName.Substring($build.Length + 1).Replace('\', '/')
        [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $_.FullName, "softnite-crm/public/build/$name") | Out-Null
    }
} finally {
    $archive.Dispose()
}
git rev-parse --short HEAD | Set-Content (Join-Path $PSScriptRoot '.last-pushed') -Encoding ascii
Write-Host "Ready: $zip  ($([math]::Round((Get-Item $zip).Length / 1MB, 1)) MB)"
