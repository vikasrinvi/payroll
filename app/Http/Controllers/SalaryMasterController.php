<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Http\Requests\Employees\SalaryRateRequest;
use App\Http\Requests\Employees\SalaryRatesRequest;
use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Repositories\SalaryMasterRepository;
use Illuminate\Http\Request;

class SalaryMasterController extends Controller
{
    use RendersAjax;

    private SalaryMasterRepository $salaryMasters;

    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(SalaryMasterRepository $salaryMasters, \App\Tables\TableRegistry $tableRegistry)
    {
        $this->tableRegistry = $tableRegistry;
        $this->salaryMasters = $salaryMasters;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'salary-master.index', $this->pageData($request));
    }

    /** Just the table body + pager for the current search / filter / sort / page. */
    public function table(Request $request)
    {
        return response()->json([
            'html' => $this->salaryMasters->tableHtml($request->all(), $request->user()->canAccess('salary_master.manage')),
        ]);
    }

    /** All salary history of one employee ("View more" in the Salary Master row), page by page. */
    public function history(Request $request, Employee $employee)
    {
        $history = $this->salaryMasters->historyFor($employee);
        $page = function ($rows, string $name) use ($request) {
            $current = max(1, (int) $request->query($name, 1));

            return new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($current, 10)->values(), $rows->count(), 10, $current, [
                'path' => $request->url(), 'pageName' => $name, 'query' => $request->query(),
            ]);
        };

        return $this->renderPage($request, 'salary-master.history', [
            'employee' => $employee->load('department'),
            'heads' => $history['heads'],
            'changesPager' => $page($history['changes'], 'changes_page'),
            'ratesPager' => $page($history['rates'], 'rates_page'),
        ]);
    }

    public function latestSalary(Employee $employee)
    {
        return response()->json($this->salaryMasters->latestSalaryFor($employee));
    }

    public function store(SalaryRatesRequest $request)
    {
        $data = $request->validated();
        $this->salaryMasters->saveSalary((int) $data['employee_id'], $data['effective_from'] ?? null, $request->rates(), (bool) ($data['income_tax_applicable'] ?? false));

        return $this->saved($request, __('messages.salary_master.saved'));
    }

    public function updateRate(SalaryRateRequest $request, EmployeeSalaryRate $salaryRate)
    {
        $this->salaryMasters->updateRate($salaryRate, $request->validated());

        return $this->saved($request, __('messages.salary_master.updated'));
    }

    public function destroyRate(Request $request, EmployeeSalaryRate $salaryRate)
    {
        $this->salaryMasters->deleteRate($salaryRate);

        return $this->saved($request, __('messages.salary_master.deleted'));
    }

    /** After a save the page keeps its search / filter / page and reloads only the table. */
    private function saved(Request $request, string $message)
    {
        // Saved on an employee's history page: that page shows again.
        if ($request->ajax() && $request->query('from') === 'history') {
            return response()->json(['message' => $message, 'reload' => true]);
        }
        if ($request->ajax()) {
            return response()->json(['message' => $message, 'refresh' => 'salary-master']);
        }

        return redirect()->route('salary-master.index')->with('status', $message);
    }

    /** The whole page again (a head changed, so the Add Salary form changed too). */
    public function pageHtml(Request $request): string
    {
        return view('salary-master.index', $this->pageData($request))->render();
    }

    /** The head master, for those allowed to see it; Add only for those allowed to change heads. */
    private function headsTable(Request $request): ?array
    {
        $user = $request->user();
        if (! $user || ! $user->canAccess('salary_heads.view')) {
            return null;
        }
        $table = $this->tableRegistry->render('salary_heads', $request);
        $table['config']['features']['add'] = $user->canAccess('salary_heads.manage');

        return $table;
    }

    private function pageData(Request $request): array
    {
        $filters = $this->salaryMasters->normalizeFilters($request->all());

        return [
            'tableHtml' => $this->salaryMasters->tableHtml($filters, request()->user()->canAccess('salary_master.manage')),
            'filters' => $filters,
            'departmentOptions' => $this->salaryMasters->departmentOptions(),
            'perPageOptions' => SalaryMasterRepository::PER_PAGE_OPTIONS,
            'employeeOptions' => $this->salaryMasters->employeeOptions(),
            'formHeads' => $this->salaryMasters->formHeads(),
            'headsTable' => $this->headsTable($request),
            'pfRules' => \App\Models\StatutoryPayrollRule::activePfRules(),
            'defaultPfRule' => \App\Models\StatutoryPayrollRule::defaultPfRule(),
            'currentPfRule' => $this->salaryMasters->currentStatutoryRule('pf'),
            'currentEsicRule' => $this->salaryMasters->currentStatutoryRule('esic'),
        ];
    }
}
