<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Slim\Factory\AppFactory;
use Warehouse\Controllers\ETLController;
use Warehouse\Service\ETLService;
use Warehouse\Storage\Storage;
use Servex\Core\Cache\CacheManager;
use Servex\Core\EventBus;
use Servex\Core\Middleware\CorrelationIdMiddleware;
use Servex\Core\Middleware\LoggingMiddleware;
use Servex\Core\Middleware\RateLimitMiddleware;

$config = require __DIR__ . '/../src/config/config.php';

$cache = new CacheManager();
$eventBus = new EventBus();
$storage = new Storage($config['database'] ?? [], $cache);
$etlService = new ETLService($storage, $cache, $eventBus);
$etlController = new ETLController($etlService);

$app = AppFactory::create();

$app->addBodyParsingMiddleware();
$app->addErrorMiddleware(true, true, true);

// Servex middleware adapted from double-pass to Slim's PSR-15-compatible callable form
$correlationMw = new CorrelationIdMiddleware();
$app->add(function ($request, $handler) use ($correlationMw) {
    return $correlationMw($request, fn($req) => $handler->handle($req));
});

$loggingMw = new LoggingMiddleware();
$app->add(function ($request, $handler) use ($loggingMw) {
    return $loggingMw($request, fn($req) => $handler->handle($req));
});

$rateLimitMw = new RateLimitMiddleware($cache, 100, 60);
$app->add(function ($request, $handler) use ($rateLimitMw) {
    return $rateLimitMw($request, fn($req) => $handler->handle($req));
});

$app->get('/extract', [$etlController, 'extractData']);
$app->post('/transform', [$etlController, 'transformData']);
$app->post('/load', [$etlController, 'loadData']);

$app->get('/health', function ($request, $response) {
    $response->getBody()->write(json_encode(['status' => 'ok']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->run();
