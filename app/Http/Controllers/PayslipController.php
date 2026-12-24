<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Repositories\PayslipRepository;
use App\Services\PayslipPrinter;
use App\Jobs\PrintPayslipsJob;
use App\Models\BackgroundTask;
use App\Services\BackgroundTaskService;
use App\Tables\TableRegistry;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Payroll → Payslips: find salaries, draft or transferred (employee ID range, months, department, status), and print their payslips at once. */
class PayslipController extends Controller
{
    use RendersAjax;

    private TableRegistry $tables;
    private PayslipRepository $payslips;

    public function __construct(TableRegistry $tables, PayslipRepository $payslips)
    {
        $this->tables = $tables;
        $this->payslips = $payslips;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'payroll.payslips', [
            'payslipsTable' => $this->tables->render(\App\Tables\PayslipsTable::KEY, $request),
            'printConfig' => config('payroll.payslip_print'),
        ]);
    }

    /**
     * One PDF with the ticked payslips (ids[]), or with every payslip the table shows
     * for its search / filters (table = the table's state as a query string).
     */
    public function print(Request $request)
    {
        $data = $request->validate([
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
            'table' => ['nullable', 'string', 'max:2000'],
            'slips_per_page' => ['nullable', 'integer'],
            'paper' => ['nullable', 'string'],
            'orientation' => ['nullable', 'string'],
            'details' => ['nullable', 'boolean'],
        ]);
        $max = (int) config('payroll.payslip_print.max');

        $slips = $this->payslips->forPrint($data['ids'] ?? [], (string) ($data['table'] ?? ''), $max + 1);

        if ($slips->isEmpty()) {
            throw ValidationException::withMessages(['ids' => __('messages.payslip.nothing_to_print')]);
        }
        if ($slips->count() > $max) {
            throw ValidationException::withMessages(['ids' => __('messages.payslip.too_many', ['max' => $max])]);
        }

        // Made in the background; this tab waits for it and then shows the PDF (no time-out on big prints).
        $task = app(BackgroundTaskService::class)->start($request->user(), BackgroundTask::TYPE_PAYSLIPS_PDF,
            trans_choice('messages.tasks.label_payslips', $slips->count(), ['count' => $slips->count()]), PrintPayslipsJob::class, [
                'ids' => $slips->pluck('id')->all(),
                'options' => PayslipPrinter::options($data),
            ]);

        return $this->taskResult($task);
    }

    /** Done already (or the "sync" queue): the PDF itself; otherwise the page that waits for it. */
    private function taskResult(BackgroundTask $task)
    {
        if ($task->status === BackgroundTask::DONE && $task->file_path) {
            return response()->file(storage_path('app/' . $task->file_path), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $task->file_name . '"',
            ]);
        }
        if ($task->status === BackgroundTask::FAILED) {
            throw ValidationException::withMessages(['ids' => $task->message]);
        }

        return redirect()->route('tasks.wait', $task);
    }
}
