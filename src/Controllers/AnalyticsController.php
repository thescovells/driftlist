<?php
declare(strict_types=1);

namespace Cadence\Controllers;

use Cadence\Http\Router;
use Cadence\Services\AnalyticsService;
use Exception;

class AnalyticsController
{
    private AnalyticsService $analyticsService;

    public function __construct()
    {
        $this->analyticsService = new AnalyticsService();
    }

    public function index(array $request): void
    {
        $tenantId = $request['auth']['active_tenant']['id'];

        try {
            $stats = $this->analyticsService->getHouseholdStats($tenantId);
            Router::json(['data' => $stats]);
        } catch (Exception $e) {
            Router::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }
}
