<?php

declare(strict_types=1);

// CI must run only on an ephemeral host, never on the production Elite host.
if (gethostname() === 'KMJ-elite') {
    throw new RuntimeException('DO_NOT_RUN_OPERATOR_FAIL_CLOSED_TEST_ON_ELITE');
}
$script = __DIR__.'/../../scripts/production/provision-codebridge-license-key.php';
if (! is_file($script)) {
    throw new RuntimeException('MISSING_PROVISIONER');
}
foreach ([
    ['--inspect'],
    ['--apply', 'OWNER_APPROVES_NEW_CODEBRIDGE_PRODUCT_SIGNING_KEY'],
    ['--apply', 'wrong-confirmation'],
    [],
] as $args) {
    $process = proc_open(array_merge([PHP_BINARY, $script], $args), [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('PROVISIONER_PROCESS_UNAVAILABLE');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 2 || $output !== "ELITE_KEY_PROVISION=BLOCKED\nSECRET_OUTPUT=NONE\n"
        || $errors !== '') {
        throw new RuntimeException('KEY_PROVISIONER_NON_ELITE_FAIL_CLOSED');
    }
}
$source = file_get_contents($script);
foreach ([
    "fopen(\$path, 'x+b')",
    "fsync(\$fp)",
    "pg_advisory_xact_lock",
    "PRODUCT_KEY_REGISTRY_MISMATCH",
    "EXISTING_PRODUCT_KEY_REVIEW_REQUIRED",
    "OWNER_APPROVES_NEW_CODEBRIDGE_PRODUCT_SIGNING_KEY",
    "P520_OWNER_LEASE=NOT_CHANGED",
] as $expected) {
    if (! str_contains($source, $expected)) {
        throw new RuntimeException('REQUIRED_FAIL_CLOSED_BOUNDARY_MISSING');
    }
}
echo "CodeBridge Elite key provisioner non-Elite fail-closed: PASS\n";
