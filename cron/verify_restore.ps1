<#
.SYNOPSIS
    Verify a backup archive's SHA-256 checksum and test-restore it into an isolated temporary database.
#>
param(
    [string]$ZipPath = '',
    [string]$TargetTestDb = 'invento_db_restore_test'
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$envPath = Join-Path $projectRoot '.env'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'

if ([string]::IsNullOrWhiteSpace($ZipPath)) {
    $latest = Get-ChildItem 'D:\Backups\invento_db' -Filter '*.sql.zip' -File | Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if (-not $latest) { throw "No .sql.zip archive found in D:\Backups\invento_db" }
    $ZipPath = $latest.FullName
}
if (-not (Test-Path $ZipPath)) { throw "Backup file not found: $ZipPath" }

$shaFile = "${ZipPath}.sha256"
if (Test-Path $shaFile) {
    $expected = ((Get-Content $shaFile -TotalCount 1) -split '\s+')[0].Trim().ToUpper()
    $actual = (Get-FileHash -Path $ZipPath -Algorithm SHA256).Hash.ToUpper()
    if ($expected -ne $actual) {
        throw "SHA-256 mismatch! Expected=$expected Actual=$actual"
    }
    Write-Host "SHA-256 OK: $actual"
}

$envVars = @{}
if (Test-Path $envPath) {
    Get-Content $envPath | ForEach-Object {
        $trim = $_.Trim()
        if ($trim -eq '' -or $trim.StartsWith('#')) { return }
        $idx = $trim.IndexOf('=')
        if ($idx -gt 0) {
            $envVars[$trim.Substring(0, $idx).Trim()] = $trim.Substring($idx + 1).Trim().Trim('"').Trim("'")
        }
    }
}
$dbHost = if ($envVars['DB_HOST']) { $envVars['DB_HOST'] } else { '127.0.0.1' }
$dbPort = if ($envVars['DB_PORT']) { $envVars['DB_PORT'] } else { '3306' }
$dbName = if ($envVars['DB_DATABASE']) { $envVars['DB_DATABASE'] } else { 'invento_db' }
$dbUser = if ($envVars['DB_USERNAME']) { $envVars['DB_USERNAME'] } else { 'root' }
$dbPass = if ($envVars['DB_PASSWORD']) { $envVars['DB_PASSWORD'] } else { '' }

$defaultsFile = Join-Path $env:TEMP ("my_restore_" + [guid]::NewGuid().ToString('N') + ".cnf")
$tmpDir = Join-Path $env:TEMP ("invento_verify_" + (Get-Date -Format 'yyyyMMdd_HHmmss'))

try {
    $cnfLines = @('[client]', "host=$dbHost", "port=$dbPort", "user=$dbUser")
    if ($dbPass -ne '') { $cnfLines += "password=$dbPass" }
    Set-Content -Path $defaultsFile -Value $cnfLines -Encoding ASCII

    Expand-Archive -Path $ZipPath -DestinationPath $tmpDir -Force
    $sqlFile = (Get-ChildItem $tmpDir -Filter '*.sql' | Select-Object -First 1).FullName
    (Get-Content -Raw $sqlFile) `
        -replace "CREATE DATABASE /\*!32312 IF NOT EXISTS\*/ ``$dbName``", "CREATE DATABASE /*!32312 IF NOT EXISTS*/ ``$TargetTestDb``" `
        -replace "USE ``$dbName``;", "USE ``$TargetTestDb``;" | Set-Content -Path $sqlFile -Encoding UTF8

    Get-Content -Raw $sqlFile | & $mysql "--defaults-extra-file=$defaultsFile"
    if ($LASTEXITCODE -ne 0) { throw "Restore into $TargetTestDb failed." }

    $origTables = & $mysql "--defaults-extra-file=$defaultsFile" -N -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$dbName'"
    $testTables = & $mysql "--defaults-extra-file=$defaultsFile" -N -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$TargetTestDb'"
    Write-Host "Isolated restore verified: source_tables=$origTables, restored_tables=$testTables"
} finally {
    if (Test-Path $defaultsFile) {
        & $mysql "--defaults-extra-file=$defaultsFile" -e "DROP DATABASE IF EXISTS ``$TargetTestDb``;" 2>$null
        Remove-Item -LiteralPath $defaultsFile -Force
    }
    if (Test-Path $tmpDir) { Remove-Item -Recurse -Force $tmpDir }
}
