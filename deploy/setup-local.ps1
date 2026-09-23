param([switch]$NewCopy)
$ErrorActionPreference = 'Stop'
$project = Split-Path $PSScriptRoot -Parent
foreach ($tool in @('php', 'composer', 'node', 'npm')) {
    if (-not (Get-Command $tool -ErrorAction SilentlyContinue)) { throw "Install $tool before running setup." }
}
function Invoke-Checked([string]$Command, [string[]]$Arguments) {
    & $Command @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$Command failed. Fix the error above and run setup again." }
}
Push-Location (Join-Path $project 'des-api')
try {
    Invoke-Checked 'php' @('--version')
    Invoke-Checked 'composer' @('install', '--no-interaction', '--prefer-dist')
    if (-not (Test-Path '.env')) { Copy-Item '.env.example' '.env' }
    if ($NewCopy) {
        # Keep the old database and environment file available for rollback.
        $backup = '.env.before-shared-' + (Get-Date -Format 'yyyyMMdd-HHmmss')
        Copy-Item '.env' $backup
        $databasePath = (Join-Path (Get-Location).Path ('database/shared-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.sqlite')).Replace('\', '/')
        [IO.File]::WriteAllText($databasePath, '')
        $content = Get-Content '.env' -Raw
        foreach ($setting in (@{DB_CONNECTION='sqlite'; DB_DATABASE=('"' + $databasePath + '"'); DB_URL=''}.GetEnumerator())) {
            $pattern = '(?m)^' + $setting.Key + '=.*$'
            $line = $setting.Key + '=' + $setting.Value
            if ($content -match $pattern) { $content = [regex]::Replace($content, $pattern, [System.Text.RegularExpressions.MatchEvaluator]{ param($match) $line }) }
            else { $content += "`n$line`n" }
        }
        [IO.File]::WriteAllText((Join-Path (Get-Location).Path '.env'), $content, (New-Object Text.UTF8Encoding($false)))
        Write-Host "Created a separate database. Previous environment saved in $backup."
    }
    if (-not (Test-Path 'database/database.sqlite')) { New-Item 'database/database.sqlite' -ItemType File | Out-Null }
    Invoke-Checked 'php' @('artisan', 'config:clear')
    if (-not (Select-String -Path '.env' -Pattern '^APP_KEY=.+$' -Quiet)) {
        Invoke-Checked 'php' @('artisan', 'key:generate', '--force')
    }
    Invoke-Checked 'php' @('artisan', 'migrate', '--force')
    Invoke-Checked 'php' @('artisan', 'event:restore-setup', '--if-empty')
} finally { Pop-Location }
Push-Location (Join-Path $project 'des-web')
try { Invoke-Checked 'npm' @('ci', '--no-audit', '--no-fund') }
finally { Pop-Location }
Write-Host 'Setup complete. Your new admin login is in des-api/storage/app/setup-credentials.txt.'
Write-Host 'Run run-local.cmd to open the backend and frontend terminals.'
Write-Host 'If this laptop already had demo data, use setup-local.cmd -NewCopy to load the shared setup in a separate database.'
