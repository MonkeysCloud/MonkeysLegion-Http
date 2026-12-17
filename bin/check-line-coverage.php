<?php

declare(strict_types=1);

$path = $argv[1] ?? '';
$report = $path !== '' ? @simplexml_load_file($path, options: LIBXML_NONET) : false;
$metrics = $report instanceof SimpleXMLElement ? $report->xpath('/coverage/project/metrics') : false;
if ($metrics === false || count($metrics) !== 1) {
    fwrite(STDERR, "Expected exactly one project coverage summary.\n");
    exit(1);
}

$declared = filter_var((string) $metrics[0]['statements'], FILTER_VALIDATE_INT);
$covered = filter_var((string) $metrics[0]['coveredstatements'], FILTER_VALIDATE_INT);
if ($declared === false || $declared <= 0 || $covered === false || $covered < 0 || $covered > $declared) {
    fwrite(STDERR, "Invalid executable line counts in coverage report.\n");
    exit(1);
}

$percent = 100 * $covered / $declared;
printf("Executable line coverage: %.2f%% (%d/%d); minimum 85%%.\n", $percent, $covered, $declared);
exit($percent >= 85 ? 0 : 1);
