<?php

namespace Tests\Feature\Reports;

use App\Enums\EligibilityStatus;
use App\Enums\FormType;
use App\Enums\VerificationStatus;
use App\Models\Client;
use App\Models\InsuranceCompany;
use App\Models\User;
use App\Models\VerificationRecord;
use App\Models\VerificationStatusHistory;
use Carbon\CarbonImmutable;
use Tests\Feature\Verifications\VerificationTestCase;

/**
 * A fixed set of fake verifications whose figures are counted by hand in
 * the tests. Today is Thursday 24 December 2026 (US Central).
 *
 * Practices: A (the employee's), B (the employee's), C (not the employee's).
 * Staff: the employee ("E1") and a colleague ("E2"). Payers: P1 and P2.
 *
 *  #  practice form  status     outcome            by  payer date
 *  1  A        short completed  active             E1  P1    Dec 1   (failed first, by E1, then completed)
 *  2  A        short completed  terminated         E1  P1    Dec 2
 *  3  A        full  completed  active             E2  P2    Dec 10
 *  4  A        short failed     payer unavailable  E1  P1    Dec 10
 *  5  B        full  failed     patient not found  E2  P2    Dec 15
 *  6  B        short failed     payer unavailable  E2  P1    Dec 23
 *  7  B        short pending                       E1  P2    Dec 24
 *  8  A        short draft                         E1        Dec 5   (never counted)
 *  9  C        short completed  active             E2  P1    Dec 11  (failed first, by E2; hidden from E1)
 * 10  A        short completed  active             E1  P1    Nov 20
 * 11  A        short failed     member ID mismatch E1  P2    Nov 21
 * 12  A        full  completed  active             E1  P1    Jan 15
 * 13  A        short completed  active             E1  P1    Dec 15, 2025 (last year)
 */
abstract class ReportTestCase extends VerificationTestCase
{
    protected Client $practiceB;

    protected Client $practiceC;

    protected User $colleague;

    protected User $admin;

    protected InsuranceCompany $payer2;

    /** @var array<int, VerificationRecord> */
    protected array $records = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->practice->forceFill(['name' => 'Practice A (Demo)'])->save();
        $this->practiceB = Client::factory()->create(['name' => 'Practice B (Demo)']);
        $this->practiceC = Client::factory()->create(['name' => 'Practice C (Demo)']);
        $this->employee->forceFill(['name' => 'Employee One'])->save();
        $this->employee->clients()->attach($this->practiceB->id);
        $this->colleague = User::factory()->create(['name' => 'Employee Two']);
        $this->colleague->clients()->attach([$this->practice->id, $this->practiceB->id, $this->practiceC->id]);
        $this->admin = User::factory()->admin()->create(['name' => 'Admin Person']);
        $this->payer->forceFill(['name' => 'Payer One (Demo)'])->save();
        $this->payer2 = InsuranceCompany::factory()->create(['name' => 'Payer Two (Demo)']);

        $A = $this->practice;
        $B = $this->practiceB;
        $C = $this->practiceC;
        $E1 = $this->employee;
        $E2 = $this->colleague;
        $P1 = $this->payer;
        $P2 = $this->payer2;

        $this->records = [
            1 => $this->record($A, 'short', 'completed', 'active', $E1, $P1, '2026-12-01'),
            2 => $this->record($A, 'short', 'completed', 'terminated', $E1, $P1, '2026-12-02'),
            3 => $this->record($A, 'full', 'completed', 'active', $E2, $P2, '2026-12-10'),
            4 => $this->record($A, 'short', 'failed', 'payer_unavailable', $E1, $P1, '2026-12-10'),
            5 => $this->record($B, 'full', 'failed', 'patient_not_found', $E2, $P2, '2026-12-15'),
            6 => $this->record($B, 'short', 'failed', 'payer_unavailable', $E2, $P1, '2026-12-23'),
            7 => $this->record($B, 'short', 'pending', null, $E1, $P2, '2026-12-24'),
            8 => $this->record($A, 'short', 'draft', null, $E1, null, '2026-12-05'),
            9 => $this->record($C, 'short', 'completed', 'active', $E2, $P1, '2026-12-11'),
            10 => $this->record($A, 'short', 'completed', 'active', $E1, $P1, '2026-11-20'),
            11 => $this->record($A, 'short', 'failed', 'member_id_mismatch', $E1, $P2, '2026-11-21'),
            12 => $this->record($A, 'full', 'completed', 'active', $E1, $P1, '2026-01-15'),
            13 => $this->record($A, 'short', 'completed', 'active', $E1, $P1, '2025-12-15'),
        ];

        // Changes into Failed (failed attempts), including two that were later completed.
        $this->failedAttempt(1, $E1, '2026-12-01 10:00');
        $this->failedAttempt(4, $E1, '2026-12-10 11:00');
        $this->failedAttempt(5, $E2, '2026-12-15 09:00');
        $this->failedAttempt(6, $E2, '2026-12-23 16:00');
        $this->failedAttempt(9, $E2, '2026-12-11 12:00');
        $this->failedAttempt(11, $E1, '2026-11-21 10:00');
    }

    private function record(Client $practice, string $form, string $status, ?string $outcome, User $by, ?InsuranceCompany $payer, string $date): VerificationRecord
    {
        return VerificationRecord::factory()->create([
            'client_id' => $practice->id,
            'form_type' => FormType::from($form),
            'status' => VerificationStatus::from($status),
            'eligibility_status' => $status === 'completed' ? EligibilityStatus::from((string) $outcome) : null,
            'failure_reason' => $status === 'failed' ? $outcome : null,
            'completed_at' => $status === 'completed' ? CarbonImmutable::parse($date.' 12:00', 'America/Chicago') : null,
            'insurance_company_id' => $payer?->id,
            'verified_by' => $by->id,
            'created_by' => $by->id,
            'verification_date' => $date,
        ]);
    }

    private function failedAttempt(int $record, User $by, string $at): void
    {
        VerificationStatusHistory::query()->create([
            'verification_id' => $this->records[$record]->id,
            'client_id' => $this->records[$record]->client_id,
            'from_status' => 'pending',
            'to_status' => 'failed',
            'failure_reason' => 'payer_unavailable',
            'changed_by' => $by->id,
            'changed_at' => CarbonImmutable::parse($at, 'America/Chicago'),
        ]);
    }
}
