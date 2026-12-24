<?php

namespace App\Repositories;

use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Support\PayrollConstants;
use Illuminate\Support\Collection;

class OrganizationRepository
{

    public function createDepartment(array $data): Department
    {
        $data['company_id'] = $this->defaultCompany()->id;

        return Department::create($data);
    }

    public function updateDepartment(Department $department, array $data): Department
    {
        $department->update($data);

        return $department;
    }

    /** Soft delete: gone from lists and dropdowns, kept in the database; employees keep showing its name. */
    public function deactivateDepartment(Department $department): Department
    {
        $department->update(['status' => PayrollConstants::STATUS_INACTIVE]);
        $department->delete();

        return $department;
    }

    public function createDesignation(array $data): Designation
    {
        $data['company_id'] = $this->defaultCompany()->id;

        return Designation::create($data);
    }

    public function updateDesignation(Designation $designation, array $data): Designation
    {
        $designation->update($data);

        return $designation;
    }

    /** Soft delete (see deactivateDepartment). Employees keep their designation text. */
    public function deactivateDesignation(Designation $designation): Designation
    {
        $designation->update(['status' => PayrollConstants::STATUS_INACTIVE]);
        $designation->delete();

        return $designation;
    }

    /** id => name of every Employee Category, removed ones too (names of old records). */
    public function categoryNames(): \Illuminate\Support\Collection
    {
        return \App\Models\EmployeeCategory::withTrashed()->pluck('name', 'id');
    }

    /** id => name of the active Employee Categories, by name. */
    public function activeCategoryNames(): array
    {
        return \App\Models\EmployeeCategory::where('status', 1)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function categoryName(int $id): ?string
    {
        return \App\Models\EmployeeCategory::withTrashed()->whereKey($id)->value('name');
    }

    public function findCategory(int $id): ?\App\Models\EmployeeCategory
    {
        return \App\Models\EmployeeCategory::find($id);
    }

    /** Whether a live (not removed) row of this master already has the code. */
    public function codeTaken(string $table, string $code): bool
    {
        return $code !== '' && \Illuminate\Support\Facades\DB::table($table)->whereNull('deleted_at')->where('code', $code)->exists();
    }

    public function defaultCompany(): Company
    {
        return Company::firstOrCreate([
            'code' => 'DEFAULT',
        ], [
            'name' => 'Baidyanath Payroll',
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'status' => PayrollConstants::STATUS_ACTIVE,
        ]);
    }
}
