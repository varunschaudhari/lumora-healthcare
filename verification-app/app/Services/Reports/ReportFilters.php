<?php

namespace App\Services\Reports;

/**
 * What a dashboard or report counts: a period plus optional practice,
 * employee (who recorded the outcome) and form type. The practices a user
 * can't see are always left out by the record's practice scope.
 */
final class ReportFilters
{
    public function __construct(
        public readonly ReportPeriod $period,
        public readonly ?string $practiceId = null,
        public readonly ?string $employeeId = null,
        public readonly ?string $formType = null,
    ) {}

    public function withPeriod(ReportPeriod $period): self
    {
        return new self($period, $this->practiceId, $this->employeeId, $this->formType);
    }

    public function withEmployee(?string $employeeId): self
    {
        return new self($this->period, $this->practiceId, $employeeId, $this->formType);
    }

    /**
     * The query string for these filters, for links and downloads.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return array_filter([
            ...$this->period->query(),
            'practice' => $this->practiceId,
            'employee' => $this->employeeId,
            'form' => $this->formType,
        ], fn (?string $value): bool => $value !== null && $value !== '');
    }
}
