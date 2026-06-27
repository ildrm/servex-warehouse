<?php

declare(strict_types=1);

use Warehouse\Controllers\ETLController;
use Slim\App;

return static function (App $app): void {
    $app->get('/extract', [ETLController::class, 'extractData']);
    $app->post('/transform', [ETLController::class, 'transformData']);
    $app->post('/load', [ETLController::class, 'loadData']);

    $app->get('/health', function ($request, $response) {
        $response->getBody()->write(json_encode(['status' => 'ok']));
        return $response->withHeader('Content-Type', 'application/json');
    });
};
