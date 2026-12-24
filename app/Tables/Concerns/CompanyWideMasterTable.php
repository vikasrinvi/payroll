<?php

namespace App\Tables\Concerns;

use App\Support\CategoryAccess;

/**
 * List of a master every Employee Category shares (App\Models\Concerns\CompanyWideMaster): a category user sees
 * it without Add / Edit / Remove, since only an Internal user may change it.
 */
trait CompanyWideMasterTable
{
    public function config(): array
    {
        $config = parent::config();
        if (CategoryAccess::limited()) {
            $config['features']['add'] = false;
            $config['features']['actions'] = false;
            $config['features']['select'] = false;
        }

        return $config;
    }
}
