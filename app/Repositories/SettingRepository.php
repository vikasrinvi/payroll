<?php

namespace App\Repositories;

use App\Models\CategorySetting;
use App\Models\Setting;
use App\Models\UserSetting;
use Illuminate\Support\Facades\Cache;

class SettingRepository
{
    /** The look of the app: each user may keep their own; the saved company value is the default for everyone else. */
    public const PERSONAL_KEYS = [
        'loader_style', 'theme_mode', 'accent_color', 'font_family', 'font_size', 'font_color', 'font_color_custom',
        'hover_table_color', 'hover_other_color',
    ];

    /** Held for the rest of the request: every rendered view asks for settings. */
    private ?array $loaded = null;

    /** category id => company settings with that category's own values on top, for the rest of the request. */
    private array $categoryLoaded = [];

    /** user id => that user's own look, for the rest of the request. */
    private array $ownLoaded = [];

    /**
     * The settings that apply now: the company settings, with the signed-in category user's category values
     * on top (what a category user saved on Settings is for their category only).
     */
    public function all(): array
    {
        $limit = \App\Support\CategoryAccess::limit();
        if (! $limit) {
            return $this->company();
        }
        if (! array_key_exists($limit, $this->categoryLoaded)) {
            $this->categoryLoaded[$limit] = array_merge($this->company(), $this->category($limit));
        }

        return $this->categoryLoaded[$limit];
    }

    /** Only the values this category saved for itself (key => value). */
    public function category(int $categoryId): array
    {
        try {
            return Cache::rememberForever('app_settings.category.' . $categoryId, function () use ($categoryId) {
                return CategorySetting::query()->where('employee_category_id', $categoryId)->pluck('value', 'key')->all();
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // category_settings not migrated yet: the company settings apply.
            return [];
        }
    }

    /**
     * Keeps only what differs from the company settings: a value the same as the company's is not copied, so
     * a later change of the company default still reaches this category.
     */
    public function saveForCategory(int $categoryId, array $settings): void
    {
        $company = $this->company();
        foreach ($settings as $key => $value) {
            if (array_key_exists($key, $company) && (string) $company[$key] === (string) $value) {
                CategorySetting::where('employee_category_id', $categoryId)->where('key', $key)->get()->each->delete();
                continue;
            }
            CategorySetting::updateOrCreate(['employee_category_id' => $categoryId, 'key' => $key], ['value' => $value]);
        }
        $this->forgetCategory($categoryId);
    }

    /** Removes the category's own values of these keys: the company settings apply to it again. */
    public function resetCategory(int $categoryId, array $keys): void
    {
        CategorySetting::where('employee_category_id', $categoryId)->whereIn('key', $keys)->get()->each->delete();
        $this->forgetCategory($categoryId);
    }

    private function forgetCategory(int $categoryId): void
    {
        Cache::forget('app_settings.category.' . $categoryId);
        unset($this->categoryLoaded[$categoryId]);
    }

    /** The company settings (setup values with what was saved for everyone on top). */
    public function company(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        return $this->loaded = Cache::rememberForever('app_settings', function () {
            $settings = config('payroll.defaults');

            Setting::query()->pluck('value', 'key')->each(function ($value, $key) use (&$settings) {
                $settings[$key] = $value;
            });

            return $settings;
        });
    }

    /** Company settings with this user's own look on top (no user: the company settings). */
    public function forUser($user): array
    {
        $all = $this->all();

        return $user ? array_merge($all, $this->own($user)) : $all;
    }

    /** Only the look values this user saved for themself. */
    public function own($user): array
    {
        if (! array_key_exists($user->id, $this->ownLoaded)) {
            try {
                $this->ownLoaded[$user->id] = Cache::rememberForever('app_settings.user.' . $user->id, function () use ($user) {
                    return UserSetting::query()->where('user_id', $user->id)->whereIn('key', self::PERSONAL_KEYS)
                        ->pluck('value', 'key')->all();
                });
            } catch (\Illuminate\Database\QueryException $e) {
                // user_settings not migrated yet: everyone sees the company look.
                $this->ownLoaded[$user->id] = [];
            }
        }

        return $this->ownLoaded[$user->id];
    }

    public function saveForUser($user, array $settings): void
    {
        foreach (array_intersect_key($settings, array_flip(self::PERSONAL_KEYS)) as $key => $value) {
            UserSetting::updateOrCreate(['user_id' => $user->id, 'key' => $key], ['value' => $value]);
        }
        $this->forgetUser($user);
    }

    /** The user's own look is removed; the company default applies to them again. */
    public function resetForUser($user): void
    {
        UserSetting::where('user_id', $user->id)->delete();
        $this->forgetUser($user);
    }

    private function forgetUser($user): void
    {
        Cache::forget('app_settings.user.' . $user->id);
        unset($this->ownLoaded[$user->id]);
    }

    /** Next read comes from the database again (after settings were removed). */
    public function forget(): void
    {
        Cache::forget('app_settings');
        $this->loaded = null;
        $this->categoryLoaded = [];
    }

    /** Removes the saved values of these keys, so their setup values (config payroll.defaults) apply again. */
    public function reset(array $keys): void
    {
        Setting::whereIn('key', $keys)->get()->each->delete();
        $this->forget();
    }

    public function save(array $settings): void
    {
        foreach ($settings as $key => $value) {
            Setting::updateOrCreate(['key' => $key], [
                'value' => $value,
                'type' => is_bool($value) ? 'boolean' : 'string',
            ]);
        }

        Cache::forget('app_settings');
        $this->loaded = null;
        $this->categoryLoaded = [];
    }
}
