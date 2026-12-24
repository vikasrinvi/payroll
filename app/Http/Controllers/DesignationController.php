<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Http\Requests\Organization\DesignationRequest;
use App\Models\Designation;
use App\Repositories\OrganizationRepository;
use App\Services\OrganizationService;
use Illuminate\Http\Request;

class DesignationController extends Controller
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
        return $this->renderPage($request, 'organization.designations', $this->sheetData());
    }

    public function store(DesignationRequest $request)
    {
        $designation = $this->organizationService->createDesignation($request->validated());

        // Added from the employee form: the employee stores the designation title.
        if ($request->boolean('quick')) {
            return response()->json([
                'message' => __('messages.designation.saved'),
                'option' => ['value' => $designation->title, 'text' => $designation->title],
            ]);
        }

        return $this->saved($request, __('messages.designation.saved'));
    }

    public function update(DesignationRequest $request, Designation $designation)
    {
        $this->organizationService->updateDesignation($designation, $request->validated());

        return $this->saved($request, __('messages.designation.updated'));
    }

    public function destroy(Request $request, Designation $designation)
    {
        $this->organizationService->deactivateDesignation($designation);

        return $this->saved($request, __('messages.designation.deleted'));
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('organization.designations', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route('designations.index')->with('status', $message);
    }

    private function sheetData(): array
    {
        $tableConfig = config('payroll.tables.designations');
        $tableConfig['columns'] = config('payroll_columns.' . $tableConfig['columns_key'], []);

        return [
            'designationsTable' => $this->tableRegistry->render('designations', request()),
            'tableConfig' => $tableConfig,
            'formFields' => config('payroll.forms.designation'),
        ];
    }
}
