<?php

namespace App\View\Composers;

use App\Reports\ReportDataset;
use App\Reports\ReportEngine;
use Illuminate\View\View;

/** Fixed lists the Payroll Reports views show (column kinds, page sizes), so the views need not reach into App\Reports. */
class ReportViewComposer
{
    public function compose(View $view): void
    {
        $view->with([
            'reportNumericTypes' => ReportDataset::NUMERIC_TYPES,
            'reportEmployeeColumns' => ReportDataset::EMPLOYEE_COLUMNS,
            'reportPerPageOptions' => ReportEngine::PER_PAGE,
            'reportPaysheetDataset' => ReportEngine::PAYSHEET_DATASET,
        ]);
    }
}
