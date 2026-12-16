<?php

declare(strict_types=1);

use Slim\App;

// Errors belong in the log, never in a response body.
ini_set('display_errors', '0');

try {
    /** @var array{http: App<null>} $app */
    $app = require dirname(__DIR__) . '/bootstrap.php';
    $app['http']->run();
} catch (Throwable $e) {
    // Last resort: startup failed, so Slim's error handler does not exist yet.
    error_log((string) $e);
    http_response_code(500);
    header('Content-Type: application/problem+json');
    echo '{"type":"about:blank","title":"Internal Server Error","status":500,'
        . '"detail":"The server could not start."}';
}
