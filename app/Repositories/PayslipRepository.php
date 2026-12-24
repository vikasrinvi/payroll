<?php

namespace App\Repositories;

use App\Models\PayrollEmployee;
use App\Tables\TableRegistry;
use Illuminate\Support\Collection;

/** Salaries whose payslips are printed together (Payroll → Payslips). */
class PayslipRepository
{
    private TableRegistry $tables;

    public function __construct(TableRegistry $tables)
    {
        $this->tables = $tables;
    }

    /**
     * The ticked salaries ($ids, in the order ticked), or every salary the Payslips table shows for
     * its search / filters ($tableState, its query string), in the table's order. At most $limit rows.
     */
    public function forPrint(array $ids, string $tableState, int $limit): Collection
    {
        if ($ids) {
            $order = array_flip(array_map('intval', $ids));

            return PayrollEmployee::whereIn('id', array_keys($order))
                ->limit($limit)
                ->get()
                ->sortBy(function (PayrollEmployee $slip) use ($order) {
                    return $order[$slip->id];
                })
                ->values();
        }

        parse_str($tableState, $input);
        $table = $this->tables->make(\App\Tables\PayslipsTable::KEY);

        return $table->filteredQuery($table->state(is_array($input) ? $input : []))->limit($limit)->get();
    }
}
