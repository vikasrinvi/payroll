<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">System /</span> Settings @include('shared.page-help', ['key' => 'settings'])</h4>
    @if($settingsCategory)
        <p class="text-muted mb-0">These settings are for <strong>{{ $settingsCategory }}</strong> only: what you save here is seen by {{ $settingsCategory }} users, everyone else keeps the company settings. Your look (theme, colours, font) is yours alone.</p>
    @else
        <p class="text-muted mb-0">Company settings are the same for everyone. Your look (theme, colours, font) is yours: changing it does not change it for other users.</p>
    @endif
</div>

@if($canViewCompany)
<div class="card mb-4">
    <div class="card-header">
        @if($settingsCategory)
            <h5 class="mb-0">{{ $settingsCategory }} settings</h5>
            <div class="text-muted small">For {{ $settingsCategory }} users only: name, logo, report company and the Comp Off switch. Left as they are, the company settings apply.</div>
        @else
            <h5 class="mb-0">Company settings</h5>
            <div class="text-muted small">Same for every user: name, logo, report company and the Comp Off switch.</div>
        @endif
    </div>
    <div class="card-body">
        @include('shared.form-info', ['class' => 'mb-3', 'items' => [['Application Name', __('field_help.pages.settings.app_name')], ['Company name on reports', __('field_help.pages.settings.company')], ['Unit / address on reports', __('field_help.pages.settings.address')], ['Logo', __('field_help.pages.settings.logo')]]])
                <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" data-ajax-form class="row g-3">
            @csrf
            @method('PUT')
            <div class="col-md-6">
                <label class="form-label">Application Name</label>
                <input name="app_name" class="form-control" value="{{ $settings['app_name'] ?? '' }}" required maxlength="120" data-rule="title">
            </div>
            <div class="col-md-6">
                <label class="form-label">Company name on reports</label>
                <input name="report_company_name" class="form-control" maxlength="160" data-rule="title" data-company-name value="{{ $settings['report_company_name'] ?? config('payroll_reports.company.name') }}" placeholder="Printed on top of every report PDF">
            </div>
            <div class="col-md-6">
                <label class="form-label">Unit / address on reports</label>
                <input name="report_company_address" class="form-control" maxlength="200" value="{{ $settings['report_company_address'] ?? config('payroll_reports.company.address') }}" placeholder="e.g. Jhansi, Uttar Pradesh">
            </div>
            {{-- Style of each word of the company name (payslip, paysheet, report PDFs); public/js/company-style.js. --}}
            <div class="col-12" data-company-style
                 data-case-options='@json(\App\Support\CompanyName::caseOptions())'>
                <input type="hidden" name="{{ \App\Support\CompanyName::SETTING }}" value="{{ $settings[\App\Support\CompanyName::SETTING] ?? '' }}" data-company-style-value>
                <div class="company-style-box">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div>
                            <span class="fw-medium">Style of each word</span>
                            <span class="text-muted small ms-1">(company name on payslip, paysheet and reports)</span>
                        </div>
                        <button type="button" class="btn btn-sm btn-label-secondary" data-company-style-clear title="Back to the usual look: no style of its own">Clear styles</button>
                    </div>
                    <div class="d-flex flex-wrap gap-2" data-company-style-words></div>
                    <div class="company-style-preview mt-3">
                        <span class="text-muted small d-block mb-1">Preview</span>
                        <div data-company-style-preview></div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Logo</label>
                <input name="logo" type="file" accept="image/*" class="form-control">
                @if(!empty($settings['logo_path']))
                    <div class="mt-2 d-flex align-items-center gap-2">
                        <img src="{{ asset($settings['logo_path']) }}" class="settings-logo-preview" alt="Current logo">
                        <span class="text-muted">Current logo</span>
                    </div>
                @endif
            </div>
            {{-- A category user's lists always open on their own category: nothing to choose. --}}
            @unless($settingsCategory)
            <div class="col-md-6">
                <label class="form-label" for="settingsDefaultCategory">Default Employee Category</label>
                <select name="{{ \App\Support\CategoryFilter::SETTING }}" id="settingsDefaultCategory" class="form-select">
                    @foreach($categoryChoices as $categoryId => $categoryName)
                        <option value="{{ $categoryId }}" @if((string) $categoryId === (string) $defaultCategory) selected @endif>{{ $categoryName }}</option>
                    @endforeach
                    <option value="{{ \App\Support\CategoryFilter::ALL }}" @if($defaultCategory === \App\Support\CategoryFilter::ALL) selected @endif>All categories</option>
                </select>
                <div class="form-text">Same for all users. Lists, sheets, employee drop-downs and a new report open on this category, and a new employee starts with it. The filter on each page can still be changed.</div>
            </div>
            @endunless
            <div class="col-12">
                <input type="hidden" name="show_compensatory_off" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="showCompOff" name="show_compensatory_off" value="1" @if(($settings['show_compensatory_off'] ?? '0') === '1') checked @endif>
                    <label class="form-check-label" for="showCompOff">Show Compensatory Off (CO) leave</label>
                </div>
                <div class="form-text">Off: CO and the Extra Leave page are hidden everywhere — attendance, quick attendance, leave forms, leave types, reports, PDFs and the paysheet. Switch on when you start giving comp off.</div>
            </div>
            @if($canManage)
                <div class="col-12 d-flex flex-wrap gap-2">
                    <button class="btn btn-primary" type="submit">
                        <i class="ti ti-device-floppy me-1"></i> {{ $settingsCategory ? 'Save ' . $settingsCategory . ' settings' : 'Save company settings' }}
                    </button>
                    <button class="btn btn-label-danger" type="submit" form="settingsResetForm" title="{{ $settingsCategory ? 'Back to the company settings' : 'Back to the values the project was set up with' }}">
                        <i class="ti ti-restore me-1"></i> Reset to default
                    </button>
                </div>
            @endif
        </form>
        {{-- Removes every saved company value: app name, logo, report company, Comp Off switch and the default look
             go back to the setup values. A user's own look stays. --}}
        @if($canManage)
            <form id="settingsResetForm" method="POST" action="{{ route('settings.reset') }}" data-ajax-form class="d-none"
                data-confirm="{{ $settingsCategory ? 'Reset the ' . $settingsCategory . ' settings? ' . $settingsCategory . ' users get the company settings again. Users who picked their own look keep it.' : 'Reset the company settings (name, logo, report company, Comp Off and the default look for everyone) to the setup values? Users who picked their own look keep it.' }}"
                data-confirm-title="Reset settings">
                @csrf
                @method('DELETE')
            </form>
        @endif
    </div>
</div>
@endif

{{-- The look: saved for this user only (user_settings), or by an admin as the default for everyone. --}}
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h5 class="mb-0">My look</h5>
            <div class="text-muted small">Theme, colours, font and loader. Only you see the changes you save here.</div>
        </div>
        @if($ownLook)
            <span class="badge bg-label-primary">You use your own look</span>
        @else
            <span class="badge bg-label-secondary">You use the company default</span>
        @endif
    </div>
    <div class="card-body">
        @include('shared.form-info', ['class' => 'mb-3', 'items' => [['Loader Style', __('field_help.pages.settings.loader')], ['Theme Mode', __('field_help.pages.settings.theme')], ['Font', __('field_help.pages.settings.font')], ['Text size', __('field_help.pages.settings.text_size')], ['Text color', __('field_help.pages.settings.text_color')], ['Accent', __('field_help.pages.settings.accent')], ['Custom text colour', __('field_help.pages.settings.custom_color')], ['Table row hover', __('field_help.pages.settings.table_hover')], ['Other hover', __('field_help.pages.settings.other_hover')], ['Preview', __('field_help.pages.settings.preview')]]])
        <form method="POST" action="{{ route('settings.look.update') }}" data-ajax-form class="row g-3">
            @csrf
            @method('PUT')
            @php
                $fontChoice = $settings['font_family'] ?? config('payroll.defaults.font_family');
                $sizeChoice = $settings['font_size'] ?? config('payroll.defaults.font_size');
                $colorChoice = $settings['font_color'] ?? config('payroll.defaults.font_color');
                $customColor = $settings['font_color_custom'] ?? config('payroll.defaults.font_color_custom');
                $tableHover = $settings['hover_table_color'] ?? config('payroll.defaults.hover_table_color');
                $otherHover = $settings['hover_other_color'] ?? config('payroll.defaults.hover_other_color');
            @endphp
            <div class="col-md-4">
                <label class="form-label">Loader Style</label>
                <select name="loader_style" class="form-select">
                    @foreach(['spinner' => 'Spinner', 'pulse' => 'Pulse', 'bars' => 'Bars'] as $value => $label)
                        <option value="{{ $value }}" @if(($settings['loader_style'] ?? '') === $value) selected @endif>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Theme Mode</label>
                <select name="theme_mode" class="form-select">
                    @foreach(['light' => 'Light', 'dark' => 'Dark'] as $value => $label)
                        <option value="{{ $value }}" @if(($settings['theme_mode'] ?? '') === $value) selected @endif>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            {{-- Font, text size and text colour of every page; the preview below shows the choice. --}}
            <div class="col-md-4">
                <label class="form-label" for="settingsFont">Font</label>
                <select name="font_family" id="settingsFont" class="form-select" data-font-preview-select>
                    @foreach(config('payroll.fonts') as $value => $font)
                        <option value="{{ $value }}" data-stack="{{ $font['stack'] }}" @if($fontChoice === $value) selected @endif>{{ $font['label'] }}</option>
                    @endforeach
                </select>
                <div class="form-text">Used on every page. Pick the one that is easiest to read.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="settingsFontSize">Text size</label>
                <select name="font_size" id="settingsFontSize" class="form-select" data-font-size-select>
                    @foreach(config('payroll.font_sizes') as $value => $size)
                        <option value="{{ $value }}" data-size="{{ $size['size'] }}" @if($sizeChoice === $value) selected @endif>{{ $size['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="settingsFontColor">Text color</label>
                <select name="font_color" id="settingsFontColor" class="form-select" data-font-color-select>
                    @foreach(config('payroll.font_colors') as $value => $color)
                        <option value="{{ $value }}" data-body="{{ $color['body'] }}" data-heading="{{ $color['heading'] }}" data-muted="{{ $color['muted'] }}" @if($colorChoice === $value) selected @endif>{{ $color['label'] }}</option>
                    @endforeach
                </select>
                <div class="form-text">Dark or Black makes all text darker and easier to read. Light theme only.</div>
            </div>
            {{-- Colour pickers together on the left, so the browser's colour window has room to open. --}}
            <div class="col-12">
                <div class="fw-semibold mb-2">Colours</div>
                <div class="d-flex flex-wrap gap-4">
                    <div>
                        <label class="form-label d-block" for="settingsAccent">Accent</label>
                        <input name="accent_color" id="settingsAccent" type="color" class="form-control form-control-color" value="{{ $settings['accent_color'] ?? '#7367f0' }}" title="Buttons, active menu and highlights">
                    </div>
                    <div class="{{ $colorChoice === 'custom' ? '' : 'd-none' }}" data-font-color-custom-box>
                        <label class="form-label d-block" for="settingsCustomText">Custom text colour</label>
                        <input type="color" id="settingsCustomText" name="font_color_custom" class="form-control form-control-color" value="{{ $customColor }}" title="Pick the text colour" data-font-color-custom>
                    </div>
                    <div>
                        <label class="form-label d-block" for="settingsTableHover">Table row hover</label>
                        <input type="color" id="settingsTableHover" name="hover_table_color" class="form-control form-control-color" value="{{ $tableHover }}" data-hover-table title="Colour of a table row under the mouse">
                    </div>
                    <div>
                        <label class="form-label d-block" for="settingsOtherHover">Other hover</label>
                        <input type="color" id="settingsOtherHover" name="hover_other_color" class="form-control form-control-color" value="{{ $otherHover }}" data-hover-other title="Side menu, drop-down and list items under the mouse">
                    </div>
                </div>
            </div>
            <div class="col-12">
                <label class="form-label">Preview</label>
                <div class="border rounded px-3 py-2" data-font-preview>
                    <div class="fw-semibold" data-preview-heading>Salary of Ramesh Kumar</div>
                    <div data-preview-body>Net pay ₹ 25,430.00 for July · वेतन</div>
                    <div class="small" data-preview-muted>Basic 15,000.00 · DA 2,000.00</div>
                    <div class="d-flex flex-wrap gap-2 mt-2 small">
                        <span class="rounded px-2 py-1" style="background: {{ $tableHover }}" data-preview-table-hover>Table row under the mouse</span>
                        <span class="rounded px-2 py-1" style="background: {{ $otherHover }}" data-preview-other-hover>Menu / list item under the mouse</span>
                    </div>
                </div>
            </div>
            @if($canManage)
                <div class="col-12">
                    <div class="fw-semibold mb-1">Save for</div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="apply_to" id="lookForMe" value="me" checked>
                        <label class="form-check-label" for="lookForMe">Only me</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="apply_to" id="lookForEveryone" value="everyone">
                        <label class="form-check-label" for="lookForEveryone">{{ $settingsCategory ? 'Everyone in ' . $settingsCategory : 'Everyone (company default)' }}</label>
                    </div>
                    <div class="form-text">Everyone: users who have not picked their own look see this. Users with their own look keep it.</div>
                </div>
            @else
                <input type="hidden" name="apply_to" value="me">
            @endif
            <div class="col-12 d-flex flex-wrap gap-2">
                <button class="btn btn-primary" type="submit">
                    <i class="ti ti-device-floppy me-1"></i> Save my look
                </button>
                @if($ownLook)
                    <button class="btn btn-label-secondary" type="submit" form="lookResetForm" title="Remove your own look and use the company default">
                        <i class="ti ti-restore me-1"></i> Use company default
                    </button>
                @endif
            </div>
        </form>
        @if($ownLook)
            <form id="lookResetForm" method="POST" action="{{ route('settings.look.reset') }}" data-ajax-form class="d-none"
                data-confirm="Remove your own look (theme, colours, font, loader) and use the company default?"
                data-confirm-title="Use company default">
                @csrf
                @method('DELETE')
            </form>
        @endif
    </div>
</div>
