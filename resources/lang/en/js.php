<?php

/*
 * Messages used by the browser scripts. Sent to the page as window.PayrollMessages
 * (see layouts/app.blade.php). :placeholders are filled in by the script.
 */
return [
    // Generic AJAX handling (payroll-ajax.js)
    'page_load_failed' => 'Page load failed.',
    'saved' => 'Saved successfully.',
    'request_failed' => 'Request failed.',
    'check_form' => 'Please check the form and try again.',
    'no_permission' => 'You do not have permission for this action.',
    'record_missing' => 'This record no longer exists. Please refresh the page.',
    'something_wrong' => 'Something went wrong. Please try again.',
    'payslip_not_found' => 'Payslip not found for print.',
    'allow_popups' => 'Please allow popups to print payslip.',
    'print_window_print' => 'Print',
    'print_window_close' => 'Close',

    // Server-side lists (server-table.js)
    'table_load_failed' => 'Could not load the list. Please refresh the page.',

    // Salary Master (employee-sheet.js)
    'salaries_load_failed' => 'Could not load salaries. Please refresh the page.',
    'employee_salary_load_failed' => 'Could not load this employee\'s salary.',
    'salary_current' => 'Current salary of <strong>:name</strong> is <strong>:amount</strong> from :date. It is filled below — change only the heads that change and give each its <strong>Effective From</strong> (or one date above for all of them).',
    'salary_first' => '<strong>:name</strong> has no salary yet. Effective From is set to the joining date (:date).',
    'add_salary_title' => 'Add Salary',
    'salary_from_all' => '(all heads)',
    'salary_from_first' => '(needed: first salary)',
    'salary_from_optional' => '(for heads without a date)',
    'edit_record_title' => 'Edit Record',

    // Employee form
    'code_from_member' => 'Taken from the last 4 digits of the PF Member ID.',
    'member_needs_digits' => 'PF Member ID must end with 4 digits to create the code.',

    // Report builder (report-builder.js)
    'report_status_default' => 'Default (:status)',
    'report_no_grouping' => 'No grouping',
    'report_value_yes_no' => 'yes / no',
    'report_value_number' => 'number',
    'report_value_text' => 'value',
    'report_formula_insert' => 'Insert column…',
    'report_formula_unnamed' => 'New column',
    'report_move_left' => 'Move left',
    'report_move_right' => 'Move right',
    'report_failed' => 'The report could not be prepared. Please check the options and try again.',
    'report_preparing' => 'Preparing :format…',
    'report_export_failed' => ':format could not be created. Please try again.',
    'report_downloaded' => ':format downloaded: :file',
    'report_delete_confirm' => 'Delete saved report ":name"?',
    'report_delete_failed' => 'Could not delete.',
    'report_save_failed' => 'Could not save.',
    'report_filters_reset' => 'Filters reset. Showing the usual columns for this report.',
    'report_link_copied' => 'Link copied. It opens this exact report as a PDF (for anyone with report access).',
    'report_copy_prompt' => 'Copy this link:',

    // Quick attendance (quick-attendance.js)
    'leave_left' => 'left :days',
    // Quick Attendance: why a box can't take more days.
    'qa_no_days_left' => 'No days left: Absent (:absent) already uses the :days days of the month. Lower Absent first.',
    'qa_days_left' => 'Only :max day(s) left of the :days days (after Absent and other leave).',
    'qa_balance_left' => 'Only :max :code left in the balance.',
    'qa_total_left' => 'Only :max left of EL, CL and ML together.',
    'qa_from_other' => ':days from :code',
    'qa_absent_max' => 'Absent + leave (:leave) can\'t be more than the :days days of the month: at most :max absent.',
    'showing_employees' => 'Showing :shown of :total employees',

    // Confirmation popups (SweetAlert, payrollConfirm in payroll-ajax.js)
    'confirm_title' => 'Are you sure?',
    'confirm_yes' => 'Yes, continue',
    'confirm_cancel' => 'Cancel',
    'confirm_irreversible' => 'This cannot be undone.',
    'report_delete_title' => 'Delete saved report?',
    'report_copy_title' => 'Copy this link',
    'close' => 'Close',

    // Live form checks (form-validation.js). :field is the field's label.
    'v_required' => ':field is required.',
    'v_email' => 'Enter a valid email address, like name@company.com.',
    'v_number' => ':field must be a number.',
    'v_min' => ':field cannot be less than :min.',
    'v_max' => ':field cannot be more than :max.',
    'v_maxlength' => ':field can have at most :max characters.',
    'v_minlength' => ':field needs at least :min characters.',
    'v_date' => ':field must be a valid date.',
    'v_after' => ':field cannot be before :other.',
    'v_same' => ':field does not match :other.',
    'v_fix_fields' => 'Please fill the :count required field(s).',
];
