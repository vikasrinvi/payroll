<?php

/* Report builder messages and the plain-language filter summary. */
return [
    'saved' => 'Report ":name" saved. Find it under "Saved reports".',
    'deleted' => 'Saved report deleted.',
    'name_required' => 'Give this report a name to save it.',
    'delete_forbidden' => 'Only the person who saved this report or an admin can delete it.',
    'saved_report_by' => 'Saved report by :name',
    'someone' => 'someone',

    'summary' => [
        'month_range' => ':label: :period',
        'upto_month' => ':label: :month',
        'year' => 'Year: :year',
        'date_range' => ':label: :from – :to',
        'as_on' => 'As on :date',
        'department' => 'Department: :names',
        'category' => 'Employee Category: :names',
        'employee' => 'Employee: :names',
        'more' => ':names +:count more',
        'employees_working' => 'Working employees',
        'employees_separated' => 'Separated employees',
        'salary_status_draft' => 'Draft salaries',
        'salary_status_transferred' => 'Transferred salaries',
        'salary_state_set' => 'Salary set',
        'salary_state_missing' => 'Salary not set',
        'flag_yes' => ':flag: Yes',
        'flag_no' => ':flag: No',
        'leave_status' => 'Leave: :status',
        'leave_type' => 'Leave type: :names',
        'match_any' => '(any condition)',
        'match_all' => '(all conditions)',
        'search' => 'Search: ":text"',
        'summary_by' => 'Summary by :column',
        'grouped_by' => 'Grouped by :column',
        'blank' => '(blank)',
        'group' => ':column: :value',
        'subtotal' => 'Total for :value',
        'formula' => ':name = :formula',
    ],

    // Columns made with a formula (Which columns? → Add formula column).
    'formula' => [
        'section' => 'Your formula columns',
        'default_name' => 'Formula :number',
        'skipped' => 'Column ":name" is not shown: :error',
        'unknown' => 'there is no column [:name] in this report. Pick the name from "Insert column".',
        'name_bracket' => 'a column name has no closing "]".',
        'bracket' => 'a "(" has no closing ")".',
        'incomplete' => 'the formula ends too early. Something is missing after the last + - * or /.',
        'unexpected' => '":text" cannot be read here. Use column names in [ ], numbers, + - * / ( ) and %.',
        'name_taken' => 'the report already has a column with this name. Give it another name.',
    ],

    // Reports → SQL Query (read-only).
    'sql' => [
        'empty' => 'Type a query first.',
        'too_long' => 'The query is too long (at most :max characters).',
        'no_comments' => 'Comments (/* */, -- or #) are not allowed in the query.',
        'one_statement' => 'Only one query at a time (no ";" in the middle).',
        'only_read' => 'Only queries that read data can run here: SELECT, WITH, EXPLAIN, DESCRIBE or SHOW TABLES / COLUMNS / INDEX.',
        'blocked_word' => '":word" is not allowed here: this box only reads data, it never adds, changes or deletes anything.',
        'blocked_table' => 'The table ":table" holds logins or system data and cannot be read here.',
        'failed' => 'The query did not run: :error',
    ],
];
