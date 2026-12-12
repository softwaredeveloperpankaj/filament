<?php

namespace App\Console\Commands;

use App\Services\StudentRollNumberAllocator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditStudentRollNumbers extends Command
{
    protected $signature = 'students:audit-roll-numbers';

    protected $description = 'Report invalid or duplicate assigned student roll numbers, including deleted students';

    public function handle(): int
    {
        $count = 0;

        foreach (StudentRollNumberAllocator::audit(DB::connection()) as $issue) {
            $this->error($issue);
            $count++;
        }

        $this->info("Roll number issues found: {$count}.");

        return $count === 0 ? self::SUCCESS : self::FAILURE;
    }
}
