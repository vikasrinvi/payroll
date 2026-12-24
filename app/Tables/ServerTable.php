<?php

namespace App\Tables;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A list page whose search, filters, sorting and paging run in the database:
 * only the visible page is loaded, however many records exist.
 *
 * A table only describes itself (query, sortable columns, searchable columns,
 * filters, row partial, CSV columns); rendering, paging and export are shared.
 * Labels and buttons come from config/payroll.php ("tables") and
 * config/payroll_columns.php, like before.
 */
abstract class ServerTable
{
    public const PER_PAGE = \App\Support\PerPage::OPTIONS;

    /** Key in config('payroll.tables'). */
    abstract public function key(): string;

    /** Permission needed to see the rows / export. */
    abstract public function permission(): string;

    /** Base query with joins/eager loads the rows need. */
    abstract protected function query(): Builder;

    /** Blade partial that renders <tr> rows for $rows. */
    abstract public function rowsView(): string;

    /** column key (from payroll_columns) => SQL expression it sorts by. */
    abstract protected function sorts(): array;

    /** Columns searched with LIKE; "relation.column" searches a relation. */
    abstract protected function searchColumns(): array;

    /** [label => fn($row)] for the CSV download. */
    abstract public function csvColumns(): array;

    /** name => ['label' => ..., 'options' => [value => label]]. */
    public function filters(): array
    {
        return [];
    }

    /** $values: every option chosen in this filter (one or more; nothing chosen = filter not applied). */
    protected function applyFilter(Builder $query, string $name, array $values): void
    {
    }

    /**
     * Labelled inputs next to the filters, each a pair "from / to":
     * group => ['label' => ..., 'type' => 'range' (two boxes) | 'month_range' (one calendar), 'fields' => [name => placeholder, name => placeholder]].
     * They travel with the table state like the filters.
     */
    public function extraFields(): array
    {
        return [];
    }

    /** $values: name => value typed in an extra field (only those filled in). */
    protected function applyExtra(Builder $query, array $values): void
    {
    }

    /** [column key, direction] */
    public function defaultSort(): array
    {
        return [array_key_first($this->sorts()), 'asc'];
    }

    /** Extra variables for the rows partial, computed only for the visible rows. */
    public function viewData(Collection $rows): array
    {
        return [];
    }

    public function config(): array
    {
        $config = config('payroll.tables.' . $this->key(), []);
        $config['columns'] = config('payroll_columns.' . ($config['columns_key'] ?? $this->key()), []);

        return $config;
    }

