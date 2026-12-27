<?php

declare(strict_types=1);

/**
 * Prints the values that `CapturePolicy` shows although version `0.3.1` hid them, for the separators this process accepts.
 *
 * `arg_separator.input` can only be set when PHP starts, so the test runs this file in a process of its own.
 */

use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Tests\Provider\CapturePolicyProvider;
use PHPForge\Debug\Tests\Support\ParsedUrlRedactor;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$accepted = (string) ini_get('arg_separator.input');
$separators = str_split($accepted);

foreach (CapturePolicyProvider::rules() as [$policy]) {
    foreach ($separators as $separator) {
        echo implode("\n", (new ParsedUrlRedactor($policy))->exposed($separator));
    }
}

echo "compared {$accepted} ", (new CapturePolicy())->redactUrl('/a?q=1&password=CANARY;x=1');
