<?php
// src/Utils/ApiListener.php
// API-only port: which scripts it serves, and whether a request on it must be refused

declare(strict_types=1);

namespace App\Utils;

/**
 * The Docker image serves the backend on two ports: port 80 (admin interface and API) and port 8080
 * (API only, for the frontend servers). Apache allows only the scripts below on port 8080 and marks the
 * requests with the environment variable ONDISOS_LISTENER=api. bootstrap.php checks again with
 * refuses(), so that a changed or hand-written web server config cannot expose the admin interface on
 * the API port as long as it sets the variable.
 *
 * Keep SCRIPTS in step with the <LocationMatch> in docker/apache/000-default.conf (ApiListenerTest checks it).
 */
final class ApiListener
{
    public const ENV = 'ONDISOS_LISTENER';
    public const VALUE = 'api';

    /** Scripts a frontend server calls (server to server); everything else is admin interface. */
    public const SCRIPTS = [
        '/api/form-config.php',
        '/api/forms.php',
        '/api/health.php',
        '/api/signature-handoff.php',
        '/api/submit.php',
        '/api/upload.php',
        '/pdf/download.php',
    ];

    /**
     * @param array<string, mixed> $server $_SERVER
     */
    public static function isApiListener(array $server): bool
    {
        return ($server[self::ENV] ?? null) === self::VALUE
            || ($server['REDIRECT_' . self::ENV] ?? null) === self::VALUE;
    }

    public static function allows(string $scriptName): bool
    {
        return in_array($scriptName, self::SCRIPTS, true);
    }

    /**
     * True if the request came in on the API port and asks for anything but an API script.
     *
     * @param array<string, mixed> $server $_SERVER
     */
    public static function refuses(array $server): bool
    {
        if (!self::isApiListener($server)) {
            return false;
        }
        $script = $server['SCRIPT_NAME'] ?? '';

        return !is_string($script) || !self::allows($script);
    }
}
