<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Simple code + name masters (Grade, Employee Category): list, add, edit, mark inactive.
 * Each master is a small subclass naming its model, table key and wording.
 */
abstract class LookupMasterController extends Controller
{
    use RendersAjax;

    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(\App\Tables\TableRegistry $tableRegistry)
    {
        $this->tableRegistry = $tableRegistry;
    }

    /** Model class (code, name, status). */
    abstract protected function model(): string;

    /** Key in config('payroll.tables'), the server table and the URL (e.g. grades). */
    abstract protected function tableKey(): string;

    /** Key in resources/lang/en/messages.php and config('payroll.forms') (e.g. grade). */
    abstract protected function messageKey(): string;

    public function index(Request $request)
    {
        return $this->renderPage($request, 'organization.lookup', $this->sheetData());
    }

    public function store(Request $request)
    {
        $model = $this->model();
        $row = $model::create($this->validated($request));

        // Added from the "+" in the employee form: send back just the new option.
        if ($request->boolean('quick')) {
            return response()->json([
                'message' => __('messages.' . $this->messageKey() . '.saved'),
                'option' => ['value' => (string) $row->id, 'text' => $model::forSelect()[$row->id] ?? $row->name],
            ]);
        }

        return $this->saved($request, __('messages.' . $this->messageKey() . '.saved'));
    }

    /**
     * @param  int|string  $id
     */
    public function update(Request $request, $id)
    {
        $row = $this->find($id);
        $row->update($this->validated($request, $row));

        return $this->saved($request, __('messages.' . $this->messageKey() . '.updated'));
    }

    /**
     * Soft delete: gone from lists and dropdowns, kept in the database; employees keep showing it.
     *
     * @param  int|string  $id
     */
    public function destroy(Request $request, $id)
    {
        $row = $this->find($id);
        $row->update(['status' => \App\Support\PayrollConstants::STATUS_INACTIVE]);
        $row->delete();

        return $this->saved($request, __('messages.' . $this->messageKey() . '.deleted'));
    }

    /**
     * @param  int|string  $id
     */
    private function find($id): Model
    {
        $model = $this->model();

        return $model::findOrFail($id);
    }

    private function validated(Request $request, ?Model $row = null): array
    {
        $model = $this->model();
        $table = (new $model)->getTable();

        return $request->validate([
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'code' => ['required', 'string', 'max:20', new \App\Rules\FieldRule('code'), Rule::unique($table, 'code')->ignore(optional($row)->id)],
            'status' => ['nullable', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::activeInactiveOptions())],
        ] + array_fill_keys($this->switches(), ['nullable', 'boolean'])) + ['status' => \App\Support\PayrollConstants::STATUS_ACTIVE];
    }

    /** Tick boxes this master has besides code / name / status (e.g. a category's PF, ESIC). */
    protected function switches(): array
    {
        return [];
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('organization.lookup', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route(config('payroll.tables.' . $this->tableKey() . '.route') . '.index')->with('status', $message);
    }

    private function sheetData(): array
    {
        $tableConfig = config('payroll.tables.' . $this->tableKey());
        $tableConfig['columns'] = config('payroll_columns.' . $tableConfig['columns_key'], []);

        return [
            'lookupTable' => $this->tableRegistry->render($this->tableKey(), request()),
            'tableConfig' => $tableConfig,
            'formFields' => config('payroll.forms.' . $this->messageKey()),
            'storeAction' => route(config('payroll.tables.' . $this->tableKey() . '.route') . '.store'),
            'helpKey' => $this->tableKey(),
        ];
    }
}
