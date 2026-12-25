<?php

namespace App\Services\Reports;

/**
 * The headline counts for a set of verifications, and the two rates. This
 * is the one place the formulas live; the dashboard, every report and every
 * download use it, so they always agree.
 *
 * Drafts are never counted. The success rate is Completed ÷ (Completed +
 * Failed): Pending is left out because it isn't finished. With nothing
 * finished the rates are null ("no rate yet"), never 0%.
 */
final class Summary
{
    public function __construct(
        public readonly int $short = 0,
        public readonly int $full = 0,
        public readonly int $completed = 0,
        public readonly int $failed = 0,
        public readonly int $pending = 0,
    ) {}

    /**
     * From rows of status, form_type and n (a count), as DashboardMetrics groups them.
     *
     * @param  iterable<\stdClass>  $rows  each with status, form_type and n
     */
    public static function fromRows(iterable $rows): self
    {
        $short = $full = $completed = $failed = $pending = 0;

        foreach ($rows as $row) {
            $n = (int) $row->n;

            match ($row->status) {
                'completed' => $completed += $n,
                'failed' => $failed += $n,
                'pending' => $pending += $n,
                default => null,
            };

            if ($row->status === 'draft') {
                continue;
            }

            $row->form_type === 'full' ? $full += $n : $short += $n;
        }

        return new self($short, $full, $completed, $failed, $pending);
    }

    public function total(): int
    {
        return $this->completed + $this->failed + $this->pending;
    }

    /**
     * Completed ÷ (Completed + Failed), as a percentage to one decimal place.
     */
    public function successRate(): ?float
    {
        $finished = $this->completed + $this->failed;

        return $finished === 0 ? null : round($this->completed / $finished * 100, 1);
    }

    /**
     * Failed ÷ (Completed + Failed), as a percentage to one decimal place.
     */
    public function failureRate(): ?float
    {
        $finished = $this->completed + $this->failed;

        return $finished === 0 ? null : round($this->failed / $finished * 100, 1);
    }

    /**
     * @return array{total: int, short: int, full: int, completed: int, failed: int, pending: int, successRate: float|null, failureRate: float|null}
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total(),
            'short' => $this->short,
            'full' => $this->full,
            'completed' => $this->completed,
            'failed' => $this->failed,
            'pending' => $this->pending,
            'successRate' => $this->successRate(),
            'failureRate' => $this->failureRate(),
        ];
    }

    /**
     * Change from an earlier period: counts as a percentage (null when the
     * earlier count was 0), rates as percentage points.
     *
     * @return array<string, float|null>
     */
    public function changeFrom(self $previous): array
    {
        $now = $this->toArray();
        $before = $previous->toArray();
        $change = [];

        foreach (['total', 'short', 'full', 'completed', 'failed', 'pending'] as $key) {
            $change[$key] = $before[$key] === 0 ? null : round(($now[$key] - $before[$key]) / $before[$key] * 100, 1);
        }
        foreach (['successRate', 'failureRate'] as $key) {
            $change[$key] = $now[$key] === null || $before[$key] === null ? null : round($now[$key] - $before[$key], 1);
        }

        return $change;
    }
}
