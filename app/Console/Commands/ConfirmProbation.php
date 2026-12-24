<?php

namespace App\Console\Commands;

use App\Repositories\EmployeeRepository;
use Illuminate\Console\Command;

class ConfirmProbation extends Command
{
    protected $signature = 'employees:confirm-probation';

    protected $description = 'Make employees Active once their probation end date has passed';

    public function handle(EmployeeRepository $employees): int
    {
        $this->info($employees->confirmFinishedProbations() . ' employee(s) confirmed.');

        return 0;
    }
}
