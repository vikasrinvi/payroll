<?php

namespace App\Repositories;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\CategoryAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** Admin -> Activity Log: the entries a user may see, filtered, paged and counted per tab. */
class ActivityLogRepository
{
    /** One page of entries for the filters (module = one tab, '' = all). */
    public function page(array $filters)
    {
        return $this->query($filters)
            ->when($filters['module'] !== '', function (Builder $query) use ($filters) {
                $query->where('module', $filters['module']);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'])
            ->withQueryString();
    }

    /** module => number of entries, for the same filters except the tab. */
    public function countsByModule(array $filters): Collection
    {
        return $this->query($filters)
            ->selectRaw('module, COUNT(*) AS total')
            ->groupBy('module')
            ->pluck('total', 'module');
    }

    /** id => name of the people the "Done by" filter offers: everyone, or for a category user those in their entries. */
    public function userChoices(): Collection
    {
        if (! CategoryAccess::limited()) {
            return User::orderBy('name')->pluck('name', 'id');
        }

        return User::whereIn('id', $this->visible()->whereNotNull('user_id')->distinct()->pluck('user_id'))->orderBy('name')->pluck('name', 'id');
    }

    /**
     * The entries this user may see: all for an Internal user; for a category user only the entries about
     * their category (its employees, holidays, roles, users, settings, or done by its users) and their own.
     */
    private function visible(): Builder
    {
        $limit = CategoryAccess::limit();

        return ActivityLog::query()->when($limit !== null, function (Builder $query) use ($limit) {
            $query->where(function (Builder $where) use ($limit) {
                $where->where('user_id', Auth::id());
                if ($limit && ActivityLogger::hasCategoryColumn()) {
                    $where->orWhereJsonContains('category_ids', $limit);
                }
            });
        });
    }

    private function query(array $filters): Builder
    {
        return $this->visible()
            ->when($filters['user'], function (Builder $query, $userIds) {
                $query->whereIn('user_id', $userIds);
            })
            ->when($filters['action'], function (Builder $query, $actions) {
                $query->whereIn('action', $actions);
            })
            ->when($filters['from'], function (Builder $query, $from) {
                $query->where('created_at', '>=', $this->storedTime($from . ' 00:00:00'));
            })
            ->when($filters['to'], function (Builder $query, $to) {
                $query->where('created_at', '<=', $this->storedTime($to . ' 23:59:59'));
            })
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']) . '%';
                $query->where(function (Builder $search) use ($term) {
                    $search->where('subject_label', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhere('user_name', 'like', $term)
                        ->orWhere('changes', 'like', $term)
                        ->orWhere('meta', 'like', $term);
                });
            });
    }

    /** A date picked by a person (their timezone) as the stored (app timezone) time. */
    private function storedTime(string $local): string
    {
        return Carbon::parse($local, config('payroll.display_timezone'))->timezone(config('app.timezone'))->toDateTimeString();
    }

}
