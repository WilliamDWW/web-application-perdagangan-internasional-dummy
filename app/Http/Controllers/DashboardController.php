<?php

namespace App\Http\Controllers;

use App\Services\TradeDashboardService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(TradeDashboardService $dashboardService): View
    {
        $metrics = $dashboardService->getMetrics();

        return view('dashboard', compact('metrics'));
    }
}
