<?php

/*
| Test helper for ConcurrentRecordNumberTest: boots the app with the test
| environment it inherits, takes record numbers for one year, each in its
| own transaction, and prints one per line.
|
| Usage: php tests/Support/take-record-numbers.php <count> <year>
*/

use App\Services\Verifications\VerificationNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing')) {
    fwrite(STDERR, "Refusing to run outside the testing environment.\n");
    exit(1);
}

$count = (int) ($argv[1] ?? 1);
$at = CarbonImmutable::create((int) ($argv[2] ?? 2097), 6, 15, 12, 0, 0, 'America/Chicago');
$numbers = app(VerificationNumbers::class);

try {
    for ($i = 0; $i < $count; $i++) {
        echo DB::transaction(fn (): string => $numbers->next($at)), "\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
