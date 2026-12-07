param(
    [string]$FrontendUrl = $env:FRONTEND_URL,
    [string]$ApiUrl = $env:API_URL
)

$ErrorActionPreference = 'Stop'

if (-not $FrontendUrl) {
    throw 'Set FRONTEND_URL or pass -FrontendUrl.'
}
if (-not $ApiUrl) {
    throw 'Set API_URL or pass -ApiUrl.'
}

$FrontendUrl = $FrontendUrl.TrimEnd('/')
$ApiUrl = $ApiUrl.TrimEnd('/')

foreach ($path in @('/', '/health', '/login', '/register', '/marketplace')) {
    $response = Invoke-WebRequest -Uri "$FrontendUrl$path" -Method Get
    if ($response.StatusCode -ne 200) {
        throw "Frontend smoke check failed for $path with HTTP $($response.StatusCode)."
    }
    Write-Host "PASS $FrontendUrl$path"
}

$health = Invoke-RestMethod -Uri "$ApiUrl/api/health" -Method Get
if (-not $health) {
    throw 'API health endpoint returned an empty response.'
}
Write-Host "PASS $ApiUrl/api/health"
