<?php

namespace Warehouse\Controllers;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Warehouse\Service\ETLService;

class ETLController
{
    private ETLService $etlService;

    public function __construct(ETLService $etlService)
    {
        $this->etlService = $etlService;
    }

    public function extractData(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $params = $request->getQueryParams();
        $source = $params['source'] ?? null;
        $query = $params['query'] ?? null;
        $databaseName = $params['database'] ?? null;
        $collectionName = $params['collection'] ?? null;

        if (!$source || !$query) {
            return $this->json($response, ['error' => 'Missing required parameters: source and query'], 400);
        }

        try {
            $data = $this->etlService->extractData($source, $query, $databaseName, $collectionName);
            return $this->json($response, ['data' => $data]);
        } catch (\InvalidArgumentException $e) {
            return $this->json($response, ['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            return $this->json($response, ['error' => 'Data extraction failed: ' . $e->getMessage()], 500);
        }
    }

    public function transformData(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $data = $request->getParsedBody();

        if (empty($data) || !is_array($data)) {
            return $this->json($response, ['error' => 'No data provided in request body'], 400);
        }

        try {
            $transformed = $this->etlService->transformData($data);
            return $this->json($response, ['data' => $transformed]);
        } catch (\Throwable $e) {
            return $this->json($response, ['error' => 'Data transformation failed: ' . $e->getMessage()], 500);
        }
    }

    public function loadData(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $data = $request->getParsedBody();
        $params = $request->getQueryParams();
        $target = $params['target'] ?? null;

        if (empty($data) || !is_array($data) || !$target) {
            return $this->json($response, ['error' => 'Missing required parameters: data body and target query param'], 400);
        }

        try {
            $this->etlService->loadData($data, $target);
            return $this->json($response, ['message' => 'Data loaded successfully']);
        } catch (\Throwable $e) {
            return $this->json($response, ['error' => 'Data load failed: ' . $e->getMessage()], 500);
        }
    }

    private function json(ResponseInterface $response, array $data, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
