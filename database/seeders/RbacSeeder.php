<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RbacSeeder extends Seeder
{
    public function run()
    {
        $permissionModels = collect(config('payroll_permissions.permissions'))
            ->mapWithKeys(function ($name, $code) {
                return [$code => Permission::firstOrCreate(['code' => $code], ['name' => $name])];
            });

        $wildcard = Permission::firstOrCreate(['code' => '*'], ['name' => 'All permissions']);
        $permissionModels->put('*', $wildcard);

        foreach (config('payroll_permissions.roles') as $code => $definition) {
            $role = Role::firstOrCreate(['code' => $code], [
                'name' => $definition['name'],
                'status' => \App\Support\PayrollConstants::STATUS_ACTIVE,
            ]);

            $permissionIds = collect($definition['permissions'])
                ->map(function ($permissionCode) use ($permissionModels) {
                    return optional($permissionModels->get($permissionCode))->id;
                })
                ->filter()
                ->values()
                ->all();

            $role->permissions()->sync($permissionIds);
        }

        $adminConfig = config('payroll_permissions.admin_user');
        $admin = User::firstOrCreate([
            'email' => $adminConfig['email'],
        ], [
            'name' => $adminConfig['name'],
            'password' => Hash::make($adminConfig['password']),
        ]);

        $adminRole = Role::where('code', $adminConfig['role'])->first();
        if ($adminRole) {
            $admin->roles()->syncWithoutDetaching([$adminRole->id]);
        }
    }
}
