<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Http\Requests\Organization\DepartmentRequest;
use App\Models\Department;
use App\Repositories\OrganizationRepository;
use App\Services\OrganizationService;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    use RendersAjax;

    private OrganizationRepository $organization;
    private OrganizationService $organizationService;

    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(OrganizationRepository $organization, OrganizationService $organizationService, \App\Tables\TableRegistry $tableRegistry)
    {
        $this->tableRegistry = $tableRegistry;
        $this->organization = $organization;
        $this->organizationService = $organizationService;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'organization.departments', $this->sheetData());
    }

    public function store(DepartmentRequest $request)
    {
        $department = $this->organizationService->createDepartment($request->validated());

        // Added from another form (the + next to a Department list): send back just the new option.
        if ($request->boolean('quick')) {
            return response()->json([
                'message' => __('messages.department.saved'),
                'option' => ['value' => (string) $department->id, 'text' => $department->name],
            ]);
        }

        return $this->saved($request, __('messages.department.saved'));
    }

    public function update(DepartmentRequest $request, Department $department)
    {
        $this->organizationService->updateDepartment($department, $request->validated());

        return $this->saved($request, __('messages.department.updated'));
    }

    public function destroy(Request $request, Department $department)
    {
        $this->organizationService->deactivateDepartment($department);

        return $this->saved($request, __('messages.department.deleted'));
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('organization.departments', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route('departments.index')->with('status', $message);
    }

    private function sheetData(): array
    {
        $tableConfig = config('payroll.tables.departments');
        $tableConfig['columns'] = config('payroll_columns.' . $tableConfig['columns_key'], []);

        return [
            'departmentsTable' => $this->tableRegistry->render('departments', request()),
            'tableConfig' => $tableConfig,
            'formFields' => config('payroll.forms.department'),
        ];
    }
}
