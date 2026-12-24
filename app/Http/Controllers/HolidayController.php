<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Http\Requests\Attendance\HolidayRequest;
use App\Http\Requests\Attendance\QuickHolidayRequest;
use App\Models\Holiday;
use App\Repositories\AttendanceRepository;
use App\Services\AttendanceService;
use Illuminate\Http\Request;

class HolidayController extends Controller
{
    use RendersAjax;

    private AttendanceRepository $attendance;
    private AttendanceService $attendanceService;

    private \App\Repositories\OrganizationRepository $organizationRepository;
    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(AttendanceRepository $attendance, AttendanceService $attendanceService, \App\Repositories\OrganizationRepository $organizationRepository, \App\Tables\TableRegistry $tableRegistry)
    {
        $this->organizationRepository = $organizationRepository;
        $this->tableRegistry = $tableRegistry;
        $this->attendance = $attendance;
        $this->attendanceService = $attendanceService;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'attendance.holidays', $this->sheetData());
    }

    public function store(HolidayRequest $request)
    {
        $this->attendanceService->createHoliday($request->validated());

        return $this->saved($request, __('messages.holiday.saved'));
    }

    /**
     * Quick Holiday Calendar: the year's holidays and weekly offs, for the dates to click on. A category user
     * gets the holidays for everyone and their category's.
     */
    public function calendar(Request $request)
    {
        $year = max(2000, min(2100, (int) $request->query('year', now()->year)));
        $start = \Carbon\Carbon::create($year, 1, 1);
        $end = $start->copy()->endOfYear();
        $limit = \App\Support\CategoryAccess::limit();
        $names = $this->organizationRepository->categoryNames();
        $holidays = \App\Support\HolidayCalendar::rows($start, $end)
            ->filter(function ($row) use ($limit) {
                return $limit === null || empty($row->categories) || in_array($limit, $row->categories, true);
            })
            ->map(function ($row) use ($names) {
                return [
                    'date' => $row->date,
                    'name' => $row->name,
                    'categories' => $row->categories,
                    'for' => empty($row->categories) ? 'All categories' : collect($row->categories)->map(function ($id) use ($names) {
                        return $names[$id] ?? 'Category';
                    })->sort()->implode(', '),
                ];
            })
            ->values();

        return response()->json([
            'year' => $year,
            'holidays' => $holidays,
            'weekly_off' => \App\Support\WeeklyOff::defaultDays(),
        ]);
    }

    /** Quick Holiday Calendar: saves the clicked dates as holidays, all or none. */
    public function quickStore(QuickHolidayRequest $request)
    {
        $count = $this->attendanceService->createHolidays($request->holidays());

        return $this->saved($request, __('messages.holiday.quick_saved', ['count' => $count]));
    }

    public function update(HolidayRequest $request, Holiday $holiday)
    {
        $this->attendanceService->updateHoliday($holiday, $request->validated());

        return $this->saved($request, __('messages.holiday.updated'));
    }

    public function destroy(Request $request, Holiday $holiday)
    {
        $this->attendanceService->deactivateHoliday($holiday);

        return $this->saved($request, __('messages.holiday.deleted'));
    }

    /** Give the chosen employees their own weekly off day (or back to the company weekly off). */
    public function employeeWeeklyOff(Request $request)
    {
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'exists:employees,id'],
            'weekly_off_day' => ['nullable', 'integer', 'between:0,6'],
        ], [], ['employee_ids' => 'Employees', 'weekly_off_day' => 'Weekly off']);

        $day = $data['weekly_off_day'] ?? null;
        $day = $day === null || $day === '' ? null : (int) $day;
        $this->attendanceService->setEmployeeWeeklyOff($data['employee_ids'], $day);

        return $this->saved($request, __('messages.holiday.weekly_off_saved', [
            'count' => count($data['employee_ids']),
            'day' => $day === null ? \App\Support\WeeklyOff::options()[''] : \App\Support\WeeklyOff::DAYS[$day],
        ]));
    }

    /** The holiday form: a category user's holiday is never a weekly off; "Holiday For" once the column exists. */
    private function formFields(): array
    {
        $limited = \App\Support\CategoryAccess::limited();
        $hasCategory = \App\Support\HolidayCalendar::hasCategory();

        return collect(config('payroll.forms.holiday'))
            ->reject(function ($field) use ($hasCategory) {
                return $field['name'] === 'categories' && ! $hasCategory;
            })
            ->map(function ($field) use ($limited) {
                if ($limited && $field['name'] === 'type') {
                    unset($field['options']['weekly_off']);
                }

                return $field;
            })
            ->values()
            ->all();
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('attendance.holidays', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route('holidays.index')->with('status', $message);
    }

    private function sheetData(): array
    {
        $tableConfig = config('payroll.tables.holidays');
        $tableConfig['columns'] = config('payroll_columns.' . $tableConfig['columns_key'], []);

        return [
            'holidaysTable' => $this->tableRegistry->render('holidays', request()),
            'tableConfig' => $tableConfig,
            'formFields' => $this->formFields(),
            'categoryOptions' => \App\Models\EmployeeCategory::forSelect(),
            'hasHolidayCategory' => \App\Support\HolidayCalendar::hasCategory(),
            // Employees whose weekly off is not the company one, grouped by day.
            'ownWeeklyOff' => $this->attendance->employeesWithOwnWeeklyOff(),
            'companyWeeklyOff' => \App\Support\WeeklyOff::defaultDays(),
            'weeklyOffEmployees' => $this->attendance->workingEmployeesForWeeklyOff(),
        ];
    }
}
