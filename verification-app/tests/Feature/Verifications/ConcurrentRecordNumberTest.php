<?php

namespace Tests\Feature\Verifications;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Several processes taking record numbers at the same moment never get the
 * same one. This runs real separate PHP processes against the test
 * database, so it can't use a wrapping test transaction; it uses a year no
 * other test uses and removes its sequence row afterwards.
 */
class ConcurrentRecordNumberTest extends TestCase
{
    private const YEAR = 2097;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate', ['--force' => true]);
        DB::table('verification_number_sequences')->where('year', self::YEAR)->delete();
    }

    protected function tearDown(): void
    {
        DB::table('verification_number_sequences')->where('year', self::YEAR)->delete();

        parent::tearDown();
    }

    public function test_numbers_taken_at_the_same_moment_are_unique(): void
    {
        $processes = 4;
        $each = 25;
        $script = base_path('tests/Support/take-record-numbers.php');
        $running = [];

        for ($i = 0; $i < $processes; $i++) {
            $process = proc_open(
                [PHP_BINARY, $script, (string) $each, (string) self::YEAR],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
            );
            $this->assertIsResource($process);
            $running[] = [$process, $pipes];
        }

        $numbers = [];
        foreach ($running as [$process, $pipes]) {
            $output = (string) stream_get_contents($pipes[1]);
            $errors = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($process), "Worker failed: {$errors}");
            array_push($numbers, ...array_filter(explode("\n", trim($output))));
        }

        $this->assertCount($processes * $each, $numbers);
        $this->assertCount($processes * $each, array_unique($numbers), 'Two processes got the same record number.');
        sort($numbers);
        $this->assertSame(sprintf('VER-%d-%06d', self::YEAR, 1), $numbers[0]);
        $this->assertSame(sprintf('VER-%d-%06d', self::YEAR, $processes * $each), end($numbers));
        $this->assertSame($processes * $each, (int) DB::table('verification_number_sequences')->where('year', self::YEAR)->value('last_number'));
    }
}
