<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Helper;

use PHPForge\Debug\Helper\Disclosure;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see Disclosure} rendering shared collapsible sections.
 */
#[Group('helpers')]
#[Group('disclosure')]
final class DisclosureTest extends TestCase
{
    public function testHintRendersBothStateLabelsOutsideTheAccessibilityTree(): void
    {
        $hint = Disclosure::hint()->render();

        self::assertSame(
            <<<HTML
            <span class="yii-debug-disclosure-hint" aria-hidden="true"><span data-yii-debug-hint="collapsed">click to expand</span><span data-yii-debug-hint="expanded">click to collapse</span></span>
            HTML,
            $hint,
            'Hint must stay outside the accessibility tree.',
        );
    }

    public function testRenderCanOpenTheDisclosureInitially(): void
    {
        self::assertStringStartsWith(
            '<details class="yii-debug-disclosure" open>',
            Disclosure::render('Payload', 'Body', true),
            'Callers must be able to reveal useful disclosure content by default.',
        );
    }

    public function testRenderEncodesTitleAndKeepsBodyMarkup(): void
    {
        $html = Disclosure::render('<Payload>', '<pre>raw</pre>');

        self::assertSame(
            <<<HTML
            <details class="yii-debug-disclosure">
            <summary class="yii-debug-disclosure-summary">
            <span class="yii-debug-disclosure-title">&lt;Payload&gt;</span><span class="yii-debug-disclosure-hint" aria-hidden="true"><span data-yii-debug-hint="collapsed">click to expand</span><span data-yii-debug-hint="expanded">click to collapse</span></span>
            </summary><div class="yii-debug-disclosure-body">
            <pre>raw</pre>
            </div>
            </details>
            HTML,
            $html,
            'Disclosure must not render empty body.',
        );
    }

    public function testRenderShowsTheCountAfterTheTitle(): void
    {
        self::assertStringContainsString(
            '<span class="yii-debug-disclosure-title">&lt;Rows&gt; <span class="yii-debug-section-count">0</span></span>',
            Disclosure::render('<Rows>', 'Body', count: 0),
            'An empty set must still show its tally.',
        );
    }
}
