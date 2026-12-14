<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Helper;

use PHPForge\Debug\Helper\Text;
use PHPForge\Debug\Tests\Provider\{LineBreakProvider, UrlPathProvider};
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see Text} covering identifiers, Unicode case conversion, line break preservation, and captured URL
 * display.
 *
 * {@see LineBreakProvider} and {@see UrlPathProvider} for test case data providers.
 */
#[Group('helpers')]
final class TextTest extends TestCase
{
    public function testCamel2idConvertsUnderscoresAndCamelCase(): void
    {
        self::assertSame(
            'app-asset-bundle',
            Text::camel2id('App_assetBundle'),
            'Underscores and CamelCase boundaries must use one canonical dash separator.',
        );
    }

    public function testCamel2idLowercasesUnicodeLetters(): void
    {
        self::assertSame(
            'árbol-über',
            Text::camel2id('ÁrbolÜber'),
            'Unicode uppercase letters must be lowercased with multibyte semantics.',
        );
    }
    public function testCamel2idPreservesEmptyInput(): void
    {
        self::assertSame(
            '',
            Text::camel2id(''),
            'Empty input must remain empty.',
        );
    }

    #[DataProviderExternal(LineBreakProvider::class, 'htmlLineBreaks')]
    public function testPreserveHtmlLineBreaksKeepsMarkupAndEncodesLineBreaks(string $html, string $expected): void
    {
        self::assertSame(
            $expected,
            Text::preserveHtmlLineBreaks($html),
            'Markup must stay unescaped with every line break as `&#10;`.',
        );
    }

    #[DataProviderExternal(LineBreakProvider::class, 'lineBreaks')]
    public function testPreserveLineBreaksEscapesTextAndEncodesLineBreaks(string $text, string $expected): void
    {
        self::assertSame(
            $expected,
            Text::preserveLineBreaks($text),
            'Content must be escaped once with every line break as `&#10;`.',
        );
    }

    public function testUniqueKeyReturnsAFreeKeyUnchanged(): void
    {
        self::assertSame(
            'user',
            Text::uniqueKey('user', ['id' => 1, 'User' => 2], 8),
            'Free key must be kept as given.',
        );
    }

    public function testUniqueKeyShortensATakenKeyToFitTheFirstFreeSuffix(): void
    {
        self::assertSame(
            [
                'abcde #2',
                'abcde #3',
                'abcd #10',
                'λλ #2',
            ],
            [
                Text::uniqueKey('abcdefgh', ['abcdefgh' => 1], 8),
                Text::uniqueKey('abcdefgh', ['abcdefgh' => 1, 'abcde #2' => 2], 8),
                Text::uniqueKey(
                    'abcdefgh',
                    [
                        'abcdefgh' => 1,
                        'abcde #2' => 2,
                        'abcde #3' => 3,
                        'abcde #4' => 4,
                        'abcde #5' => 5,
                        'abcde #6' => 6,
                        'abcde #7' => 7,
                        'abcde #8' => 8,
                        'abcde #9' => 9,
                    ],
                    8,
                ),
                Text::uniqueKey('λλλλ', ['λλλλ' => 1], 8),
            ],
            'Suffix must fit the byte limit without splitting a character.',
        );
    }

    public function testUrlToPathKeepsTheCommandLineOfAConsoleRun(): void
    {
        self::assertSame(
            [
                'app:import --force',
                'yii app:import --force',
                'php yii migrate/up',
                '/orders?page=2',
            ],
            [
                Text::urlToPath('app:import --force', 'CONSOLE'),
                Text::urlToPath('yii app:import --force', 'CONSOLE'),
                Text::urlToPath('php yii migrate/up', 'CONSOLE'),
                Text::urlToPath('https://example.test/orders?page=2', 'CONSOLE'),
            ],
            'Command line must stay verbatim; a URL must keep its path only.',
        );
    }

    #[DataProviderExternal(UrlPathProvider::class, 'paths')]
    public function testUrlToPathPreservesCapturedDisplay(string $url, string $expected): void
    {
        self::assertSame(
            $expected,
            Text::urlToPath($url),
            'Captured URL display must match both adapters exactly.',
        );
    }
}
