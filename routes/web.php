<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DesignationController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\PayrollRunController;
use App\Http\Controllers\PayrollComponentController;
use App\Http\Controllers\PayrollReportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RbacController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SelfServiceController;
use App\Http\Controllers\SalaryMasterController;
use App\Http\Controllers\ServerTableController;
use App\Http\Controllers\StatutoryPayrollRuleController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    // Server-side lists: each table checks its own view permission.
    // Live duplicate check for master codes (Department, Designation, Leave type, Formula rule…).
    Route::get('/code-check', \App\Http\Controllers\CodeCheckController::class)->name('code-check');
    // Background work: status (polled), the user's running work, its file, and a tab that waits for the file.
    Route::get('/tasks', [\App\Http\Controllers\BackgroundTaskController::class, 'mine'])->name('tasks.mine');
    Route::get('/tasks/{task}', [\App\Http\Controllers\BackgroundTaskController::class, 'show'])->name('tasks.show');
    Route::get('/tasks/{task}/file', [\App\Http\Controllers\BackgroundTaskController::class, 'file'])->name('tasks.file');
    Route::get('/tasks/{task}/wait', [\App\Http\Controllers\BackgroundTaskController::class, 'wait'])->name('tasks.wait');
    Route::get('/tables/{table}', [ServerTableController::class, 'rows'])->where('table', '[a-z_]+')->name('tables.rows');
    Route::get('/tables/{table}/export', [ServerTableController::class, 'export'])->where('table', '[a-z_]+')->name('tables.export');
    Route::get('/', [DashboardController::class, 'index'])->middleware('permission:dashboard.view')->name('dashboard');

    Route::prefix('employees')->name('employees.')->group(function () {
        Route::get('/', [EmployeeController::class, 'index'])->middleware('permission:employees.view')->name('index');
        Route::get('/quick', [\App\Http\Controllers\QuickEmployeeController::class, 'index'])->middleware('permission:quick_employee.view')->name('quick');
        Route::post('/quick', [\App\Http\Controllers\QuickEmployeeController::class, 'save'])->middleware('permission:quick_employee.manage')->name('quick.save');
        Route::get('/{employee}/history', [EmployeeController::class, 'history'])->middleware('permission:employees.view')->name('history');
        Route::post('/', [EmployeeController::class, 'store'])->middleware('permission:employees.create')->name('store');
        Route::post('/{employee}/login', [EmployeeController::class, 'createLogin'])->middleware('permission:employees.update')->name('login');
        Route::put('/{employee}', [EmployeeController::class, 'update'])->middleware('permission:employees.update')->name('update');
        Route::delete('/{employee}', [EmployeeController::class, 'destroy'])->middleware('permission:employees.delete')->name('destroy');
        Route::post('/bulk-delete', [EmployeeController::class, 'bulkDestroy'])->middleware('permission:employees.delete')->name('bulk-delete');
    });

    Route::prefix('grades')->name('grades.')->group(function () {
        Route::get('/', [\App\Http\Controllers\GradeController::class, 'index'])->middleware('permission:organization.view')->name('index');
        Route::post('/', [\App\Http\Controllers\GradeController::class, 'store'])->middleware('permission:organization.manage')->name('store');
        Route::put('/{grade}', [\App\Http\Controllers\GradeController::class, 'update'])->middleware('permission:organization.manage')->name('update');
        Route::delete('/{grade}', [\App\Http\Controllers\GradeController::class, 'destroy'])->middleware('permission:organization.manage')->name('destroy');
    });

    Route::prefix('employee-categories')->name('employee-categories.')->group(function () {
        Route::get('/', [\App\Http\Controllers\EmployeeCategoryController::class, 'index'])->middleware('permission:organization.view')->name('index');
        Route::post('/', [\App\Http\Controllers\EmployeeCategoryController::class, 'store'])->middleware('permission:organization.manage')->name('store');
        Route::put('/{category}', [\App\Http\Controllers\EmployeeCategoryController::class, 'update'])->middleware('permission:organization.manage')->name('update');
        Route::delete('/{category}', [\App\Http\Controllers\EmployeeCategoryController::class, 'destroy'])->middleware('permission:organization.manage')->name('destroy');
    });

    Route::prefix('departments')->name('departments.')->group(function () {
        Route::get('/', [DepartmentController::class, 'index'])->middleware('permission:organization.view')->name('index');
        Route::post('/', [DepartmentController::class, 'store'])->middleware('permission:organization.manage')->name('store');
        Route::put('/{department}', [DepartmentController::class, 'update'])->middleware('permission:organization.manage')->name('update');
        Route::delete('/{department}', [DepartmentController::class, 'destroy'])->middleware('permission:organization.manage')->name('destroy');
    });

    Route::prefix('salary-master')->name('salary-master.')->group(function () {
        Route::get('/', [SalaryMasterController::class, 'index'])->middleware('permission:salary_master.view')->name('index');
        Route::get('/table', [SalaryMasterController::class, 'table'])->middleware('permission:salary_master.view')->name('table');
        Route::get('/quick', [\App\Http\Controllers\QuickSalaryController::class, 'index'])->middleware('permission:quick_salary.view')->name('quick');
        Route::post('/quick', [\App\Http\Controllers\QuickSalaryController::class, 'save'])->middleware('permission:quick_salary.manage')->name('quick.save');
        Route::get('/employees/{employee}/latest', [SalaryMasterController::class, 'latestSalary'])->middleware('permission:salary_master.view')->name('latest');
        Route::get('/employees/{employee}/history', [SalaryMasterController::class, 'history'])->middleware('permission:salary_master.view')->name('history');
        Route::post('/', [SalaryMasterController::class, 'store'])->middleware('permission:salary_master.manage')->name('store');
        Route::put('/rates/{salaryRate}', [SalaryMasterController::class, 'updateRate'])->middleware('permission:salary_master.manage')->name('rates.update');
        Route::delete('/rates/{salaryRate}', [SalaryMasterController::class, 'destroyRate'])->middleware('permission:salary_master.manage')->name('rates.destroy');
        Route::post('/heads', [\App\Http\Controllers\SalaryHeadController::class, 'store'])->middleware('permission:salary_heads.manage')->name('heads.store');
        Route::put('/heads/{salaryHead}', [\App\Http\Controllers\SalaryHeadController::class, 'update'])->middleware('permission:salary_heads.manage')->name('heads.update');
        Route::delete('/heads/{salaryHead}', [\App\Http\Controllers\SalaryHeadController::class, 'destroy'])->middleware('permission:salary_heads.manage')->name('heads.destroy');
    });

    Route::prefix('designations')->name('designations.')->group(function () {
        Route::get('/', [DesignationController::class, 'index'])->middleware('permission:organization.view')->name('index');
        Route::post('/', [DesignationController::class, 'store'])->middleware('permission:organization.manage')->name('store');
        Route::put('/{designation}', [DesignationController::class, 'update'])->middleware('permission:organization.manage')->name('update');
        Route::delete('/{designation}', [DesignationController::class, 'destroy'])->middleware('permission:organization.manage')->name('destroy');
    });

    Route::prefix('holidays')->name('holidays.')->group(function () {
        Route::get('/', [HolidayController::class, 'index'])->middleware('permission:attendance.view')->name('index');
        Route::post('/', [HolidayController::class, 'store'])->middleware('permission:attendance.manage')->name('store');
        Route::put('/{holiday}', [HolidayController::class, 'update'])->middleware('permission:attendance.manage')->name('update');
        Route::get('/calendar', [HolidayController::class, 'calendar'])->middleware('permission:attendance.view')->name('calendar');
        Route::post('/quick', [HolidayController::class, 'quickStore'])->middleware('permission:attendance.manage')->name('quick');
        Route::post('/employee-weekly-off', [HolidayController::class, 'employeeWeeklyOff'])->middleware('permission:attendance.manage')->name('employee-weekly-off');
        Route::delete('/{holiday}', [HolidayController::class, 'destroy'])->middleware('permission:attendance.manage')->name('destroy');
    });

    Route::prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->middleware('permission:attendance.view')->name('index');
        Route::get('/quick', [\App\Http\Controllers\QuickAttendanceController::class, 'index'])->middleware('permission:quick_attendance.view')->name('quick');
        Route::post('/quick', [\App\Http\Controllers\QuickAttendanceController::class, 'save'])->middleware('permission:quick_attendance.manage')->name('quick.save');
        Route::post('/bulk', [AttendanceController::class, 'bulkSave'])->middleware('permission:attendance.manage')->name('bulk');
        Route::post('/revert-month', [AttendanceController::class, 'revertMonth'])->middleware('permission:attendance.manage')->name('revert-month');
        Route::post('/', [AttendanceController::class, 'store'])->middleware('permission:attendance.manage')->name('store');
        Route::put('/{attendance}', [AttendanceController::class, 'update'])->middleware('permission:attendance.manage')->name('update');
        Route::delete('/{attendance}', [AttendanceController::class, 'destroy'])->middleware('permission:attendance.manage')->name('destroy');
    });

    Route::prefix('leaves')->name('leaves.')->group(function () {
        Route::get('/', [LeaveController::class, 'index'])->middleware('permission:leaves.view')->name('index');
        Route::get('/apply', [LeaveController::class, 'apply'])->middleware('permission:leaves.view')->name('apply');
        Route::get('/applied', [LeaveController::class, 'applied'])->middleware('permission:leaves.view')->name('applied');
        Route::get('/extra', [LeaveController::class, 'extra'])->middleware('permission:leaves.view')->name('extra');
        Route::post('/extra', [LeaveController::class, 'storeExtra'])->middleware('permission:leaves.manage')->name('extra.store');
        Route::delete('/extra/{leaveAdjustment}', [LeaveController::class, 'destroyExtra'])->middleware('permission:leaves.manage')->name('extra.destroy');
        Route::post('/types', [LeaveController::class, 'storeType'])->middleware('permission:leaves.manage')->name('types.store');
        Route::put('/types/{leaveType}', [LeaveController::class, 'updateType'])->middleware('permission:leaves.manage')->name('types.update');
        Route::delete('/types/{leaveType}', [LeaveController::class, 'destroyType'])->middleware('permission:leaves.manage')->name('types.destroy');
        Route::post('/requests', [LeaveController::class, 'storeRequest'])->middleware('permission:leaves.manage')->name('requests.store');
        Route::put('/requests/{leaveRequest}/status', [LeaveController::class, 'updateRequestStatus'])->middleware('permission:leaves.manage')->name('requests.status');
        Route::put('/requests/{leaveRequest}', [LeaveController::class, 'updateRequest'])->middleware('permission:leaves.manage')->name('requests.update');
        Route::delete('/requests/{leaveRequest}', [LeaveController::class, 'destroyRequest'])->middleware('permission:leaves.manage')->name('requests.destroy');
    });

    Route::prefix('payroll')->name('payroll.')->group(function () {
        Route::get('/', [PayrollRunController::class, 'index'])->middleware('permission:payroll.view')->name('index');
        Route::get('/runs/{payrollRun}', [PayrollRunController::class, 'showRun'])->middleware('permission:payroll.view')->name('runs.show');
        Route::get('/runs/{payrollRun}/download', [PayrollRunController::class, 'downloadRun'])->middleware('permission:payroll.view')->name('runs.download');
        Route::get('/runs/{payrollRun}/bank-file', [PayrollRunController::class, 'bankFile'])->middleware('permission:payroll.view')->name('runs.bank-file');
        Route::get('/runs/{payrollRun}/ecr', [PayrollRunController::class, 'ecrFile'])->middleware('permission:payroll.view')->name('runs.ecr');
        Route::get('/payslips', [\App\Http\Controllers\PayslipController::class, 'index'])->middleware('permission:payslips.view')->name('payslips.index');
        Route::get('/payslips/print', [\App\Http\Controllers\PayslipController::class, 'print'])->middleware('permission:payslips.print')->name('payslips.print');
        Route::get('/employees/{payrollEmployee}/payslip-download', [PayrollRunController::class, 'downloadPayslip'])->name('employees.payslip.download');
        Route::post('/calculate', [PayrollRunController::class, 'calculate'])->middleware('permission:payroll.calculate')->name('calculate');
        Route::put('/employees/{payrollEmployee}/settle', [PayrollRunController::class, 'settleEmployee'])->middleware('permission:payroll.calculate')->name('employees.settle');
        // Untransfer (once): own email + password checked first (5 tries a minute), then the confirm popup.
        Route::post('/employees/{payrollEmployee}/untransfer/verify', [PayrollRunController::class, 'verifyUntransfer'])->middleware(['permission:payroll.untransfer', 'throttle:5,1'])->name('employees.untransfer.verify');
        Route::put('/employees/{payrollEmployee}/untransfer', [PayrollRunController::class, 'untransfer'])->middleware('permission:payroll.untransfer')->name('employees.untransfer');
        // Untransfer All of a month: the same login check, then the confirm popup.
        Route::post('/untransfer-all/verify', [PayrollRunController::class, 'verifyUntransferAll'])->middleware(['permission:payroll.untransfer', 'throttle:5,1'])->name('untransfer-all.verify');
        Route::put('/untransfer-all', [PayrollRunController::class, 'untransferAll'])->middleware('permission:payroll.untransfer')->name('untransfer-all');
        Route::put('/employees/{payrollEmployee}/recalculate', [PayrollRunController::class, 'recalculateEmployee'])->middleware('permission:payroll.calculate')->name('employees.recalculate');
        Route::post('/employees/{employee}/generate', [PayrollRunController::class, 'generateEmployee'])->middleware('permission:payroll.calculate')->name('employees.generate');
        Route::put('/employees/{payrollEmployee}/adjust', [PayrollRunController::class, 'adjustEmployee'])->middleware('permission:payroll.calculate')->name('employees.adjust');
        // Arrears / Incentive and Extra Deduction of many salaries in one sheet (its own permissions).
        Route::get('/quick-adjust', [\App\Http\Controllers\QuickAdjustmentController::class, 'index'])->middleware('permission:quick_adjust.view')->name('quick-adjust');
        Route::post('/quick-adjust', [\App\Http\Controllers\QuickAdjustmentController::class, 'save'])->middleware('permission:quick_adjust.manage')->name('quick-adjust.save');
        Route::put('/release-all', [PayrollRunController::class, 'releaseAll'])->middleware('permission:payroll.calculate')->name('release-all');
        // Transferred salary paid too much / too little: settled in a later month.
        Route::get('/employees/{payrollEmployee}/correction', [PayrollRunController::class, 'correctionDifference'])->middleware('permission:payroll.calculate')->name('employees.correction');
        Route::put('/employees/{payrollEmployee}/correction', [PayrollRunController::class, 'storeCorrection'])->middleware('permission:payroll.calculate')->name('employees.correction.store');
        Route::delete('/corrections/{salaryAdjustment}', [PayrollRunController::class, 'destroyCorrection'])->middleware('permission:payroll.calculate')->name('corrections.destroy');
    });

    Route::prefix('payroll-reports')->name('payroll-reports.')->group(function () {
        Route::get('/', [PayrollReportController::class, 'index'])->middleware('permission:payroll_reports.view')->name('index');
        // SQL Query: read-only (SELECT…), its own permission; POST only to carry the query text.
        Route::get('/sql', [\App\Http\Controllers\SqlQueryController::class, 'index'])->middleware('permission:payroll_reports.sql')->name('sql');
        Route::post('/sql', [\App\Http\Controllers\SqlQueryController::class, 'run'])->middleware(['permission:payroll_reports.sql', 'throttle:sql-query'])->name('sql.run');
        Route::post('/sql/csv', [\App\Http\Controllers\SqlQueryController::class, 'csv'])->middleware(['permission:payroll_reports.sql', 'throttle:sql-csv'])->name('sql.csv');
        Route::get('/preview', [PayrollReportController::class, 'preview'])->middleware('permission:payroll_reports.view')->name('preview');
        Route::get('/export', [PayrollReportController::class, 'export'])->middleware('permission:payroll_reports.view')->name('export');
        Route::post('/templates', [PayrollReportController::class, 'storeTemplate'])->middleware('permission:payroll_reports.view')->name('templates.store');
        Route::delete('/templates/{template}', [PayrollReportController::class, 'destroyTemplate'])->middleware('permission:payroll_reports.view')->name('templates.destroy');
    });

    Route::prefix('settlements')->name('settlements.')->group(function () {
        Route::get('/', [\App\Http\Controllers\FinalSettlementController::class, 'index'])->middleware('permission:settlements.view')->name('index');
        Route::get('/{employee}', [\App\Http\Controllers\FinalSettlementController::class, 'show'])->middleware('permission:settlements.view')->name('show');
        Route::get('/{employee}/download', [\App\Http\Controllers\FinalSettlementController::class, 'download'])->middleware('permission:settlements.view')->name('download');
        Route::post('/{employee}', [\App\Http\Controllers\FinalSettlementController::class, 'save'])->middleware('permission:settlements.manage')->name('save');
        Route::put('/{employee}/settle', [\App\Http\Controllers\FinalSettlementController::class, 'settle'])->middleware('permission:settlements.manage')->name('settle');
        Route::delete('/{employee}', [\App\Http\Controllers\FinalSettlementController::class, 'destroy'])->middleware('permission:settlements.manage')->name('destroy');
    });
    Route::prefix('loans')->name('loans.')->group(function () {
        Route::get('/', [\App\Http\Controllers\EmployeeLoanController::class, 'index'])->middleware('permission:loans.view')->name('index');
        Route::post('/', [\App\Http\Controllers\EmployeeLoanController::class, 'store'])->middleware('permission:loans.manage')->name('store');
        Route::put('/{loan}', [\App\Http\Controllers\EmployeeLoanController::class, 'update'])->middleware('permission:loans.manage')->name('update');
        Route::delete('/{loan}', [\App\Http\Controllers\EmployeeLoanController::class, 'destroy'])->middleware('permission:loans.manage')->name('destroy');
    });
    Route::prefix('payroll-rules')->name('payroll-rules.')->group(function () {
        Route::get('/', [StatutoryPayrollRuleController::class, 'index'])->middleware('permission:payroll_rules.view')->name('index');
        Route::post('/', [StatutoryPayrollRuleController::class, 'store'])->middleware('permission:payroll_rules.manage')->name('store');
        Route::put('/{statutoryRule}', [StatutoryPayrollRuleController::class, 'update'])->middleware('permission:payroll_rules.manage')->name('update');
        Route::put('/{statutoryRule}/activate', [StatutoryPayrollRuleController::class, 'activate'])->middleware('permission:payroll_rules.manage')->name('activate');
        Route::delete('/{statutoryRule}', [StatutoryPayrollRuleController::class, 'destroy'])->middleware('permission:payroll_rules.manage')->name('destroy');
        // Wage basis master (also the "+" next to Wage Basis in the rule form).
        Route::post('/wage-bases', [\App\Http\Controllers\WageBasisController::class, 'store'])->middleware('permission:payroll_rules.manage')->name('wage-bases.store');
        Route::put('/wage-bases/{wageBasis}', [\App\Http\Controllers\WageBasisController::class, 'update'])->middleware('permission:payroll_rules.manage')->name('wage-bases.update');
        Route::delete('/wage-bases/{wageBasis}', [\App\Http\Controllers\WageBasisController::class, 'destroy'])->middleware('permission:payroll_rules.manage')->name('wage-bases.destroy');
        Route::post('/leave-pay', [\App\Http\Controllers\LeavePayRuleController::class, 'store'])->middleware('permission:payroll_rules.manage')->name('leave-pay.store');
        Route::put('/leave-pay/{leavePayRule}', [\App\Http\Controllers\LeavePayRuleController::class, 'update'])->middleware('permission:payroll_rules.manage')->name('leave-pay.update');
        Route::delete('/leave-pay/{leavePayRule}', [\App\Http\Controllers\LeavePayRuleController::class, 'destroy'])->middleware('permission:payroll_rules.manage')->name('leave-pay.destroy');
        Route::post('/professional-tax', [\App\Http\Controllers\ProfessionalTaxSlabController::class, 'store'])->middleware('permission:payroll_rules.manage')->name('professional-tax.store');
        Route::put('/professional-tax/{professionalTaxSlab}', [\App\Http\Controllers\ProfessionalTaxSlabController::class, 'update'])->middleware('permission:payroll_rules.manage')->name('professional-tax.update');
        Route::delete('/professional-tax/{professionalTaxSlab}', [\App\Http\Controllers\ProfessionalTaxSlabController::class, 'destroy'])->middleware('permission:payroll_rules.manage')->name('professional-tax.destroy');
    });

    Route::prefix('payroll-components')->name('payroll-components.')->group(function () {
        Route::get('/', [PayrollComponentController::class, 'index'])->middleware('permission:payroll_components.view')->name('index');
        Route::get('/formula-preview', [PayrollComponentController::class, 'preview'])->middleware('permission:payroll_components.view')->name('formula-preview');
        // Salary treatment master (also the "+" next to Salary Treatment in the rule form).
        Route::post('/salary-treatments', [\App\Http\Controllers\SalaryTreatmentController::class, 'store'])->middleware('permission:payroll_components.manage')->name('salary-treatments.store');
        Route::put('/salary-treatments/{salaryTreatment}', [\App\Http\Controllers\SalaryTreatmentController::class, 'update'])->middleware('permission:payroll_components.manage')->name('salary-treatments.update');
        Route::delete('/salary-treatments/{salaryTreatment}', [\App\Http\Controllers\SalaryTreatmentController::class, 'destroy'])->middleware('permission:payroll_components.manage')->name('salary-treatments.destroy');
        Route::post('/', [PayrollComponentController::class, 'store'])->middleware('permission:payroll_components.manage')->name('store');
        Route::put('/{payrollComponent}', [PayrollComponentController::class, 'update'])->middleware('permission:payroll_components.manage')->name('update');
        Route::put('/{payrollComponent}/activate', [PayrollComponentController::class, 'activate'])->middleware('permission:payroll_components.manage')->name('activate');
        Route::delete('/{payrollComponent}', [PayrollComponentController::class, 'destroy'])->middleware('permission:payroll_components.manage')->name('destroy');
    });

    Route::prefix('my-attendance')->name('self-service.')->group(function () {
        Route::get('/', [SelfServiceController::class, 'index'])->middleware('permission:self_service.view')->name('index');
        Route::post('/today', [SelfServiceController::class, 'logToday'])->middleware('permission:self_service.view')->name('today.store');
        Route::post('/leaves', [SelfServiceController::class, 'applyLeave'])->middleware('permission:self_service.leave_apply')->name('leaves.store');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->middleware('permission:profile.update')->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->middleware('permission:profile.update')->name('profile.update');

    Route::prefix('imports')->name('imports.')->middleware('permission:imports.manage')->group(function () {
        Route::get('/', [\App\Http\Controllers\ImportController::class, 'index'])->name('index');
        Route::post('/preview', [\App\Http\Controllers\ImportController::class, 'preview'])->name('preview');
        Route::post('/commit', [\App\Http\Controllers\ImportController::class, 'commit'])->name('commit');
        Route::get('/report/{file}', [\App\Http\Controllers\ImportController::class, 'report'])->name('report');
    });

    Route::get('/activity-log', [\App\Http\Controllers\ActivityLogController::class, 'index'])->middleware('permission:activity_log.view')->name('activity-log.index');
    Route::get('/about', [\App\Http\Controllers\AboutController::class, 'index'])->name('about');
    // Everyone may set their own look here; the company part needs settings.view / settings.update.
    Route::get('/settings', [SettingsController::class, 'edit'])->middleware('permission:settings.view|profile.update')->name('settings.edit');
    Route::put('/settings/look', [SettingsController::class, 'updateLook'])->middleware('permission:settings.update|profile.update')->name('settings.look.update');
    Route::delete('/settings/look', [SettingsController::class, 'resetLook'])->middleware('permission:settings.update|profile.update')->name('settings.look.reset');
    Route::put('/settings', [SettingsController::class, 'update'])->middleware('permission:settings.update')->name('settings.update');
    Route::delete('/settings', [SettingsController::class, 'reset'])->middleware('permission:settings.update')->name('settings.reset');

    Route::get('/rbac', [RbacController::class, 'index'])->middleware('permission:rbac.view')->name('rbac.index');
    Route::post('/rbac/roles', [RbacController::class, 'storeRole'])->middleware('permission:rbac.manage')->name('rbac.roles.store');
    Route::put('/rbac/roles/{role}', [RbacController::class, 'updateRole'])->middleware('permission:rbac.manage')->name('rbac.roles.update');
    Route::delete('/rbac/roles/{role}', [RbacController::class, 'destroyRole'])->middleware('permission:rbac.manage')->name('rbac.roles.destroy');
    Route::put('/rbac/roles/{role}/employee-login', [RbacController::class, 'updateExplicit'])->middleware('permission:rbac.manage')->name('rbac.roles.explicit');
    Route::put('/rbac/users/{user}/roles', [RbacController::class, 'updateUserRoles'])->middleware('permission:users.manage_roles')->name('rbac.users.roles.update');

    Route::get('/users', [UserManagementController::class, 'index'])->middleware('permission:users.view')->name('users.index');
    Route::put('/users/{user}/roles', [UserManagementController::class, 'updateRoles'])->middleware('permission:users.manage_roles')->name('users.roles.update');
    Route::post('/users', [UserManagementController::class, 'store'])->middleware('permission:users.manage')->name('users.store');
    Route::put('/users/{user}', [UserManagementController::class, 'update'])->middleware('permission:users.manage')->name('users.update');
    Route::delete('/users/{user}', [UserManagementController::class, 'destroy'])->middleware('permission:users.manage')->name('users.destroy');
});
