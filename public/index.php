<?php

use App\StartPage\Front;
use App\StartPage\Publisher;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$root = dirname(__DIR__);

// The start page comes from ready-made files. Until the end of this block nothing may need the framework, the packages
// or the database: the page has to appear without them too.
foreach (['Support/Network', 'Support/Places', 'StartPage/VisitorAddress', 'StartPage/PageStore', 'StartPage/Front'] as $class) {
    require "{$root}/app/{$class}.php";
}

$front = Front::fromGlobals($root);
$app = null;

if ($front->isResponsible()) {
    if ($front->needsPublishing()) {
        $front->publishWith(function () use ($root, &$app): void {
            require $root.'/vendor/autoload.php';
            $app = require $root.'/bootstrap/app.php';
            $app->instance('request', Request::capture());
            $app->make(Kernel::class)->bootstrap();
            $app->make(Publisher::class)->refresh();
        });
    }

    if ($front->send()) {
        return;
    }
}

// Whatever php.ini says about it, nobody has to know the version of PHP.
header_remove('X-Powered-By');

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $root.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require_once $root.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app ??= require $root.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
