<?php

namespace Tests\Feature\Pdf;

use App\Enums\BenefitCategory;
use App\Models\PdfVersion;

/**
 * The text of each PDF matches the saved record field by field, for both
 * forms. Expected values are written out here rather than taken from the
 * code that builds the PDF, so a formatting mistake can't hide.
 */
class PdfContentTest extends PdfTestCase
{
    public function test_the_short_form_pdf_shows_every_saved_field(): void
    {
        $record = $this->createThroughForm($this->shortPayload());

        $text = $this->text((string) $this->openPdf($record)->getContent());

        $this->assertShows($text, [
            'Patient name' => 'Avery Testpatient',
            'Patient ID' => 'CH-1001',
            'Date of birth' => 'Apr 12, 1985',
            'Date of service' => 'Jan 15, 2027',
            'Subscriber' => 'Jordan Testpatient',
            'Relationship to subscriber' => 'Spouse',
            'Subscriber date of birth' => 'Sep 30, 1983',
            'Insurance company' => $this->payer->name,
            'Plan name' => 'PPO Plus (Demo)',
            'Member ID' => 'XZT 123-456',
            'Group name' => 'Sample Employer Group',
            'Group number' => 'GRP-0042',
            'Payer ID' => '12345',
            'Verification date' => 'Dec 24, 2026',
            'Eligibility status' => 'Active',
            'Effective date' => 'Jan 1, 2026',
            'Termination date' => 'Dec 31, 2026',
            'Individual deductible' => '$50.00',
            'Remaining deductible' => '$0.00',
            'Annual maximum' => '$1,500.00',
            'Remaining annual maximum' => '$1,234.56',
            'Verification reference number' => 'REF-778',
            'Insurance representative' => 'Rep Sample',
            'Call reference number' => 'CALL-991',
            'Employee' => $this->employee->name,
            'Additional remarks' => "Line one\nLine two",
            'Status' => 'Completed',
            'Completed' => 'Dec 24, 2026 3:00 PM CST',
        ]);

        // Header, title and footer.
        $this->assertStringContainsString($this->practice->name, $text);
        $this->assertStringContainsString($record->record_number.' · PDF v1', $text);
        $this->assertStringContainsString('Dental insurance verification · Short form', $text);
        $this->assertStringContainsString('Status: Completed', $text);
        $this->assertStringContainsString('Eligibility: Active', $text);
        $this->assertStringContainsString('Generated Dec 24, 2026 3:00 PM CST by '.$this->employee->name, $text);
        $this->assertStringContainsString('Page 1 of 1', $text);
        $this->assertStringContainsString('SAMPLE DATA', $text);

        // The short form has no full-form sections.
        $this->assertStringNotContainsString('Coverage details', $text);
        $this->assertStringNotContainsString('Family deductible', $text);
    }

    public function test_the_full_form_pdf_shows_every_saved_field(): void
    {
        $record = $this->createThroughForm($this->fullPayload());

        $text = $this->text((string) $this->openPdf($record)->getContent());

        $this->assertStringContainsString('Dental insurance verification · Full form', $text);
        $this->assertShows($text, [
            'Patient name' => 'Avery Testpatient',
            'Member ID' => 'XZT 123-456',
            'Individual deductible' => '$50.00',
            'Remaining individual deductible' => '$0.00',
            'Family deductible' => '$150.00',
            'Remaining family deductible' => '$75.50',
            'Annual maximum' => '$1,500.00',
            'Remaining annual maximum' => '$1,234.56',
            // Coverage: category, coverage, waiting period, frequency, remaining.
            'Preventive' => '100% None 2 per calendar year $1000',
            'Basic' => '90% None 2 per calendar year $900',
            'Major' => '80% 6 months 2 per calendar year $800',
            'Endodontics' => '70% 6 months 2 per calendar year $700',
            'Periodontics' => '60% 6 months 2 per calendar year $600',
            'Oral surgery' => '50% 6 months 2 per calendar year $500',
            'Prosthodontics' => '40% 6 months 2 per calendar year $400',
            'Orthodontics' => '30% · Not covered 6 months 2 per calendar year $300',
            'Missing tooth clause' => 'Applies Teeth missing before coverage are excluded.',
            'Replacement limitations' => 'Once every 5 years.',
            'Downgrade provisions' => 'Posterior composites downgraded to amalgam.',
            'Alternate benefits' => 'Least costly alternative applies.',
            'Age limitations' => 'Sealants under age 14.',
            'Exclusions' => 'Cosmetic procedures.',
            'Coordination of benefits' => 'Standard COB.',
            'Out-of-network benefits' => 'Paid at 80% of allowed amount.',
            'Claim submission address' => "PO Box 0000\nSampletown, TX 00000",
            'Payer contact details' => '1-800-555-0100',
            'Prophylaxis' => '2 per year Last service Jun 1, 2026 Any 6 months',
            'Bitewing X-rays' => '1 per year',
            'Scaling and root planing' => '1 per quadrant per 2 years',
            'Fluoride varnish' => '2 per year Under 19 only',
            'Portal used' => 'Payer website',
            'Pre-authorization' => 'Required over $500',
            'Employee' => $this->employee->name,
        ]);

        foreach (BenefitCategory::cases() as $category) {
            $this->assertStringContainsString("Restrictions and notes: Restriction {$category->value} Note {$category->value}", $text);
        }
    }

