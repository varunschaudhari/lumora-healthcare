<?php

/*
| CI helper: turns the failures in a PHPUnit JUnit report into GitHub
| Actions error annotations, so a failing test's name and message can be read
| on the run's summary page (and through the public API) without opening the
| full log. Test data is fake, so messages hold no patient information.
|
| Usage: php tests/Support/junit-annotations.php storage/logs/junit.xml
*/

$path = $argv[1] ?? '';
if (! is_file($path)) {
    fwrite(STDERR, "No JUnit report at {$path}.\n");
    exit(0);
}

$escape = fn (string $text): string => str_replace(['%', "\r", "\n"], ['%25', '%0D', '%0A'], $text);
$xml = simplexml_load_file($path);
$shown = 0;

foreach ($xml !== false ? $xml->xpath('//testcase[failure or error]') : [] as $case) {
    $problem = $case->failure ?? $case->error;
    $title = $case['class'].'::'.$case['name'];
    $message = mb_substr(trim((string) $problem), 0, 3000);
    // Paths relative to the repository root, so GitHub can link to the line.
    $file = 'verification-app/'.ltrim(str_replace(getcwd(), '', (string) $case['file']), '/');
    echo '::error file='.$escape($file).',line='.(int) $case['line'].',title='.$escape($title).'::'.$escape($message)."\n";

    // GitHub shows at most 10 error annotations per step.
    if (++$shown === 10) {
        break;
    }
}
