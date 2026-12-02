<?php

declare(strict_types=1);

$script = __DIR__.'/../../scripts/production/inspect-codebridge-license-elite.php';
if (! is_file($script)) {
    throw new RuntimeException('MISSING_ELITE_DOCTOR');
}
// This test is deliberately executed only on CI's non-Elite ephemeral runner.
// The operator-only diagnostic must fail closed before reading any secret.
if (gethostname() === 'KMJ-elite') {
    throw new RuntimeException('ELITE_HOST_NOT_A_CI_RUNNER');
}
$process = proc_open([PHP_BINARY, $script], [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
], $pipes);
if (! is_resource($process)) {
    throw new RuntimeException('DOCTOR_PROCESS_FAILED');
}
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exit = proc_close($process);
if ($exit !== 2 || $stdout !== "ELITE_HOST=BLOCKED\nROOT_IDENTITY=BLOCKED\nSECRET_OUTPUT=NONE\n"
    && $stdout !== "ELITE_HOST=BLOCKED\nROOT_IDENTITY=PASS\nSECRET_OUTPUT=NONE\n"
    || $stderr !== '') {
    throw new RuntimeException('DOCTOR_FAIL_CLOSED_CONTRACT');
}
echo "CodeBridge Elite license doctor fail-closed: PASS\n";
