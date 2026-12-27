<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Provider;

/**
 * Data provider for {@see \PHPForge\Debug\Tests\PhpInfo\PhpInfoReportTest} test cases.
 *
 * Provides the reports PHP prints for one nested form under each kind of server API.
 */
final class PhpInfoReportProvider
{
    /**
     * @return array<string, array{string}>
     */
    public static function reports(): array
    {
        $html = <<<'HTML'
            <h2>PHP Variables</h2>
            <table>
            <tr class="h"><th>Variable</th><th>Value</th></tr>
            <tr><td class="e">$_POST['profile']</td><td class="v"><pre>Array
            (
                [account] =&gt; Array
                    (
                        [password] =&gt; nested-secret
                    )
            )
            </pre></td></tr>
            </table><h2>PHP License</h2>
            <table><tr class="v"><td>License</td></tr></table>
            HTML;

        return [
            'html' => [$html],
            'text' => ["phpinfo()\nPHP Version => 8.3.0\n"],
        ];
    }
}
