# Starts copy-crm-ntt-to-aws.sh in Laragon's bash, so dost needs one PowerShell line:
#   powershell -ExecutionPolicy Bypass -File "C:\erp\softnite-crm\deploy\server\copy-crm-ntt-to-aws.ps1" final
param([Parameter(Mandatory)][ValidateSet('probe', 'final', 'counts')][string]$Step)

$bash = @('C:\laragon\bin\git\usr\bin\bash.exe', 'D:\laragon\bin\git\usr\bin\bash.exe') | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $bash) { throw "Laragon's bash.exe was not found." }

$full = Join-Path $PSScriptRoot 'copy-crm-ntt-to-aws.sh'
$script = '/' + $full.Substring(0, 1).ToLower() + ($full.Substring(2) -replace '\\', '/')
& $bash -lc "bash '$script' $Step"
exit $LASTEXITCODE
