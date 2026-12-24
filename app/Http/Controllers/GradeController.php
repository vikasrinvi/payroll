<?php

namespace App\Http\Controllers;

/** Grade master (SK, G2, US…): picked on the employee. */
class GradeController extends LookupMasterController
{
    protected function model(): string { return \App\Models\Grade::class; }

    protected function tableKey(): string { return 'grades'; }

    protected function messageKey(): string { return 'grade'; }
}
