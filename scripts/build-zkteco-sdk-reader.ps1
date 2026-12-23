param([string]$SdkRoot)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
if (-not $SdkRoot) { $SdkRoot = Join-Path $projectRoot 'tmp/zkteco-standalone-sdk' }
$native = Join-Path $SdkRoot 'SDK-Ver6.3.1.37/32bit'
$interop = Join-Path $SdkRoot 'Demo-Ver1.1.15/new/bin/x86/Release/Interop.zkemkeeper.dll'
if (-not (Test-Path -LiteralPath (Join-Path $native 'zkemkeeper.dll'))) { throw 'Extract the manufacturer standalone SDK first.' }
$runtime = Join-Path $projectRoot 'storage/app/private/zkteco-sdk-reader'
$nativeTarget = Join-Path $runtime 'sdk32'
New-Item -ItemType Directory -Path $nativeTarget -Force | Out-Null
Get-ChildItem -LiteralPath $native -Filter '*.dll' -File | Copy-Item -Destination $nativeTarget
Copy-Item -LiteralPath $interop -Destination (Join-Path $runtime 'Interop.zkemkeeper.dll')
$compiler = Join-Path $env:SystemRoot 'Microsoft.NET/Framework/v4.0.30319/csc.exe'
& $compiler /nologo /platform:x86 "/r:$(Join-Path $runtime 'Interop.zkemkeeper.dll')" /r:System.Web.Extensions.dll "/out:$(Join-Path $runtime 'monthly-reader.exe')" (Join-Path $PSScriptRoot 'ZktecoMonthlySdkReader.cs')
if ($LASTEXITCODE -ne 0) { throw 'SDK reader compilation failed.' }
Write-Output 'Built private SDK reader without COM registration or copying DLLs to Windows directories.'
