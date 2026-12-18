<?php

namespace App\Http\Controllers;

use App\Enums\ResultStatus;
use App\Models\ExamResult;
use App\Services\ReportCardService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ResultController extends Controller
{
    public function __construct(private ReportCardService $cards) {}

    public function show(ExamResult $result): View
    {
        return view('exams.result-card', $this->data($result));
    }

    public function downloadPdf(ExamResult $result)
    {
        return Pdf::loadView('exams.result-card', $this->data($result) + ['pdf' => true])
            ->setPaper('a4', 'portrait')
            ->download("report-card-{$result->student_id}-{$result->exam_id}.pdf");
    }

    private function data(ExamResult $result): array
    {
        Gate::authorize('view', $result);
        $user = auth()->user();
        abort_unless($result->exam && ($user->hasRole('super_admin') ||
            $user->branch_id === $result->exam->branch_id), 403);
        abort_unless(in_array($result->status, [ResultStatus::DRAFT, ResultStatus::PUBLISHED]), 403);

        return ['result' => $result, 'card' => $this->cards->build($result)];
    }
}
