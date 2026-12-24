<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/** Live "this code is already used" check for master forms (only these tables can be asked about). */
class CodeCheckController extends Controller
{

    private \App\Repositories\OrganizationRepository $organizationRepository;

    public function __construct(\App\Repositories\OrganizationRepository $organizationRepository)
    {
        $this->organizationRepository = $organizationRepository;
    }
    private const TABLES = ['departments', 'designations', 'grades', 'employee_categories', 'leave_types', 'payroll_components', 'salary_treatments', 'wage_bases'];

    public function __invoke(Request $request)
    {
        $table = (string) $request->query('table');
        $code = trim((string) $request->query('code'));
        abort_unless(in_array($table, self::TABLES, true), 404);

        $taken = $this->organizationRepository->codeTaken($table, $code);

        return response()->json([
            'taken' => $taken,
            'message' => $taken ? __('messages.code_taken', ['code' => $code]) : null,
        ]);
    }
}
