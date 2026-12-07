param(
    [ValidateRange(1, 65535)]
    [int]$Port = 8000
)

$ErrorActionPreference = 'Stop'

$phpPath = (Get-Command php -ErrorAction Stop).Source
$extensionDirectory = (& $phpPath -r "echo ini_get('extension_dir');").Trim()
$opcacheExtension = Join-Path $extensionDirectory 'php_opcache.dll'
$publicDirectory = Join-Path $PSScriptRoot 'public'
$router = Join-Path $PSScriptRoot 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'

if (-not (Test-Path -LiteralPath $opcacheExtension)) {
    throw "PHP OPcache was not found at '$opcacheExtension'. Enable the XAMPP PHP OPcache extension before starting the API."
}
if (-not (Test-Path -LiteralPath $router)) {
    throw "Laravel's development server router was not found at '$router'. Run composer install from the backend folder first."
}

$scanDirectory = Join-Path ([System.IO.Path]::GetTempPath()) ('campustrade-php-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $scanDirectory | Out-Null
$iniPath = Join-Path $scanDirectory 'opcache.ini'
@"
zend_extension="$opcacheExtension"
opcache.enable=1
opcache.enable_cli=1
"@ | Set-Content -LiteralPath $iniPath -Encoding ASCII

$previousScanDirectory = $env:PHP_INI_SCAN_DIR
$serverExitCode = 0
$env:PHP_INI_SCAN_DIR = if ([string]::IsNullOrEmpty($previousScanDirectory)) {
    $scanDirectory
} else {
    "$scanDirectory;$previousScanDirectory"
}

try {
    $opcacheLoaded = (& $phpPath -r "echo extension_loaded('Zend OPcache') ? 'yes' : 'no';").Trim()
    if ($opcacheLoaded -ne 'yes') {
        throw 'PHP OPcache could not be enabled for the Laravel server process.'
    }

    # Laravel's router resolves index.php from the process working directory.
    # Running PHP directly also ensures the OPcache INI setting reaches it;
    # `artisan serve` filters that setting from its child process.
    Push-Location $publicDirectory
    try {
        & $phpPath -S "127.0.0.1:$Port" $router
        $serverExitCode = $LASTEXITCODE
    } finally {
        Pop-Location
    }
} finally {
    $env:PHP_INI_SCAN_DIR = $previousScanDirectory
    Remove-Item -LiteralPath $scanDirectory -Recurse -Force
}

exit $serverExitCode
