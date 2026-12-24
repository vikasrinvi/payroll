<?php

namespace App\Http\Controllers;

use App\Models\SalaryHead;
use App\Services\SalaryHeadService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Salary head master (Salary Master page): name, sequence, Add / Deduct and "Show inside Other".
 * The work is done by App\Services\SalaryHeadService.
 */
class SalaryHeadController extends Controller
{
    private SalaryHeadService $heads;

    public function __construct(SalaryHeadService $heads)
    {
        $this->heads = $heads;
    }

    public function store(Request $request)
    {
        $this->heads->create($this->validated($request));

        return $this->saved($request, __('messages.salary_master.head_saved'));
    }

    public function update(Request $request, SalaryHead $salaryHead)
    {
        $this->heads->update($salaryHead, $this->validated($request, $salaryHead));

        return $this->saved($request, __('messages.salary_master.head_updated'));
    }

    public function destroy(Request $request, SalaryHead $salaryHead)
    {
        $this->heads->delete($salaryHead);

        return $this->saved($request, __('messages.salary_master.head_deleted'));
    }

    private function validated(Request $request, ?SalaryHead $head = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title'), Rule::unique('salary_heads', 'name')->ignore(optional($head)->id)],
            'sequence' => ['required', 'integer', 'min:1', 'max:999'],
            'add_deduct' => ['required', Rule::in(array_keys(SalaryHead::addDeductOptions()))],
            'is_other' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', Rule::exists('employee_categories', 'id')->whereNull('deleted_at')],
        ], [], ['add_deduct' => 'Add / Deduct']);
        // A category user's head is always their own category's.
        $limit = \App\Support\CategoryAccess::limit();
        $data['categories'] = $limit !== null ? [$limit] : array_values(array_filter((array) ($data['categories'] ?? [])));
        $data['is_other'] = (bool) ($data['is_other'] ?? false);
        $data['is_active'] = $request->has('is_active') ? (bool) $data['is_active'] : true;

        return $data;
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json(['message' => $message, 'html' => app(SalaryMasterController::class)->pageHtml($request)]);
        }

        return redirect()->route('salary-master.index')->with('status', $message);
    }
}
