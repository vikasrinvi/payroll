<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use Illuminate\Http\Request;

/**
 * Admin → About Software: every module in the order it is used, what it needs first, what a change
 * affects, step by step (from the page guides), and the release history (resources/lang/en/about.php).
 */
class AboutController extends Controller
{
    use RendersAjax;

    public function index(Request $request)
    {
        $user = $request->user();
        $modules = collect(__('about.modules'))->values()->map(function (array $module, int $index) use ($user) {
            $key = $module['key'] ?? $module['help'];
            $guide = $module['guide'] ?? (isset($module['help']) && is_array(__('help.' . $module['help'])) ? __('help.' . $module['help']) : []);

            return $module + [
                'key' => $key,
                'serial' => $index + 1,
                'purpose' => $guide['purpose'] ?? '',
                'steps' => $guide['steps'] ?? [],
                'notes' => $guide['notes'] ?? [],
                'result' => $guide['result'] ?? null,
                // Opened from here only when the user may open it.
                'url' => \Illuminate\Support\Facades\Route::has($module['route']) && $this->canOpen($user, $module['route']) ? route($module['route']) : null,
            ];
        });

        $releases = __('about.releases');

        return $this->renderPage($request, 'about.index', [
            'releases' => $releases,
            'latest' => $releases[0] ?? null,
            'first' => $releases ? end($releases) : null,
            'modules' => $modules,
            'names' => $modules->pluck('name', 'key')->all(),
        ]);
    }

    /** The menu item's permission for this route (items without one are open to everyone). */
    private function canOpen($user, string $route): bool
    {
        foreach (config('payroll.nav_sections') as $section) {
            foreach ($section['items'] as $item) {
                if (($item['route'] ?? null) === $route) {
                    return ! isset($item['permission']) || $user->canAccess($item['permission']);
                }
            }
        }

        return true;
    }
}
