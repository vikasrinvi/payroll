<?php

namespace App\Tables;

class GradesTable extends LookupMasterTable
{
    public function key(): string { return 'grades'; }

    protected function model(): string { return \App\Models\Grade::class; }
}
