$ErrorActionPreference = "Stop"
Set-Location (Join-Path $PSScriptRoot "..")

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    throw "Docker Desktop is not installed or is not running."
}

if (-not (Test-Path ".env.docker")) {
    Copy-Item ".env.docker.example" ".env.docker"

    function New-RandomHex([int]$ByteCount) {
        $bytes = New-Object byte[] $ByteCount
        [Security.Cryptography.RandomNumberGenerator]::Fill($bytes)
        return [Convert]::ToHexString($bytes).ToLowerInvariant()
    }

    $keyBytes = New-Object byte[] 32
    [Security.Cryptography.RandomNumberGenerator]::Fill($keyBytes)
    $appKey = "base64:" + [Convert]::ToBase64String($keyBytes)
    $content = Get-Content ".env.docker" -Raw
    $content = $content.Replace("APP_KEY=GENERATE_BEFORE_STARTING", "APP_KEY=$appKey")
    $content = $content.Replace("DB_PASSWORD=CHANGE_TO_A_LONG_RANDOM_PASSWORD", "DB_PASSWORD=$(New-RandomHex 24)")
    $content = $content.Replace("DB_ROOT_PASSWORD=CHANGE_TO_A_DIFFERENT_LONG_RANDOM_PASSWORD", "DB_ROOT_PASSWORD=$(New-RandomHex 24)")
    Set-Content ".env.docker" $content -NoNewline

    Write-Host "Created .env.docker with random local secrets."
    Write-Host "Edit EVENT_HOST in .env.docker to this computer's reserved LAN IP, then run this script again."
    exit 0
}

$configuredHost = (Select-String -Path ".env.docker" -Pattern '^EVENT_HOST=(.+)$').Matches.Groups[1].Value
if ($configuredHost -eq "CHANGE_TO_RESERVED_LAN_IP") {
    throw "Set EVENT_HOST in .env.docker to this computer's reserved LAN IP."
}

docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker ps

$eventHost = (Select-String -Path ".env.docker" -Pattern '^EVENT_HOST=(.+)$').Matches.Groups[1].Value
$eventPort = (Select-String -Path ".env.docker" -Pattern '^EVENT_PORT=(.+)$').Matches.Groups[1].Value
$eventHttpsPort = (Select-String -Path ".env.docker" -Pattern '^EVENT_HTTPS_PORT=(.+)$').Matches.Groups[1].Value
Write-Host "Certificate setup: http://${eventHost}:${eventPort}/offline-setup.html"
Write-Host "Secure event site: https://${eventHost}:${eventHttpsPort}"
