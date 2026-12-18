<style>
    .saved-schedule {
        color-scheme: light;
        background: light-dark(#f8fafc, #0f172a);
        border: 1px solid light-dark(#e2e8f0, #1e293b);
        display: flex;
        flex-direction: column;
        gap: 0.375rem;
    }
    .dark .saved-schedule {
        color-scheme: dark;
    }

    .saved-schedule .schedule-row {
        margin: 0;
        padding: 0.35rem 0.6rem;
        border-radius: 0.375rem;
        border-inline-start: 3px solid transparent;
        font-size: 0.875rem;
        line-height: 1.35;
    }

    .saved-schedule .schedule-subject {
        color: light-dark(#1e3a8a, #dbeafe);
        background: light-dark(#dbeafe, rgba(30, 58, 138, 0.35));
        border-inline-start-color: light-dark(#2563eb, #60a5fa);
        font-size: 0.95rem;
        font-weight: 700;
    }
    .saved-schedule .schedule-exam {
        color: light-dark(#581c87, #f3e8ff);
        background: light-dark(#f3e8ff, rgba(88, 28, 135, 0.35));
        border-inline-start-color: light-dark(#9333ea, #c084fc);
    }
    .saved-schedule .schedule-class {
        color: light-dark(#14532d, #dcfce7);
        background: light-dark(#dcfce7, rgba(20, 83, 45, 0.35));
        border-inline-start-color: light-dark(#16a34a, #4ade80);
    }
    .saved-schedule .schedule-date {
        color: light-dark(#881337, #ffe4e6);
        background: light-dark(#ffe4e6, rgba(136, 19, 55, 0.35));
        border-inline-start-color: light-dark(#e11d48, #fb7185);
    }
    .saved-schedule .schedule-time {
        color: light-dark(#164e63, #cffafe);
        background: light-dark(#cffafe, rgba(22, 78, 99, 0.35));
        border-inline-start-color: light-dark(#0891b2, #22d3ee);
    }
    .saved-schedule .schedule-room {
        color: light-dark(#78350f, #fef3c7);
        background: light-dark(#fef3c7, rgba(120, 53, 15, 0.35));
        border-inline-start-color: light-dark(#d97706, #fbbf24);
    }
    .saved-schedule .schedule-invigilator {
        color: light-dark(#831843, #fce7f3);
        background: light-dark(#fce7f3, rgba(131, 24, 67, 0.35));
        border-inline-start-color: light-dark(#db2777, #f472b6);
    }
</style>

<div style="max-height: 65vh; overflow-y: auto; overflow-wrap: anywhere">
    @forelse ($schedules as $schedule)
        <article class="saved-schedule" style="
            --accent: hsl({{ ($loop->index * 137) % 360 }} 72% 52%);
            border-inline-start: 4px solid var(--accent);
            border-radius: 0.625rem;
            padding: 0.875rem;
            margin-bottom: 0.75rem;
        ">
            <strong class="schedule-row schedule-subject">{{ $schedule->examSubject?->subject?->name ?? 'Unknown subject' }}</strong>
            <p class="schedule-row schedule-exam">{{ $schedule->exam?->name }}</p>
            <p class="schedule-row schedule-class">{{ $schedule->examSubject?->branchClass?->name }} · Section {{ $schedule->examSubject?->section?->name ?? '—' }}</p>
            <p class="schedule-row schedule-date">{{ $schedule->exam_date?->format('D, d M Y') }}</p>
            <p class="schedule-row schedule-time">{{ $schedule->start_time?->format('g:i A') }} – {{ $schedule->end_time?->format('g:i A') }}</p>
            <p class="schedule-row schedule-room">Room {{ \App\Enums\RoomNumber::tryFrom((string) $schedule->room_number)?->getLabel() ?? $schedule->room_number }}</p>
            @if ($schedule->invigilator)
                <p class="schedule-row schedule-invigilator">Invigilator · {{ $schedule->invigilator->name }}</p>
            @endif
        </article>
    @empty
        <p>No saved schedules yet.</p>
    @endforelse
</div>