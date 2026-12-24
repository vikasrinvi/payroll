<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Repositories\DashboardRepository;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use RendersAjax;

    private DashboardRepository $dashboard;

    public function __construct(DashboardRepository $dashboard)
    {
        $this->dashboard = $dashboard;
    }

    public function index(Request $request)
    {
        $month = $request->input('month');
        if ($month && ! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = null;
        }

        return $this->renderPage($request, 'dashboard.index', $this->dashboard->payrollSummary($month));
    }
}
