<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Http\Requests\Employees\SalaryRatesRequest;
use App\Repositories\SalaryMasterRepository;
use App\Services\QuickSalarySaver;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Quick Salary: every working employee in one table, one column per salary head. A changed row
 * is saved from its own Effective From (or the one above for all rows), like Add Salary does:
 * a changed head's running rate ends the day before and the others keep their history.
 */
class QuickSalaryController extends Controller
{
    use RendersAjax;

    private SalaryMasterRepository $salaryMasters;
    private QuickSalarySaver $saver;

    public function __construct(SalaryMasterRepository $salaryMasters, QuickSalarySaver $saver)
    {
        $this->salaryMasters = $salaryMasters;
        $this->saver = $saver;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'salary-master.quick', $this->salaryMasters->quickSheet());
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            // Every changed row without a date of its own uses this one.
            'effective_from' => array_merge(['nullable'], SalaryRatesRequest::dateRules()),
            // Changed rows only, as one JSON field (hundreds of employees never hit max_input_vars):
            // {employee id: {from: row date or '', cells: {head id: {value, type}}}}
            'rows_json' => ['required', 'json'],
        ]);
        $rows = (array) json_decode($data['rows_json'], true);
        $allFrom = ! empty($data['effective_from']) ? Carbon::parse($data['effective_from'])->startOfDay() : null;
        ['saved' => $saved, 'problems' => $problems] = $this->saver->save($rows, $allFrom);
        if ($problems) {
            throw ValidationException::withMessages(['rows_json' => __('messages.employee.quick_some_refused', ['count' => count($problems), 'saved' => $saved, 'errors' => implode(' ', array_slice($problems, 0, 10))])]);
        }
        $message = $saved
            ? __('messages.salary_master.quick_saved', ['count' => $saved])
            : __('messages.salary_master.quick_nothing');

        if ($request->ajax()) {
            return response()->json(['message' => $message, 'html' => view('salary-master.quick', $this->salaryMasters->quickSheet())->render()]);
        }

        return redirect()->route('salary-master.quick')->with('status', $message);
    }
}
