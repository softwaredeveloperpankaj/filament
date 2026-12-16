<?php

use App\Services\StudentRollNumberAllocator;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('students:rebuild-roll-numbers {branch : Branch ID} {--apply}', function () {
    $db = DB::connection();
    $branch = (int) $this->argument('branch');
    $allocator = app(StudentRollNumberAllocator::class);
    $db->transaction(function () use ($db, $branch, $allocator) {
        $allocator->lock($db, [$branch]);
        $placements = $db->table('students')->where('branch_id', $branch)
            ->select('branch_id', 'branch_class_id', 'academic_year')->distinct()->get();
        $this->info("Branch {$branch} has {$placements->count()} class/year combinations.");
        if ($this->option('apply')) {
            $allocator->rebuild($db, $placements);
        } else {
            $this->comment('No changes made. Use --apply to renumber this branch.');
        }
    });
})->purpose('Rebuild alphabetical student roll numbers for one branch');
