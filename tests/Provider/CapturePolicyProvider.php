<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Provider;

use PHPForge\Debug\Capture\CapturePolicy;

use function ini_get;
use function str_repeat;

/**
 * Data provider for {@see \PHPForge\Debug\Tests\Capture\CapturePolicyTest} test cases.
 */
final class CapturePolicyProvider
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function aliases(): array
    {
        return [
            'after the name as sent' => [
                '/a?billing.pin=&page=1&billing_pin=CANARY',
                '/a?billing.pin=%5Bredacted%5D&page=1&billing_pin=%5Bredacted%5D',
            ],
            'before the name as sent' => [
                '/a?billing_pin=CANARY&billing.pin=',
                '/a?billing_pin=%5Bredacted%5D&billing.pin=%5Bredacted%5D',
            ],
            'nested' => [
                '/a?billing.pin[a]=1&billing_pin[b]=CANARY',
                '/a?billing.pin=%5Bredacted%5D&billing_pin[b]=%5Bredacted%5D',
            ],
            'numeric key' => [
                '/a?7[pin]=1&7[name]=CANARY&8=x',
                '/a?7[pin]=%5Bredacted%5D&7[name]=%5Bredacted%5D&8=x',
            ],
            'under another key' => [
                '/a?billing.pin=1&billing_pins=x',
                '/a?billing.pin=%5Bredacted%5D&billing_pins=x',
            ],
            'without the name as sent' => [
                '/a?billing_pin=x',
                '/a?billing_pin=x',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function requestedUrls(): array
    {
        $nested = 'user' . str_repeat('[x]', 12);
        $deep = 'user' . str_repeat('[x]', (int) ini_get('max_input_nesting_level')) . '[password]';

        return [
            'bytes outside a URL' => ["/a?q=caf\xC3\xA9 \xFF", '/a?q=caf%C3%A9%20%FF'],
            'denied key nested deep' => ["/a?{$nested}[password]=secret", "/a?{$nested}[password]=%5Bredacted%5D"],
            'name nested deep' => ["/a?{$nested}=1", "/a?{$nested}=1"],
            'dots in a name' => ['/a?a.b=1', '/a?a.b=1'],
            'empty query' => ['/a?', '/a?'],
            'encoded reserved characters' => ['/a?next=%2Fhome%3Fx%3D1&q=a+b%20c', '/a?next=%2Fhome%3Fx%3D1&q=a+b%20c'],
            'list without indexes' => ['/a?ids[]=1&ids%5B%5D=2', '/a?ids[]=1&ids%5B%5D=2'],
            'name denied once PHP reads it' => ['/a?api.key=secret', '/a?api.key=%5Bredacted%5D'],
            'name without a value' => ['/a?flag&b=', '/a?flag&b='],
            'nested name under a denied one' => ['/a?x=1&token[secret]=1', '/a?x=1&token=%5Bredacted%5D'],
            'name PHP rejects' => ['/a?=secret&x=1', '/a?=%5Bredacted%5D&x=1'],
            'name PHP rejects for its depth' => ["/a?{$deep}=CANARY&x=1", "/a?{$deep}=%5Bredacted%5D&x=1"],
            'name PHP rejects without a value' => ["/a?{$deep}", "/a?{$deep}"],
            'nested name' => ['/a?user[name]=Ada&user[password]=secret', '/a?user[name]=Ada&user[password]=%5Bredacted%5D'],
            'path that reads like a pair' => ['/token=1', '/token=1'],
            'repeated name' => ['/a?x=1&x=2', '/a?x=1&x=2'],
            'value with an equals sign' => ['/a?x=1=2&token=a=b', '/a?x=1=2&token=%5Bredacted%5D'],
        ];
    }

    /**
     * @return array<string, array{CapturePolicy}>
     */
    public static function rules(): array
    {
        return [
            'defaults' => [new CapturePolicy()],
            'keys' => [(new CapturePolicy())->withAdditionalSensitiveKeys(['billing.pin', 'card number', 'filter[pin]'])],
            'patterns' => [new CapturePolicy(sensitiveKeyPatterns: ['~\.pin$~i', '~\[a\]~'])],
            'prefixes' => [new CapturePolicy(sensitiveKeyPrefixes: ['billing.', 'user['])],
        ];
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function separators(): array
    {
        return [
            'both, with a later pair overwriting' => [
                '&;',
                '/a?q=1;user[password]=CANARY;user=visible&x=1',
                '/a?q=1;user[password]=%5Bredacted%5D;user=visible&x=1',
            ],
            'character special in a pattern' => ['&]', '/a?token=CANARY]x=1', '/a?token=%5Bredacted%5D]x=1'],
            'encoded' => ['&;', '/a?x=1%3Btoken%3Da%26b;y=2', '/a?x=1%3Btoken%3Da%26b;y=2'],
            'semicolon, with a denied name inside a denied value' => [
                ';',
                '/a?password=1&api.pin=1;api_pin=CANARY',
                '/a?password=%5Bredacted%5D;api_pin=%5Bredacted%5D',
            ],
            'semicolon, with an alias after an ampersand' => [
                ';',
                '/a?api_pin=CANARY&more=CANARY;x=1&api.pin=1',
                '/a?api_pin=%5Bredacted%5D;x=1&api.pin=%5Bredacted%5D',
            ],
            'semicolon, with an ampersand in the denied value' => [
                ';',
                '/a?password=CAN&ARY;x=1',
                '/a?password=%5Bredacted%5D;x=1',
            ],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function separatorSettings(): array
    {
        return [
            'both' => ['&;'],
            'semicolon' => [';'],
        ];
    }
}
