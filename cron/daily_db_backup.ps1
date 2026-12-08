<#
.SYNOPSIS
    Automated daily MariaDB backup for invento_db with external storage, SHA-256 verification, and 30-day retention.
#>
param(
    [string]$BackupRoot = 'D:\Backups\invento_db',
    [int]$RetentionDays = 30,
    [double]$MinFreeDiskGB = 2.0
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$envPath = Join-Path $projectRoot '.env'
$mysqldump = 'C:\xampp\mysql\bin\mysqldump.exe'

if (-not (Test-Path $mysqldump)) {
    throw "mysqldump not found at $mysqldump"
}

if (-not (Test-Path $BackupRoot)) {
    New-Item -ItemType Directory -Path $BackupRoot -Force | Out-Null
}

$logFile = Join-Path $BackupRoot 'backup.log'
function Write-Log([string]$msg) {
    $line = '[' + (Get-Date -Format 'yyyy-MM-dd HH:mm:ss') + '] ' + $msg
    Add-Content -Path $logFile -Value $line -Encoding UTF8
    Write-Host $line
}

# Check target disk capacity
$driveLetter = (Split-Path -Qualifier $BackupRoot).TrimEnd(':')
$drive = Get-PSDrive -Name $driveLetter -PSProvider FileSystem
$freeGB = [math]::Round($drive.Free / 1GB, 2)
if ($freeGB -lt $MinFreeDiskGB) {
    Write-Log "ERROR: Insufficient disk space on ${driveLetter}: (${freeGB} GB free < ${MinFreeDiskGB} GB required)."
    exit 1
}

# Load .env safely without logging secrets
$envVars = @{}
if (Test-Path $envPath) {
    Get-Content $envPath | ForEach-Object {
        $trim = $_.Trim()
        if ($trim -eq '' -or $trim.StartsWith('#')) { return }
        $idx = $trim.IndexOf('=')
        if ($idx -gt 0) {
            $k = $trim.Substring(0, $idx).Trim()
            $v = $trim.Substring($idx + 1).Trim().Trim('"').Trim("'")
            $envVars[$k] = $v
        }
    }
}

$dbHost = if ($envVars['DB_HOST']) { $envVars['DB_HOST'] } else { '127.0.0.1' }
$dbPort = if ($envVars['DB_PORT']) { $envVars['DB_PORT'] } else { '3306' }
$dbName = if ($envVars['DB_DATABASE']) { $envVars['DB_DATABASE'] } else { 'invento_db' }
$dbUser = if ($envVars['DB_USERNAME']) { $envVars['DB_USERNAME'] } else { 'root' }
$dbPass = if ($envVars['DB_PASSWORD']) { $envVars['DB_PASSWORD'] } else { '' }

# Pass credentials via temporary defaults-extra-file so password never appears in CLI args
$defaultsFile = Join-Path $env:TEMP ("my_backup_" + [guid]::NewGuid().ToString('N') + ".cnf")
$ts = Get-Date -Format 'yyyyMMdd_HHmmss'
$sqlFile = Join-Path $BackupRoot "${dbName}_${ts}.sql"
$zipFile = "${sqlFile}.zip"
$shaFile = "${zipFile}.sha256"

try {
    $cnfLines = @(
        '[client]',
        "host=$dbHost",
        "port=$dbPort",
        "user=$dbUser"
    )
    if ($dbPass -ne '') {
        $cnfLines += "password=$dbPass"
    }
    Set-Content -Path $defaultsFile -Value $cnfLines -Encoding ASCII

    Write-Log "Starting backup of '$dbName' (Disk ${driveLetter}: ${freeGB} GB free)..."
    & $mysqldump "--defaults-extra-file=$defaultsFile" --single-transaction --routines --triggers --events --hex-blob --databases $dbName "--result-file=$sqlFile"
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path $sqlFile) -or (Get-Item $sqlFile).Length -eq 0) {
        throw "mysqldump failed with exit code $LASTEXITCODE"
    }

    $sqlBytes = (Get-Item $sqlFile).Length
    Compress-Archive -Path $sqlFile -DestinationPath $zipFile -Force
    Remove-Item -LiteralPath $sqlFile -Force

    $zipBytes = (Get-Item $zipFile).Length
    $hash = (Get-FileHash -Path $zipFile -Algorithm SHA256).Hash
    Set-Content -Path $shaFile -Value "$hash  $(Split-Path -Leaf $zipFile)" -Encoding ASCII

    # Apply retention policy (keep baseline + backups newer than RetentionDays)
    $cutoff = (Get-Date).AddDays(-$RetentionDays)
    $pruned = 0
    Get-ChildItem -Path $BackupRoot -Filter "${dbName}_*.sql.zip" | Where-Object {
        $_.Name -notlike '*_baseline_*' -and $_.LastWriteTime -lt $cutoff
    } | ForEach-Object {
        Remove-Item -LiteralPath $_.FullName -Force
        $shaSidecar = $_.FullName + '.sha256'
        if (Test-Path $shaSidecar) { Remove-Item -LiteralPath $shaSidecar -Force }
        $pruned++
    }

    Write-Log "SUCCESS: Created $(Split-Path -Leaf $zipFile) (SQL=${sqlBytes}B, ZIP=${zipBytes}B, SHA256=${hash}), pruned=${pruned} old archive(s)."
} finally {
    if (Test-Path $defaultsFile) { Remove-Item -LiteralPath $defaultsFile -Force }
    if (Test-Path $sqlFile) { Remove-Item -LiteralPath $sqlFile -Force }
}
