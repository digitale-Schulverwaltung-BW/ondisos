<?php
// inc/bootstrap.php

declare(strict_types=1);

// Error handling
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Load Composer autoloader (for external packages like mPDF)
$composerAutoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
}

// Autoloader for App\* classes
spl_autoload_register(function (string $class) {
    // Convert namespace to file path
    // App\Models\Anmeldung -> src/Models/Anmeldung.php
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/../src/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

// API-only port (8080 in the Docker image): nothing but the frontend API, before any session or DB access.
// Apache already filters the paths; this catches a changed web server config.
if (App\Utils\ApiListener::refuses($_SERVER)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit(App\Services\MessageService::get('errors.api_port_only'));
}

// Load environment variables
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    App\Config\EnvLoader::load($envFile);
}

// Start session early so TenantContext can read session vars below.
// Guard: CLI (PHPUnit) has no sessions; also skip if already active.
if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
    App\Utils\SessionCookie::configure(
        filter_var(App\Config\EnvLoader::get('SESSION_SECURE', 'true'), FILTER_VALIDATE_BOOLEAN)
    );
    session_start();
}

// Initialize TenantContext — must run before auto-expunge block
$multiTenantEnabled = filter_var(
    App\Config\EnvLoader::get('MULTI_TENANT_ENABLED', 'false'),
    FILTER_VALIDATE_BOOLEAN
);
if (!$multiTenantEnabled) {
    // Single-tenant mode: always tenant 1
    App\Config\TenantContext::initialize(1);
} else {
    $isApiRequest = defined('API_REQUEST') && API_REQUEST === true;

    if ($isApiRequest) {
        // API request: resolve tenant from ?tenant=<slug> query/post param
        $slug = $_GET['tenant'] ?? $_POST['tenant'] ?? '';
        if ($slug !== '') {
            $tenantRepo = new App\Repositories\TenantRepository();
            $tenant = $tenantRepo->findBySlug($slug);
            if ($tenant !== null && (bool)$tenant['active']) {
                App\Config\TenantContext::initialize((int)$tenant['id']);
            }
        }
        // If slug missing/invalid/inactive: TenantContext stays uninitialized → endpoint returns 401
    } else {
        // Browser request: resolve from session set by login.php
        if (!empty($_SESSION['is_platform_admin'])) {
            // Platform admin: works in the tenant chosen with the switcher. Without a choice the context stays
            // uninitialized (no cross-tenant view); auth.php sends the admin to tenants.php.
            $switchedTenantId = $_SESSION['switched_tenant_id'] ?? null;
            if ($switchedTenantId !== null) {
                App\Config\TenantContext::initialize((int)$switchedTenantId);
            }
        } elseif (!empty($_SESSION['tenant_id'])) {
            // Tenant admin: scoped to their own tenant
            App\Config\TenantContext::initialize((int)$_SESSION['tenant_id']);
        }
        // Else: TenantContext uninitialized — auth.php will redirect to login
    }
}

// Tenant switcher — platform admin only, runs on every admin page (all include bootstrap.php)
// Must run AFTER the TenantContext initialization block above so it can override the context.
if (($multiTenantEnabled ?? false) && !empty($_SESSION['is_platform_admin'])) {
    // POST mit CSRF-Token: ein Link darf den Mandanten nicht umschalten
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_tenant'])) {
        require_once __DIR__ . '/csrf.php';
        try {
            csrf_validate();
        } catch (InvalidArgumentException $e) {
            http_response_code(403);
            exit('Ungültiger Sicherheitstoken. Bitte laden Sie die Seite neu.');
        }
        $switchVal = (int)$_POST['switch_tenant'];
        if ($switchVal > 0 && (new App\Repositories\TenantRepository())->findById($switchVal) !== null) {
            $_SESSION['switched_tenant_id'] = $switchVal;
            App\Config\TenantContext::initialize($switchVal);
        }
        // PRG: redirect to current page (GET)
        $cleanUrl = $_SERVER['REQUEST_URI'];
        header('Location: ' . $cleanUrl);
        exit;
    }
}

// Set error handler
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) {
    error_log("Error [$errno]: $errstr in $errfile on line $errline");
    
    if (!(error_reporting() & $errno)) {
        return false;
    }
    
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

// Set exception handler
set_exception_handler(function (Throwable $e) {
    error_log('Uncaught exception: ' . $e->getMessage());
    http_response_code(500);
    
    if (ini_get('display_errors')) {
        echo '<pre>Error: ' . htmlspecialchars($e->getMessage()) . '</pre>';
    } else {
        echo 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.';
    }
    exit;
});

// Force HTTPS in production (if enabled)
// This is a fallback - primary enforcement should be via Apache/Nginx config
$forceHttps = filter_var($_ENV['FORCE_HTTPS'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
if ($forceHttps && php_sapi_name() !== 'cli') {
    // Check if request is not already HTTPS
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    if (!$isHttps) {
        $redirectUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: ' . $redirectUrl, true, 301);
        exit('Redirecting to HTTPS...');
    }
}

// Run auto-expunge (throttled, only runs every X hours)
// This is non-blocking and won't affect page load
if (!defined('SKIP_AUTO_EXPUNGE')) {
    try {
        $expungeRepo = new \App\Repositories\AnmeldungRepository();
        $expungeService = new \App\Services\ExpungeService($expungeRepo);
        $requestExpunge = new \App\Services\RequestExpungeService($expungeService);
        $requestExpunge->checkAndRun();
    } catch (\Throwable $e) {
        // Silently fail - don't break the application
        error_log('Auto-expunge check failed: ' . $e->getMessage());
    }
}