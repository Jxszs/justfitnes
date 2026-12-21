<?php

use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;

// Only serve the compiled app on the temporary loopback test server.
if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'browser') {
    exit;
}
if (preg_match('~^/(build/|favicon|training\.svg$)~', $_SERVER['REQUEST_URI'])) {
    return false;
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->booted(function () {
    app(Vite::class)->useHotFile(__DIR__.'/unused');
});
$app->handleRequest(Request::capture());
