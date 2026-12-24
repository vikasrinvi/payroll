<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Designation;
use App\Repositories\OrganizationRepository;

class OrganizationService
{
    private OrganizationRepository $organization;

    public function __construct(OrganizationRepository $organization)
    {
        $this->organization = $organization;
    }

    public function createDepartment(array $data): Department
    {
        return $this->organization->createDepartment($data);
    }

    public function updateDepartment(Department $department, array $data): Department
    {
        return $this->organization->updateDepartment($department, $data);
    }

    public function deactivateDepartment(Department $department): Department
    {
        return $this->organization->deactivateDepartment($department);
    }

    public function createDesignation(array $data): Designation
    {
        return $this->organization->createDesignation($data);
    }

    public function updateDesignation(Designation $designation, array $data): Designation
    {
        return $this->organization->updateDesignation($designation, $data);
    }

    public function deactivateDesignation(Designation $designation): Designation
    {
        return $this->organization->deactivateDesignation($designation);
    }
}
