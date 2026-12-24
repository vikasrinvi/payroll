<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Repositories\SettingRepository;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    use RendersAjax;

    /** Everything this page sets; Reset puts all of it back to the setup values (config payroll.defaults). */
    private const PAGE_KEYS = [
        'app_name', 'report_company_name', 'report_company_address', 'logo_path', 'loader_style', 'theme_mode',
        'accent_color', 'show_compensatory_off', 'font_family', 'font_size', 'font_color', 'font_color_custom',
        'hover_table_color', 'hover_other_color', \App\Support\CompanyName::SETTING, \App\Support\CategoryFilter::SETTING,
    ];

    private SettingRepository $settings;

    private \App\Repositories\OrganizationRepository $organizationRepository;

    public function __construct(SettingRepository $settings, \App\Repositories\OrganizationRepository $organizationRepository)
    {
        $this->organizationRepository = $organizationRepository;
        $this->settings = $settings;
    }

    public function edit(Request $request)
    {
        $user = $request->user();

        return $this->renderPage($request, 'settings.edit', [
            // Company values; the look fields show this user's own choice where they have one.
            'settings' => $this->settings->forUser($user),
            'categoryChoices' => $this->activeCategories(),
            'defaultCategory' => \App\Support\CategoryFilter::defaultKey() ?? \App\Support\CategoryFilter::ALL,
            'ownLook' => $this->settings->own($user),
            'canManage' => $user->canAccess('settings.update'),
            'canViewCompany' => $user->canAccess('settings.view'),
            // A category user's settings are their category's own (on top of the company settings).
            'settingsCategory' => $this->limitCategoryName(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'report_company_name' => ['nullable', 'string', 'max:160', new \App\Rules\FieldRule('title')],
            'report_company_address' => ['nullable', 'string', 'max:200'],
            // Style of each word of the company name (JSON from the word editor).
            \App\Support\CompanyName::SETTING => ['nullable', 'string', 'max:6000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'show_compensatory_off' => ['nullable', 'boolean'],
            \App\Support\CategoryFilter::SETTING => ['sometimes', \Illuminate\Validation\Rule::in(array_merge([\App\Support\CategoryFilter::ALL], array_map('strval', array_keys($this->activeCategories()))))],
        ] + $this->lookRules('sometimes'));

        if ($request->hasFile('logo')) {
            $data['logo_path'] = \App\Support\PublicUpload::image($request->file('logo'), 'settings', 'logo', 'logo', 'png');
        }

        unset($data['logo']);
        if (array_key_exists(\App\Support\CompanyName::SETTING, $data)) {
            $styles = \App\Support\CompanyName::clean($data[\App\Support\CompanyName::SETTING]);
            $data[\App\Support\CompanyName::SETTING] = $styles ? json_encode($styles) : '';
        }
        $data['show_compensatory_off'] = $request->boolean('show_compensatory_off') ? '1' : '0';
        $this->saveSettings($data);
        // Leave lists and report rows change with the Compensatory Off switch.
        \App\Support\TableCache::touch('reports', 'salary-master');

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.settings.updated'),
                'reload' => true,
            ]);
        }

        return redirect()->route('settings.edit')->with('status', __('messages.settings.updated'));
    }

    /**
     * The look (theme, colours, font, loader): "me" keeps it for this user only; "everyone" (settings.update)
     * makes it the company default, which every user without a look of their own sees.
     */
    public function updateLook(Request $request)
    {
        $data = $request->validate($this->lookRules('required') + [
            'apply_to' => ['nullable', 'in:me,everyone'],
        ]);
        $everyone = ($data['apply_to'] ?? 'me') === 'everyone';
        unset($data['apply_to']);
        if ($everyone && ! $request->user()->canAccess('settings.update')) {
            abort(403, __('messages.auth.no_permission'));
        }

        if ($everyone) {
            // A category user's "everyone" is everyone in their category.
            $this->saveSettings($data);
        } else {
            $this->settings->saveForUser($request->user(), $data);
        }
        $message = __($everyone ? 'messages.settings.look_everyone' : 'messages.settings.look_mine');

        if ($request->ajax()) {
            return response()->json(['message' => $message, 'reload' => true]);
        }

        return redirect()->route('settings.edit')->with('status', $message);
    }

    /** This user's own look is removed; they see the company default again. */
    public function resetLook(Request $request)
    {
        $this->settings->resetForUser($request->user());

        if ($request->ajax()) {
            return response()->json(['message' => __('messages.settings.look_reset'), 'reload' => true]);
        }

        return redirect()->route('settings.edit')->with('status', __('messages.settings.look_reset'));
    }

    /** Company settings for an Internal user; a category user's are their category's own. */
    private function saveSettings(array $data): void
    {
        $limit = \App\Support\CategoryAccess::limit();
        if ($limit) {
            unset($data[\App\Support\CategoryFilter::SETTING]);
            $this->settings->saveForCategory($limit, $data);

            return;
        }
        $this->settings->save($data);
    }

    /** The category a category user's settings are saved for, or null for an Internal user. */
    private function limitCategoryName(): ?string
    {
        $limit = \App\Support\CategoryAccess::limit();

        return $limit ? ($this->organizationRepository->categoryName($limit) ?: 'your category') : null;
    }

    /** Categories a list can open on: id => name. */
    private function activeCategories(): array
    {
        return $this->organizationRepository->activeCategoryNames();
    }

    private function lookRules(string $presence): array
    {
        $in = function ($config) {
            return \Illuminate\Validation\Rule::in(array_keys(config($config)));
        };

        return [
            'loader_style' => [$presence, 'in:spinner,pulse,bars'],
            'theme_mode' => [$presence, 'in:light,dark'],
            'accent_color' => [$presence, 'string', 'max:20', new \App\Rules\FieldRule('hex_color')],
            'font_family' => [$presence, $in('payroll.fonts')],
            'font_size' => [$presence, $in('payroll.font_sizes')],
            'font_color' => [$presence, $in('payroll.font_colors')],
            'font_color_custom' => [$presence, 'nullable', 'string', 'max:20', new \App\Rules\FieldRule('hex_color')],
            'hover_table_color' => [$presence, 'string', 'max:20', new \App\Rules\FieldRule('hex_color')],
            'hover_other_color' => [$presence, 'string', 'max:20', new \App\Rules\FieldRule('hex_color')],
        ];
    }

    /** Back to the settings the project was set up with (the saved values are removed, the defaults apply). */
    public function reset(Request $request)
    {
        $limit = \App\Support\CategoryAccess::limit();
        if ($limit) {
            // A category's own values go: the company settings apply to it again.
            $this->settings->resetCategory($limit, self::PAGE_KEYS);
        } else {
            $this->settings->reset(self::PAGE_KEYS);
        }
        \App\Support\TableCache::touch('reports', 'salary-master');

        if ($request->ajax()) {
            return response()->json(['message' => __('messages.settings.reset'), 'reload' => true]);
        }

        return redirect()->route('settings.edit')->with('status', __('messages.settings.reset'));
    }
}
