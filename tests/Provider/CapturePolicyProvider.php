<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Provider;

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
}
