<?php

namespace App\Tables;

use Illuminate\Support\Collection;

/** Users with their role on the Roles & Permissions page (edit opens the role modal there). */
class RbacUsersTable extends UsersTable
{
    public function key(): string
    {
        return 'rbac_users';
    }

    public function permission(): string
    {
        return 'rbac.view';
    }

    public function rowsView(): string
    {
        return 'rbac.partials.user-rows';
    }

    public function config(): array
    {
        return ServerTable::config();
    }

    protected function sorts(): array
    {
        $sorts = parent::sorts();

        return ['user' => $sorts['user'], 'role' => $sorts['role'], 'status' => $sorts['status']];
    }

    public function viewData(Collection $rows): array
    {
        return [];
    }
}