    /** Clean state from user input (unknown sort/filter values fall back safely). */
    public function state(array $input): array
    {
        $sorts = $this->sorts();
        [$defaultSort, $defaultDir] = $this->defaultSort();
        $sort = (string) ($input['sort'] ?? '');
        $filters = [];
        foreach ($this->filters() as $name => $filter) {
            // Several options can be chosen in one filter (f_status[]=1&f_status[]=2); a single value still works.
            // Not sent at all = the filter's default (the form always sends an empty f_name[] when nothing is picked).
            $chosen = (array) ($input['f_' . $name] ?? ($filter['default'] ?? []));
            $filters[$name] = array_values(array_unique(array_filter(array_map('strval', $chosen), function ($value) use ($filter) {
                return $value !== '' && array_key_exists($value, $filter['options']);
            })));
        }

        $extra = [];
        foreach ($this->extraFields() as $group) {
            foreach (array_keys($group['fields']) as $name) {
                $value = mb_substr(trim((string) ($input[$name] ?? '')), 0, 50);
                if ($value !== '' && (($group['type'] ?? 'range') !== 'month_range' || preg_match('/^\d{4}-\d{2}$/', $value))) {
                    $extra[$name] = $value;
                }
            }
        }

        return [
            'search' => mb_substr(trim((string) ($input['search'] ?? '')), 0, 100),
            'extra' => $extra,
            'sort' => isset($sorts[$sort]) ? $sort : $defaultSort,
            'dir' => isset($sorts[$sort]) ? (strtolower($input['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc') : $defaultDir,
            'page' => max(1, (int) ($input['page'] ?? 1)),
            'per_page' => \App\Support\PerPage::resolve($input['per_page'] ?? null),
            'filters' => $filters,
        ];
    }

    /** Query with search, filters and sorting applied (no paging). */
    public function filteredQuery(array $state): Builder
    {
        // Names for the "Added / Changed" column, loaded with the page.
        $query = $this->query()->with(['creator:id,name', 'updater:id,name']);

        if ($state['search'] !== '') {
            $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $state['search']) . '%';
            $query->where(function (Builder $search) use ($term) {
                foreach ($this->searchColumns() as $column) {
                    if (strpos($column, '.') !== false && strpos($column, '(') === false && ! $this->isQualifiedColumn($column)) {
                        [$relation, $field] = explode('.', $column, 2);
                        $search->orWhereHas($relation, function ($related) use ($field, $term) {
                            $related->where($field, 'like', $term);
                        });
                    } else {
                        $search->orWhere($column, 'like', $term);
                    }
                }
            });
        }

        foreach ($state['filters'] as $name => $values) {
            if ($values) {
                $this->applyFilter($query, $name, $values);
            }
        }

        if (! empty($state['extra'])) {
            $this->applyExtra($query, $state['extra']);
        }

        // Sort SQL comes only from the table's own whitelist, never from user input.
        $sortSql = $this->sorts()[$state['sort']];
        $query->orderByRaw($sortSql . ' IS NULL')->orderByRaw($sortSql . ' ' . ($state['dir'] === 'desc' ? 'DESC' : 'ASC'));
        $query->orderBy($query->getModel()->getTable() . '.id', $state['dir']);

        return $query;
    }

    public function paginate(array $state): LengthAwarePaginator
    {
        return $this->filteredQuery($state)->paginate($state['per_page'], ['*'], 'page', $state['page']);
    }

    /** Everything the shared view needs for one page of this table. */
    public function render(array $input): array
    {
        $state = $this->state($input);
        $rows = $this->paginate($state);

        // A filter/search can shrink the result below the requested page.
        if ($rows->isEmpty() && $state['page'] > 1 && $rows->lastPage() < $state['page']) {
            $state['page'] = $rows->lastPage();
            $rows = $this->paginate($state);
        }

        return [
            'key' => $this->key(),
            'config' => $this->config(),
            'state' => $state,
            'query' => $this->stateQuery($state),
            'filters' => $this->filters(),
            'extraFields' => $this->extraFields(),
            'sortable' => array_keys($this->sorts()),
            'perPageOptions' => self::PER_PAGE,
            'rows' => $rows,
            'rowsView' => $this->rowsView(),
            'viewData' => $this->viewData(collect($rows->items())),
        ];
    }

    /** The state as a query string (kept in the page URL so refresh / save keeps it). */
    public function stateQuery(array $state): string
    {
        $params = ['search' => $state['search'], 'sort' => $state['sort'], 'dir' => $state['dir'], 'page' => $state['page'], 'per_page' => $state['per_page']];
        $query = http_build_query($params + ($state['extra'] ?? []));
        // f_name[]=a&f_name[]=b — the same shape the filter form sends.
        foreach ($state['filters'] as $name => $values) {
            // Nothing picked is kept as an empty value, so a filter with a default stays cleared.
            foreach ($values ?: [''] as $value) {
                $query .= '&' . rawurlencode('f_' . $name . '[]') . '=' . rawurlencode($value);
            }
        }

        return $query;
    }

    private function isQualifiedColumn(string $column): bool
    {
        // "employees.name" style: the prefix is a table in the base query, not a relation.
        $prefix = explode('.', $column, 2)[0];

        return in_array($prefix, $this->joinedTables(), true);
    }

    private ?string $baseTable = null;

    /** Tables joined in query() (columns prefixed with these are plain columns). Override when joining. */
    protected function joinedTables(): array
    {
        if ($this->baseTable === null) {
            $this->baseTable = $this->query()->getModel()->getTable();
        }

        return [$this->baseTable];
    }
}
