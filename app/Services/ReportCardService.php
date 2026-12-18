<?php

namespace App\Services;

use App\Enums\GradeScale;
use App\Enums\ResultStatus;
use App\Models\Exam;
use App\Models\ExamResult;

class ReportCardService
{
    private function type(Exam $exam): string
    {
        $name = str_replace('-', ' ', $exam->name);

        return $exam->report_type ?? match (true) {
            (bool) preg_match('/\b(unit\s*test|ut)(?=\b|\d)/i', $name) => 'unit',
            (bool) preg_match('/\b(half\s*yearly|mid\s*(term|year))\b/i', $name) => 'half',
            (bool) preg_match('/\b(annual|final)\b/i', $name) => 'annual',
            default => 'other',
        };
    }

    public function build(ExamResult $result): ?array
    {
        $exam = $result->exam;
        $type = $this->type($exam);
        if (! in_array($type, ['half', 'annual'])) {
            return null;
        }

        $statuses = [ResultStatus::PUBLISHED->value];
        if ($result->status === ResultStatus::DRAFT) {
            $statuses[] = ResultStatus::DRAFT->value;
        }

        $previous = ExamResult::with('exam')
            ->where('student_id', $result->student_id)
            ->where('exam_id', '!=', $exam->id)
            ->whereIn('status', $statuses)
            ->whereHas('exam', fn ($query) => $query
                ->where('branch_id', $exam->branch_id)
                ->where('academic_year_id', $exam->academic_year_id)
                ->where('start_date', '<=', $exam->start_date))
            ->get()->sortBy([['exam.start_date', 'asc'], ['exam_id', 'asc']]);

        $columns = $previous->filter(fn ($item) => $this->type($item->exam) === 'unit')->values();
        if ($type === 'annual') {
            $half = $previous->last(fn ($item) => $this->type($item->exam) === 'half');
            if ($half) {
                $columns->push($half);
            }
        }
        $columns->push($result);

        $rows = [];
        $obtained = $maximum = 0;
        foreach ($columns as $index => $column) {
            foreach ($column->subject_wise_breakdown ?? [] as $score) {
                $id = $score['subject_id'];
                $rows[$id] ??= [
                    'name' => $score['subject_name'],
                    'cells' => array_fill(0, $columns->count(), '—'),
                    'obtained' => 0,
                    'maximum' => 0,
                ];
                if ($score['exempted'] ?? false) {
                    $rows[$id]['cells'][$index] = 'EX';

                    continue;
                }
                $absent = $score['absent'] ?? false;
                $points = $absent ? 0 : $score['total_obtained'];
                $max = $score['total_maximum'];
                $graded = $score['is_graded'] ?? true;
                $rows[$id]['cells'][$index] = ($absent ? 'AB' : $points).'/'.$max.($graded ? '' : '*');
                if ($graded) {
                    $rows[$id]['obtained'] += $points;
                    $rows[$id]['maximum'] += $max;
                    $obtained += $points;
                    $maximum += $max;
                }
            }
        }

        foreach ($rows as $id => $row) {
            $rows[$id] += $this->summary($row['obtained'], $row['maximum']);
        }

        return [
            'title' => $type === 'half' ? 'Half-Yearly' : 'Annual',
            'headers' => $columns->pluck('exam.name')->all(),
            'rows' => $rows,
            'overall' => $this->summary($obtained, $maximum),
        ];
    }

    private function summary(int $obtained, int $maximum): array
    {
        $percentage = $maximum ? round(100 * $obtained / $maximum, 2) : null;

        return [
            'total' => $maximum ? "$obtained / $maximum" : '—',
            'percentage' => $maximum ? number_format($percentage, 2).'%' : '—',
            'grade' => $maximum ? GradeScale::fromPercentage($percentage)->value : '—',
        ];
    }
}