    public function test_every_value_in_the_stored_data_is_printed(): void
    {
        $record = $this->createThroughForm($this->fullPayload());
        $text = $this->text((string) $this->openPdf($record)->getContent());

        /** @var array{sections: list<array<string, mixed>>} $data */
        $data = PdfVersion::query()->sole()->data_snapshot_enc;
        $checked = 0;

        foreach ($data['sections'] as $section) {
            $this->assertStringContainsString((string) $section['title'], $text);

            /** @var list<array<string, string|null>> $items */
            $items = $section['fields'] ?? $section['rows'];
            foreach ($items as $item) {
                $line = $section['type'] === 'coverage'
                    ? implode(' ', array_map(fn (?string $v): string => $v ?? 'Not stated', [$item['category'], $item['coverage'], $item['waiting_period'], $item['frequency'], $item['remaining']]))
                    : $item['label'].' '.($item['value'] ?? 'Not stated');
                $this->assertShowsLine($text, $line);
                $checked++;
            }
        }

        // Patient 7, insurance 6, eligibility 10, coverage 8, additional benefits 10,
        // frequency 8, additional fields 2, notes 5, outcome 2.
        $this->assertSame(58, $checked);
    }

    public function test_blank_values_print_not_stated_never_zero(): void
    {
        $record = $this->createThroughForm($this->shortPayload([
            'practice_patient_id' => null,
            'date_of_service' => null,
            'termination_date' => null,
            'individual_deductible' => null,
            'remaining_individual_deductible' => null,
            'rep_name' => null,
            'remarks' => null,
        ]));

        $text = $this->text((string) $this->openPdf($record)->getContent());

        $this->assertShows($text, [
            'Patient ID' => 'Not stated',
            'Date of service' => 'Not stated',
            'Termination date' => 'Not stated',
            'Individual deductible' => 'Not stated',
            'Remaining deductible' => 'Not stated',
            'Insurance representative' => 'Not stated',
            'Additional remarks' => 'Not stated',
        ]);
        $this->assertStringNotContainsString('$0.00', $text);
    }

    public function test_a_failed_verification_pdf_shows_why_it_failed(): void
    {
        $record = $this->createThroughForm($this->shortPayload([
            'status' => 'failed',
            'eligibility_status' => null,
            'failure_reason' => 'payer_unavailable',
            'failure_comment' => 'Phone line was down all afternoon.',
        ]));

        $text = $this->text((string) $this->openPdf($record)->getContent());

        $this->assertShows($text, [
            'Status' => 'Failed',
            'Completed' => 'Not completed',
            'Failure reason' => 'Insurance company unavailable',
            'Comments' => 'Phone line was down all afternoon.',
            'Eligibility status' => 'Not stated',
        ]);
        $this->assertStringContainsString('Status: Failed', $text);
        $this->assertStringNotContainsString('Eligibility:', $text);
    }

    public function test_the_sample_stamp_is_left_off_in_production(): void
    {
        config(['lumora.pdf.sample_stamp' => false]);
        $record = $this->createThroughForm($this->shortPayload());

        $text = $this->text((string) $this->openPdf($record)->getContent());

        $this->assertStringNotContainsString('SAMPLE', $text);
        $this->assertStringContainsString('Avery Testpatient', $text);
    }

    public function test_page_numbers_are_correct_on_a_long_full_form(): void
    {
        $paragraph = trim(str_repeat('The payer read out a long limitation that must be printed in full. ', 28));
        $customFields = [];
        for ($i = 1; $i <= 30; $i++) {
            $customFields[] = ['label' => "Extra detail {$i}", 'value' => $paragraph];
        }

        $record = $this->createThroughForm($this->fullPayload([
            'remarks' => str_repeat('Remark sentence for the long form test. ', 120),
            'exclusions' => $paragraph,
            'custom_fields' => $customFields,
        ]));

        $pages = $this->pages((string) $this->openPdf($record)->getContent());
        $count = count($pages);

        $this->assertGreaterThanOrEqual(4, $count);
        foreach ($pages as $i => $page) {
            $number = $i + 1;
            $this->assertStringContainsString("Page {$number} of {$count}", $page);
            $this->assertStringContainsString($record->record_number.' · PDF v1', $page);
        }

        // The long values are printed in full, not cut off at a page break: the
        // word "printed" appears 28 times in each of the 31 long paragraphs.
        $text = implode(' ', $pages);
        $this->assertSame(31 * 28, substr_count($text, 'printed'));
        $this->assertStringContainsString('Extra detail 30', $text);
    }
}
