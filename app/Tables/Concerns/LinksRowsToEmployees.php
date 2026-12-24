<?php

namespace App\Tables\Concerns;

use App\Support\EmployeeListLink;
use Illuminate\Support\Collection;

/**
 * A master list whose row opens the Employees list filtered to it (Department, Designation, Grade, Employee
 * Category): the link of each row, worked out for the rows view. No links when the user cannot see employees.
 */
trait LinksRowsToEmployees
{
    /** Employees-list filter name and value of a row, e.g. ['department', 5]. */
    abstract protected function employeeFilterFor($row): array;

    public function viewData(Collection $rows): array
    {
        $links = [];
        if (EmployeeListLink::url([])) {
            foreach ($rows as $row) {
                [$filter, $value] = $this->employeeFilterFor($row);
                $links[$row->getKey()] = EmployeeListLink::url([$filter => $value]);
            }
        }

        return array_merge(parent::viewData($rows), ['employeeLinks' => $links]);
    }
}
