@php
    // Ready queries to start from (all read-only); clicking one puts it in the box.
    $examples = [
        'PF cut last month' => "SELECT e.serial_no, e.employee_code, e.name, pi.amount AS employee_pf\nFROM payroll_items pi\nJOIN payroll_employees pe ON pe.id = pi.payroll_employee_id AND pe.deleted_at IS NULL\nJOIN payroll_runs r ON r.id = pe.payroll_run_id AND r.deleted_at IS NULL\nJOIN payroll_periods p ON p.id = r.payroll_period_id\nJOIN employees e ON e.id = pe.employee_id\nWHERE pi.component_name = 'Employee PF' AND pi.deleted_at IS NULL AND p.period_key = '" . now()->subMonthNoOverflow()->format('Y-m') . "'\nORDER BY e.serial_no IS NULL, e.serial_no, e.employee_code",
        'Employees per bank' => "SELECT COALESCE(bank_name, '(no bank)') AS bank, COUNT(*) AS employees\nFROM employees\nWHERE deleted_at IS NULL\nGROUP BY bank_name\nORDER BY employees DESC",
        'Employees per category' => "SELECT COALESCE(c.name, '(no category)') AS category, COUNT(*) AS employees\nFROM employees e\nLEFT JOIN employee_categories c ON c.id = e.employee_category_id\nWHERE e.deleted_at IS NULL\nGROUP BY c.name\nORDER BY employees DESC",
        'Salary rows of a month' => "SELECT e.employee_code, e.name, pe.gross_pay, pe.total_deductions, pe.net_pay, pe.status\nFROM payroll_employees pe\nJOIN payroll_runs r ON r.id = pe.payroll_run_id AND r.deleted_at IS NULL\nJOIN payroll_periods p ON p.id = r.payroll_period_id\nJOIN employees e ON e.id = pe.employee_id\nWHERE pe.deleted_at IS NULL AND p.period_key = '" . now()->subMonthNoOverflow()->format('Y-m') . "'\nORDER BY e.serial_no IS NULL, e.serial_no, e.employee_code",
    ];
@endphp
<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><a href="{{ route('payroll-reports.index') }}" data-ajax-link class="text-muted fw-light">Reports</a> <span class="text-muted fw-light">/</span> SQL Query @include('shared.page-help', ['key' => 'sql_query'])</h4>
        <p class="text-muted mb-0">Write a query to <strong>read</strong> data (SELECT). Nothing can be added, changed or deleted from here: the database refuses it. Rows are shown {{ number_format($maxRows) }} at a time (Load next for the rest) and <strong>Download all</strong> gives every row; every query is kept in the Activity Log.</p>
    </div>
</div>

<div class="row g-4" data-sql-query data-run-url="{{ route('payroll-reports.sql.run') }}">
    <div class="col-12 col-xl-9">
        <div class="card mb-4">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <label class="form-label mb-0" for="sqlQueryText">Query</label>
                    <div class="dropdown">
                        <button type="button" class="btn btn-sm btn-label-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti ti-bulb me-1"></i> Examples</button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            @foreach($examples as $label => $example)
                                <li><button type="button" class="dropdown-item" data-sql-example="{{ $example }}">{{ $label }}</button></li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                <textarea id="sqlQueryText" class="form-control sql-query-text" rows="9" spellcheck="false" autocomplete="off" placeholder="SELECT employee_code, name FROM employees WHERE deleted_at IS NULL ORDER BY serial_no" data-sql-text></textarea>
                <div class="invalid-feedback d-block" data-sql-error></div>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                    <button type="button" class="btn btn-primary" data-sql-run><i class="ti ti-player-play me-1"></i> Run</button>
                    <span class="text-muted small">Ctrl + Enter runs the query.</span>
                    <span class="ms-auto small text-muted" data-sql-info></span>
                    <button type="button" class="btn btn-sm btn-label-success d-none" data-sql-csv title="Every row of the query, however many"><i class="ti ti-download me-1"></i> Download all (CSV)</button>
                </div>
            </div>
        </div>
        <div class="card d-none" data-sql-result>
            <div class="table-responsive table-fixed-height">
                <table class="table table-sm table-hover mb-0 sql-query-table">
                    <thead data-sql-head></thead>
                    <tbody data-sql-body></tbody>
                </table>
            </div>
            {{-- More rows than shown: the next 1,000 are added below each time. --}}
            <div class="card-footer text-center d-none" data-sql-more>
                <button type="button" class="btn btn-sm btn-label-primary" data-sql-next><i class="ti ti-chevrons-down me-1"></i> Load next {{ number_format($maxRows) }} rows</button>
            </div>
        </div>
        <form method="POST" action="{{ route('payroll-reports.sql.csv') }}" class="d-none" data-sql-csv-form>
            @csrf
            <input type="hidden" name="sql" value="">
        </form>
    </div>

    {{-- Tables that can be read here and their columns; a click puts the name in the query. --}}
    <div class="col-12 col-xl-3">
        <div class="card">
            <div class="card-header pb-2">
                <h6 class="mb-2">Tables</h6>
                <input type="search" class="form-control form-control-sm" placeholder="Find a table or column" data-sql-schema-search autocomplete="off">
            </div>
            <div class="card-body pt-0 sql-query-schema">
                @foreach($schema as $table => $columns)
                    <details data-sql-table="{{ $table }}" data-sql-columns="{{ implode(' ', array_column($columns, 'name')) }}">
                        <summary><button type="button" class="btn btn-link btn-sm p-0" data-sql-insert="{{ $table }}" title="Put the table name in the query">{{ $table }}</button></summary>
                        <ul class="list-unstyled ms-3 mb-2 small">
                            @foreach($columns as $column)
                                <li><button type="button" class="btn btn-link btn-sm p-0 text-body" data-sql-insert="{{ $column['name'] }}">{{ $column['name'] }}</button> <span class="text-muted">{{ $column['type'] }}</span></li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </div>
        </div>
    </div>
</div>
