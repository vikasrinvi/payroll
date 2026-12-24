<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Admin /</span> Import Old Data @include('shared.page-help', ['key' => 'imports'])</h4>
    <p class="text-muted mb-0">Upload the old payroll CSV files, check them, then import. Nothing is saved until you click Import now.</p>
    <p class="text-muted small mb-0">Choose only the files you need: one file is enough. For example, EMPRATE_MAST.csv alone brings in the salaries of employees already in the app.</p>
</div>

<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0">1. Choose files</h5>
    </div>
    <div class="card-body">
        @include('shared.form-info', ['class' => 'mb-3', 'items' => [['EMP_MAST.csv', __('field_help.pages.import.emp_mast')], ['DESIGNATION.csv', __('field_help.pages.import.designation')], ['EMPRATE_MAST.csv', __('field_help.pages.import.emprate_mast')], ['DEPARTMENT.csv', __('field_help.pages.import.department')]]])
        <form method="POST" action="{{ route('imports.preview') }}" enctype="multipart/form-data" data-ajax-form class="row g-3">
            @csrf
            <div class="col-md-6 col-xl-3">
                <label class="form-label">EMP_MAST.csv</label>
                <input type="file" name="emp_mast" accept=".csv,text/csv" class="form-control">
                <div class="form-text">Employees</div>
            </div>
            <div class="col-md-6 col-xl-3">
                <label class="form-label">DESIGNATION.csv</label>
                <input type="file" name="designation" accept=".csv,text/csv" class="form-control">
                <div class="form-text">Designations</div>
            </div>
            <div class="col-md-6 col-xl-3">
                <label class="form-label">EMPRATE_MAST.csv</label>
                <input type="file" name="emprate_mast" accept=".csv,text/csv" class="form-control">
                <div class="form-text">Monthly salary (Basic, DA, Special...)</div>
            </div>
            <div class="col-md-6 col-xl-3">
                <label class="form-label">DEPARTMENT.csv</label>
                <input type="file" name="department" accept=".csv,text/csv" class="form-control">
                <div class="form-text">Optional: without it departments are made from the codes</div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary"><i class="ti ti-file-search me-1"></i> Check files</button>
                <span class="text-muted small ms-2">Trial only: nothing is saved.</span>
            </div>
        </form>
    </div>
</div>

@if($result)
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">
                2. Result
                @if($result['commit'])
                    <span class="badge bg-label-success ms-1">Imported</span>
                @else
                    <span class="badge bg-label-warning ms-1">Trial – not saved yet</span>
                @endif
            </h5>
            @if(! $result['commit'] && $result['token'])
                <form method="POST" action="{{ route('imports.commit') }}" data-ajax-form
                      data-confirm-title="{{ __('messages.confirm_titles.import_now') }}"
                      data-confirm="{{ __('messages.imports.confirm') }}"
                      data-confirm-button="{{ __('messages.confirm_buttons.import') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $result['token'] }}">
                    <button type="submit" class="btn btn-success"><i class="ti ti-database-import me-1"></i> Import now</button>
                </form>
            @endif
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-lg-5">
                    <h6>{{ $result['commit'] ? 'Saved' : 'Will be saved' }}</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead><tr><th>What</th><th class="text-end">New</th><th class="text-end">Updated</th></tr></thead>
                            <tbody>
                                @foreach($result['counts'] as $what => $count)
                                    <tr>
                                        <td>{{ ucfirst($what) }}</td>
                                        <td class="text-end">{{ $count['added'] ?? 0 }}</td>
                                        <td class="text-end">{{ $count['updated'] ?? 0 }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <h6 class="mb-0">Things to check ({{ ($result['issue_count'] ?? 0) }})</h6>
                        @if($result['report_name'] && ($result['issue_count'] ?? 0))
                            <a href="{{ route('imports.report', $result['report_name']) }}" class="btn btn-sm btn-label-secondary"><i class="ti ti-download me-1"></i> Row-by-row list (CSV)</a>
                        @endif
                    </div>
                    @if($result['summary'])
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead><tr><th>Column</th><th>What happened</th><th class="text-end">Employees</th></tr></thead>
                                <tbody>
                                    @foreach($result['summary'] as $key => $n)
                                        @php [$column, $note] = array_pad(explode(': ', $key, 2), 2, ''); @endphp
                                        <tr>
                                            <td class="text-nowrap">{{ $column }}</td>
                                            <td>{{ $note }}</td>
                                            <td class="text-end">{{ $n }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-success mb-0">Everything in the files was valid.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif
