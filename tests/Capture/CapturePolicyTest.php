<?php

declare(strict_types=1);

namespace PHPForge\Debug\Tests\Capture;

use InvalidArgumentException;
use PHPForge\Debug\Capture\CapturePolicy;
use PHPForge\Debug\Exception\Message;
use PHPForge\Debug\Helper\SensitiveDataRedactor;
use PHPForge\Debug\Tests\Provider\CapturePolicyProvider;
use PHPForge\Debug\Tests\Support\ParsedUrlRedactor;
use PHPUnit\Framework\Attributes\{DataProviderExternal, Group};
use PHPUnit\Framework\TestCase;
use Xepozz\InternalMocker\MockerState;

use function dirname;
use function proc_close;
use function proc_open;
use function stream_get_contents;

use const PHP_BINARY;

/**
 * Unit tests for {@see CapturePolicy} covering default redaction and persistent-body limits.
 */
#[Group('capture')]
final class CapturePolicyTest extends TestCase
{
    public function testConstructorAcceptsTheSmallestPositiveBodyLimit(): void
    {
        self::assertSame(
            [
                'decoded' => null,
                'raw' => 'a',
            ],
            (new CapturePolicy(maxBodyBytes: 1))->redactBody('a', null),
            'A one-byte body limit must remain valid.',
        );
    }

    public function testMaxBodyBytesReturnsTheConfiguredPersistentLimit(): void
    {
        self::assertSame(
            123,
            (new CapturePolicy(maxBodyBytes: 123))->maxBodyBytes(),
            'Adapters must be able to bound stream reads before applying the persistent-body policy.',
        );
    }

    public function testPolicyDefaultPatternsAreSegmentAwareAndCanBeDisabled(): void
    {
        $defaultPolicy = new CapturePolicy();
        $exactOnlyPolicy = new CapturePolicy(sensitiveKeyPatterns: []);

        self::assertTrue(
            $defaultPolicy->isSensitiveKey('MY_APP_PASSWORD'),
            'Default policy patterns must cover segmented environment credential keys.',
        );
        self::assertFalse(
            $defaultPolicy->isSensitiveKey('tokenizer'),
            'Default patterns must not redact safe words that merely contain a credential substring.',
        );
        self::assertFalse(
            $exactOnlyPolicy->isSensitiveKey('MY_APP_PASSWORD'),
            'An explicit empty pattern list must preserve an exact-key-only policy.',
        );
        self::assertTrue(
            $exactOnlyPolicy->isSensitiveKey('password'),
            'Disabling patterns must retain the configured exact keys.',
        );
    }

    public function testPolicySupportsAdditivePrefixesAndPatternsAcrossRepresentations(): void
    {
        $policy = new CapturePolicy(
            sensitiveKeys: [],
            sensitiveKeyPrefixes: ['private_'],
            sensitiveKeyPatterns: ['~^credential-\d+$~i'],
        );

        self::assertSame(
            [
                'private_key' => SensitiveDataRedactor::PLACEHOLDER,
                'credential-42' => SensitiveDataRedactor::PLACEHOLDER,
                'public_key' => 'visible',
            ],
            $policy->redact(
                [
                    'private_key' => 'one',
                    'credential-42' => 'two',
                    'public_key' => 'visible',
                ],
            ),
            'Policy prefix and pattern rules must apply to decoded value trees.',
        );
        self::assertSame(
            'private_key=[redacted]; credential-42: [redacted]; public_key=visible',
            $policy->redactText('private_key=one; credential-42: two; public_key=visible'),
            'Policy prefix and pattern rules must apply to opaque assignment text.',
        );
        self::assertSame(
            '/callback?private_code=%5Bredacted%5D&public=visible',
            $policy->redactUrl('/callback?private_code=secret&public=visible'),
            'Policy prefix rules must apply to parsed URL query keys.',
        );
    }

    public function testPolicySupportsAnEmptySensitiveKeyList(): void
    {
        self::assertSame(
            '=visible',
            (new CapturePolicy([]))->redactText('=visible'),
            'An explicitly empty key list must disable assignment redaction.',
        );
    }

    public function testPolicySupportsAnExplicitSensitiveKeyList(): void
    {
        $policy = new CapturePolicy(['private']);

        self::assertSame(
            [
                'private' => SensitiveDataRedactor::PLACEHOLDER,
                'password' => 'visible',
            ],
            $policy->redact(['private' => 'secret', 'password' => 'visible']),
            'An explicit policy must replace the default key list.',
        );
        self::assertTrue(
            $policy->isSensitiveKey('PRIVATE'),
            'Policy key checks must ignore case.',
        );
        self::assertFalse(
            $policy->isSensitiveKey('password'),
            'Explicit policy keys must replace defaults.',
        );
        self::assertSame(
            'privateXkey=visible; private.key=[redacted]',
            (new CapturePolicy(['private.key']))->redactText('privateXkey=visible; private.key=secret'),
            'Regular-expression characters in configured keys must be matched literally.',
        );
    }

    public function testPolicyWithAnExplicitKeyListAndNoPatternsMatchesMixedCaseKeys(): void
    {
        self::assertSame(
            [
                'AUTHKEY' => SensitiveDataRedactor::PLACEHOLDER,
                'safe' => 'keep',
            ],
            (new CapturePolicy(sensitiveKeyPatterns: []))->redact(['AUTHKEY' => 'sample', 'safe' => 'keep']),
            "A mixed-case default key such as 'authKey' must match in any case without patterns.",
        );
    }

    public function testPolicyWithAnExplicitKeyListReplacesTheDefaultsCaseInsensitively(): void
    {
        self::assertSame(
            [
                'MEMBER' => SensitiveDataRedactor::PLACEHOLDER,
                'password' => 'visible',
            ],
            (new CapturePolicy(sensitiveKeys: ['member']))->redact(['MEMBER' => 'sample', 'password' => 'visible']),
            'A custom key list must replace, not extend, the defaults and ignore key case.',
        );
    }

    public function testRedactBodyCutsValidUtf8AtACharacterBoundaryAndBinaryAtTheByteLimit(): void
    {
        self::assertSame(
            [
                'decoded' => null,
                'raw' => SensitiveDataRedactor::TRUNCATED,
            ],
            (new CapturePolicy(maxBodyBytes: 1))->redactBody('é', null),
            'A character wider than the limit must be dropped whole.',
        );
        self::assertSame(
            [
                'decoded' => null,
                'raw' => 'aé' . SensitiveDataRedactor::TRUNCATED,
            ],
            (new CapturePolicy(maxBodyBytes: 3))->redactBody('aéb', null),
            'A character ending exactly at the limit must be kept.',
        );
        self::assertSame(
            [
                'decoded' => null,
                'raw' => 'a' . SensitiveDataRedactor::TRUNCATED,
            ],
            (new CapturePolicy(maxBodyBytes: 2))->redactBody('aéb', null),
            'A character crossing the limit must be dropped.',
        );
        self::assertSame(
            [
                'decoded' => null,
                'raw' => "\xFF" . SensitiveDataRedactor::TRUNCATED,
            ],
            (new CapturePolicy(maxBodyBytes: 1))->redactBody("\xFF\xFE", null),
            'A binary body must be cut at the exact byte limit.',
        );
    }

    public function testRedactBodyKeepsDecodedStringLeavesWhenNoRuleSourceIsConfigured(): void
    {
        $policy = new CapturePolicy(sensitiveKeys: [], sensitiveKeyPrefixes: [], sensitiveKeyPatterns: []);

        self::assertSame(
            [
                'decoded' => ['note' => 'password=visible'],
                'raw' => '{"note":"password=visible"}',
            ],
            $policy->redactBody('{"note":"password=visible"}', ['note' => 'password=visible']),
            'Disabled rules must leave both representations untouched.',
        );
    }

    public function testRedactBodyNormalizesAnObjectWithoutKeepingItsRawForm(): void
    {
        $fields = ['pages' => [7 => 'visible']];

        self::assertSame(
            [
                'decoded' => $fields,
                'raw' => SensitiveDataRedactor::PLACEHOLDER,
            ],
            (new CapturePolicy())->redactBody('{"pages":{"7":"visible"}}', (object) $fields),
            'A change of representation must suppress the raw body even when all fields are safe.',
        );
    }

    public function testRedactBodyRedactsDecodedStringLeavesInBothRepresentations(): void
    {
        $policy = new CapturePolicy();

        self::assertSame(
            [
                'decoded' => [
                    'note' => 'password=[redacted]',
                    'nested' => [
                        'line' => 'token: [redacted]',
                        'count' => 2,
                    ],
                ],
                'raw' => SensitiveDataRedactor::PLACEHOLDER,
            ],
            $policy->redactBody(
                '{"note":"password=SAMPLE","nested":{"line":"token: NESTED","count":2}}',
                [
                    'note' => 'password=SAMPLE',
                    'nested' => [
                        'line' => 'token: NESTED',
                        'count' => 2,
                    ],
                ],
            ),
            'A secret inside an ordinary field must be masked at any depth and suppress the raw body.',
        );
        self::assertSame(
            [
                'decoded' => ['note' => 'password=[redacted]'],
                'raw' => SensitiveDataRedactor::PLACEHOLDER,
            ],
            $policy->redactBody('{"note":"password=SAMPLE"}', (object) ['note' => 'password=SAMPLE']),
            'Decoded objects must receive the same string-leaf redaction.',
        );
        self::assertSame(
            [
                'decoded' => 'password=[redacted]',
                'raw' => SensitiveDataRedactor::PLACEHOLDER,
            ],
            $policy->redactBody('"password=CANARY"', 'password=CANARY'),
            'A decoded scalar string must be masked and suppress the raw body.',
        );
        self::assertSame(
            [
                'decoded' => 'plain text',
                'raw' => '"plain text"',
            ],
            $policy->redactBody('"plain text"', 'plain text'),
            'A safe decoded string must keep its raw body.',
        );
    }

    public function testRedactBodySanitizesObjectsAndOpaqueAssignments(): void
    {
        $policy = new CapturePolicy();

        self::assertSame(
            [
                'decoded' => ['password' => SensitiveDataRedactor::PLACEHOLDER],
                'raw' => SensitiveDataRedactor::PLACEHOLDER,
            ],
            $policy->redactBody('{"password":"object-secret"}', (object) ['password' => 'object-secret']),
            'Decoded objects must be normalized and redacted before persistence.',
        );
        self::assertSame(
            'password=[redacted]',
            $policy->redactBody('password=opaque-secret', null)['raw'],
            'Opaque assignment bodies must receive best-effort text redaction.',
        );
    }

    public function testRedactBodySuppressesRawSecretsAndPreservesSafeDecodedData(): void
    {
        $policy = new CapturePolicy();

        self::assertSame(
            [
                'decoded' => ['password' => SensitiveDataRedactor::PLACEHOLDER],
                'raw' => SensitiveDataRedactor::PLACEHOLDER,
            ],
            $policy->redactBody('password=secret', ['password' => 'secret']),
            'A redacted decoded body must not retain its raw secret.',
        );
        self::assertSame(
            ['decoded' => ['page' => 1], 'raw' => 'page=1'],
            $policy->redactBody('page=1', ['page' => 1]),
            'A safe decoded body may retain its bounded raw form.',
        );
        self::assertSame(
            [
                'decoded' => ['page' => '1'],
                'raw' => SensitiveDataRedactor::PLACEHOLDER,
            ],
            $policy->redactBody('page=1&token=secret', ['page' => '1']),
            'A raw secret the decoded body does not show must still suppress the raw body.',
        );
    }

    public function testRedactBodyTruncatesOpaqueBodiesAtTheByteLimit(): void
    {
        self::assertSame(
            [
                'decoded' => null,
                'raw' => 'abc' . SensitiveDataRedactor::TRUNCATED,
            ],
            (new CapturePolicy(maxBodyBytes: 3))->redactBody('abcdef', null),
            'Opaque bodies must be truncated at the configured byte limit.',
        );
        self::assertSame(
            [
                'decoded' => null,
                'raw' => 'abc',
            ],
            (new CapturePolicy(maxBodyBytes: 3))->redactBody('abc', null),
            'A body exactly at the byte limit must not be truncated.',
        );
        self::assertSame(
            ['decoded' => null, 'raw' => str_repeat('a', 65_536) . SensitiveDataRedactor::TRUNCATED],
            (new CapturePolicy())->redactBody(str_repeat('a', 65_537), null),
            'The default body limit must remain exactly 65,536 bytes.',
        );
    }

    public function testRedactTextAppliesPatternRulesWhenPatternsAreTheOnlyConfiguredSource(): void
    {
        $policy = new CapturePolicy(
            sensitiveKeys: [],
            sensitiveKeyPatterns: ['~^secret-word$~i'],
        );

        self::assertSame(
            'secret-word=[redacted]; plain-word=visible',
            $policy->redactText('secret-word=hidden; plain-word=visible'),
            'A pattern-only rule set must keep assignment redaction active.',
        );
    }

    public function testRedactTextAppliesPrefixRulesWhenPrefixesAreTheOnlyConfiguredSource(): void
    {
        $policy = new CapturePolicy(
            sensitiveKeys: [],
            sensitiveKeyPrefixes: ['private_'],
            sensitiveKeyPatterns: [],
        );

        self::assertSame(
            'private_key=[redacted]; public_key=visible',
            $policy->redactText('private_key=secret; public_key=visible'),
            'A prefix-only rule set must keep assignment redaction active.',
        );
    }

    public function testRedactTextAppliesRedactionWhenEveryRuleSourceIsConfigured(): void
    {
        $policy = new CapturePolicy(
            sensitiveKeys: ['password'],
            sensitiveKeyPrefixes: ['private_'],
            sensitiveKeyPatterns: ['~^credential-\d+$~'],
        );

        self::assertSame(
            'password=[redacted]; private_token=[redacted]; credential-7: [redacted]; public=visible',
            $policy->redactText('password=one; private_token=two; credential-7: three; public=visible'),
            'Exact, prefix, and pattern rules must redact concurrently.',
        );
    }

    public function testRedactTextDoesNotExposeAnEarlySecretAheadOfManyLaterAssignments(): void
    {
        $assignments = ['password=early-secret'];

        for ($index = 0; $index < 5_001; $index++) {
            $assignments[] = "safe_{$index}=visible";
        }

        $redacted = (new CapturePolicy())->redactText(implode(';', $assignments));

        self::assertStringStartsWith(
            'password=[redacted];safe_0=visible',
            $redacted,
            'The first assignment must carry the `[redacted]` marker.',
        );
        self::assertStringNotContainsString(
            'early-secret',
            $redacted,
            'The plaintext secret must not survive sanitization.',
        );
    }

    public function testRedactTextDoesNotExposeLateSecretsAfterManyAssignments(): void
    {
        $assignments = [];

        for ($index = 0; $index < 10_001; $index++) {
            $assignments[] = "safe_{$index}=visible";
        }

        $assignments[] = 'MY_APP_PASSWORD=late-secret';

        self::assertStringEndsWith(
            'MY_APP_PASSWORD=[redacted]',
            (new CapturePolicy())->redactText(implode(';', $assignments)),
            'Text redaction must not inherit the nested-value node budget and expose a late credential assignment.',
        );
    }

    public function testRedactTextMasksCookieAndAuthorizationHeadersUpToTheEndOfTheLine(): void
    {
        $policy = new CapturePolicy();

        self::assertSame(
            "Cookie: [redacted]\nAccept: text/html",
            $policy->redactText("Cookie: id=alpha; theme=beta\nAccept: text/html"),
            'Every pair of a cookie header must be masked.',
        );
        self::assertSame(
            "Set-Cookie: [redacted]\r\nHTTP_COOKIE=[redacted]",
            $policy->redactText("Set-Cookie: id=alpha; Path=/\r\nHTTP_COOKIE=id=alpha; theme=beta"),
            'Prefixed cookie names must be masked up to the line break.',
        );
        self::assertSame(
            'Proxy-Authorization: [redacted]',
            $policy->redactText('Proxy-Authorization: Digest username="u", response="r"'),
            'Every parameter of an authorization header must be masked.',
        );
        self::assertSame(
            'mycookie=[redacted]; theme=beta; cookie_path=[redacted]; next=kept',
            (new CapturePolicy(['mycookie', 'cookie_path']))->redactText(
                'mycookie=alpha; theme=beta; cookie_path=/; next=kept',
            ),
            'Only complete cookie header names may extend the value to the line break.',
        );
    }

    public function testRedactTextMasksQuotedValuesUpToTheirClosingQuote(): void
    {
        $policy = new CapturePolicy();

        self::assertSame(
            '{"password":"[redacted]","ok":1}',
            $policy->redactText('{"password":"alpha,beta","ok":1}'),
            'A delimiter inside a quoted value must not end it.',
        );
        self::assertSame(
            '{"password":"[redacted]","ok":1}',
            $policy->redactText('{"password":"al\"pha,\\\\","ok":1}'),
            'Escaped quotes and backslashes must stay inside the value.',
        );
        self::assertSame(
            "password='[redacted]' next=kept",
            $policy->redactText("password='alpha;beta' next=kept"),
            'Single-quoted values must be masked up to their closing quote.',
        );
        self::assertSame(
            "password=[redacted]\nnext=kept",
            $policy->redactText("password=\"alpha,beta\nnext=kept"),
            'An unterminated quoted value must be masked up to the line break.',
        );
        self::assertSame(
            'password=[redacted]',
            $policy->redactText('password="alpha\\'),
            'A trailing escape must not reach past the end of the text.',
        );
        self::assertSame(
            'password="[redacted]"; next=kept',
            $policy->redactText('password=""; next=kept'),
            'An empty quoted value must still carry the marker.',
        );
    }

    public function testRedactTextPreservesSensitiveLookingAssignmentsWhenNoRuleSourceIsConfigured(): void
    {
        $policy = new CapturePolicy(sensitiveKeys: [], sensitiveKeyPrefixes: [], sensitiveKeyPatterns: []);

        self::assertSame(
            'password=secret; Authorization: Bearer credential',
            $policy->redactText('password=secret; Authorization: Bearer credential'),
            'An all-empty rule set must disable assignment redaction.',
        );
    }

    public function testRedactTextSanitizesAssignmentsWithoutMatchingSuffixes(): void
    {
        $policy = new CapturePolicy();

        self::assertSame(
            'Failure: password=[redacted]; Authorization: [redacted]',
            $policy->redactText('Failure: password=secret; Authorization: Bearer credential'),
            'Diagnostic assignments must retain their key while removing the value.',
        );
        self::assertSame(
            'tokenSuffix=visible',
            $policy->redactText('tokenSuffix=visible'),
            'Sensitive keys must not match longer suffix keys.',
        );
    }

    public function testRedactTextSuppressesTextThePatternCannotParse(): void
    {
        $limit = ini_get('pcre.backtrack_limit');

        ini_set('pcre.backtrack_limit', '1');

        try {
            $redacted = (new CapturePolicy())->redactText('password=CANARY ' . str_repeat('a', 2_000));
        } finally {
            ini_set('pcre.backtrack_limit', (string) $limit);
        }

        self::assertSame(
            SensitiveDataRedactor::PLACEHOLDER,
            $redacted,
            'Unparsable text must be replaced as a whole.',
        );
    }

    public function testRedactUrlChecksQueryKeysBeforePhpCanonicalizesThem(): void
    {
        $policy = (new CapturePolicy())->withAdditionalSensitiveKeys(['billing.pin', 'card number']);

        self::assertSame(
            '/pay?billing.pin=%5Bredacted%5D&page=1&a.b=kept#done',
            $policy->redactUrl('/pay?billing.pin=CANARY&page=1&a.b=kept#done'),
            'A dotted key must be checked as sent.',
        );
        self::assertSame(
            '/pay?billing.pin=%5Bredacted%5D&billing.pin=%5Bredacted%5D',
            $policy->redactUrl('/pay?billing%2Epin=ONE&billing.pin=TWO'),
            'Encoded and repeated spellings must be masked.',
        );
        self::assertSame(
            '/pay?billing.pin=%5Bredacted%5D&card+number=%5Bredacted%5D',
            $policy->redactUrl('/pay?billing.pin[last]=1234&card+number=5555'),
            'Nested values and spaces encoded as plus signs must be masked.',
        );
        self::assertSame(
            '/pay?page=1&filter[pin]=%5Bredacted%5D',
            $policy->withAdditionalSensitiveKeys(['filter[pin]'])->redactUrl('/pay?page=1&filter[pin]=1234'),
            'A bracketed name must be checked as sent.',
        );
        self::assertSame(
            '/pay?billing.pin=%5Bredacted%5D&&page=1',
            $policy->redactUrl('/pay?billing.pin&&page=1'),
            'A key without a value and an empty pair must be handled.',
        );
        self::assertSame(
            '/pay?user[password]=%5Bredacted%5D&user[name]=kept',
            $policy->redactUrl('/pay?user[password]=CANARY&user[name]=kept'),
            'Nested keys must keep their recursive redaction.',
        );
    }

    /**
     * @param CapturePolicy $policy Policy whose rules are compared.
     */
    #[DataProviderExternal(CapturePolicyProvider::class, 'rules')]
    public function testRedactUrlHidesEveryValueTheParsedQueryHid(CapturePolicy $policy): void
    {
        self::assertSame(
            [],
            (new ParsedUrlRedactor($policy))->exposed('&'),
            'Keeping the URL as requested must not show a value that was hidden.',
        );
    }

    /**
     * @param string $separators Separators PHP accepts.
     */
    #[DataProviderExternal(CapturePolicyProvider::class, 'separatorSettings')]
    public function testRedactUrlHidesEveryValueTheParsedQueryHidWithOtherSeparators(string $separators): void
    {
        $process = proc_open(
            [
                PHP_BINARY,
                '-d',
                "arg_separator.input={$separators}",
                dirname(__DIR__) . '/Support/compare-url-redaction.php',
            ],
            [
                1 => [
                    'pipe',
                    'w',
                ],
            ],
            $pipes,
        );

        self::assertIsResource($process, 'The comparison must start.');

        $output = stream_get_contents($pipes[1] ?? self::fail('The comparison must write its result.'));

        proc_close($process);

        self::assertSame(
            "compared {$separators} /a?q=1&password=%5Bredacted%5D;x=1",
            $output,
            'Keeping the URL as requested must not show a value that was hidden.',
        );
    }

    /**
     * @param string $url Requested URL.
     * @param string $expected URL shown by the debugger.
     */
    #[DataProviderExternal(CapturePolicyProvider::class, 'aliases')]
    public function testRedactUrlHidesTheNamesPhpReadsAsADeniedOne(string $url, string $expected): void
    {
        self::assertSame(
            $expected,
            (new CapturePolicy())->withAdditionalSensitiveKeys(['billing.pin', '7[pin]'])->redactUrl($url),
            'A name denied as sent must deny every name PHP reads as the same key.',
        );
    }

    public function testRedactUrlKeepsNumericQueryKeysWhileRedactingSensitiveOnes(): void
    {
        self::assertSame(
            '/orders?123=first&password=%5Bredacted%5D&7[token]=%5Bredacted%5D',
            (new CapturePolicy())->redactUrl('/orders?123=first&password=second&7[token]=third'),
            'Numeric query keys must be checked like any other key without stopping the redaction.',
        );
    }

    /**
     * @param string $url Requested URL.
     * @param string $expected URL shown by the debugger.
     */
    #[DataProviderExternal(CapturePolicyProvider::class, 'requestedUrls')]
    public function testRedactUrlKeepsTheUrlAsRequested(string $url, string $expected): void
    {
        self::assertSame(
            $expected,
            (new CapturePolicy())->redactUrl($url),
            'Only denied values may change.',
        );
    }

    public function testRedactUrlSanitizesQueryValuesAndPreservesFragments(): void
    {
        $policy = new CapturePolicy();

        self::assertSame(
            'https://example.test/path',
            $policy->redactUrl('https://example.test/path'),
            'A URL without a query must stay unchanged.',
        );
        self::assertSame(
            'https://example.test/path?page=1&token=%5Bredacted%5D#result',
            $policy->redactUrl('https://example.test/path?page=1&token=secret#result'),
            'Sensitive query values must be redacted while the fragment is preserved.',
        );
        self::assertSame(
            'https://example.test/path?page=1#result',
            $policy->redactUrl('https://example.test/path?page=1#result'),
            'A fragment must not become part of a safe query value.',
        );
    }

    /**
     * @param string $separators Separators PHP accepts.
     * @param string $url Requested URL.
     * @param string $expected URL shown by the debugger.
     */
    #[DataProviderExternal(CapturePolicyProvider::class, 'separators')]
    public function testRedactUrlSplitsTheQueryWherePhpDoes(string $separators, string $url, string $expected): void
    {
        MockerState::addCondition(
            'PHPForge\\Debug\\Capture',
            'ini_get',
            ['arg_separator.input'],
            $separators,
        );

        self::assertSame(
            $expected,
            (new CapturePolicy())->withAdditionalSensitiveKeys(['api.pin'])->redactUrl($url),
            'Every pair must be checked and every separator kept.',
        );
    }

    public function testThrowInvalidArgumentExceptionForAnEmptySensitiveKeyPrefix(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            Message::SENSITIVE_KEY_PREFIX_EMPTY->getMessage(),
        );

        new CapturePolicy(sensitiveKeyPrefixes: ['']);
    }

    public function testThrowInvalidArgumentExceptionForAnInvalidSensitiveKeyPattern(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            Message::SENSITIVE_KEY_PATTERN_INVALID->getMessage('invalid'),
        );

        new CapturePolicy(sensitiveKeyPatterns: ['invalid']);
    }

    public function testThrowInvalidArgumentExceptionWhenMaxBodyBytesIsNotPositive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            Message::BODY_SIZE_INVALID->getMessage(),
        );

        new CapturePolicy(maxBodyBytes: 0);
    }

    public function testWithAdditionalSensitiveKeysExtendsTheDefaultListAndKeepsPatternRules(): void
    {
        $policy = new CapturePolicy();

        $extended = $policy->withAdditionalSensitiveKeys(['queueSecret', 'jobPayload']);

        self::assertTrue(
            $extended->isSensitiveKey('queueSecret'),
            'First additional key must be denied.',
        );
        self::assertTrue(
            $extended->isSensitiveKey('jobPayload'),
            'Every additional key must be denied, not only the first.',
        );
        self::assertTrue(
            $extended->isSensitiveKey('cookie'),
            'Configured exact keys must survive.',
        );
        self::assertTrue(
            $extended->isSensitiveKey('MY_APP_PASSWORD'),
            'Segment-aware defaults must survive the wider key list.',
        );
        self::assertFalse(
            $policy->isSensitiveKey('queueSecret'),
            'Source policy must stay unchanged.',
        );
    }

    public function testWithAdditionalSensitiveKeysPreservesLimitsPrefixesAndDisabledPatterns(): void
    {
        $policy = new CapturePolicy(
            sensitiveKeys: [],
            maxBodyBytes: 3,
            sensitiveKeyPrefixes: ['private_'],
            sensitiveKeyPatterns: [],
        );

        $extended = $policy->withAdditionalSensitiveKeys(['queueSecret']);

        self::assertSame(
            3,
            $extended->maxBodyBytes(),
            'Byte limit must carry over.',
        );
        self::assertTrue(
            $extended->isSensitiveKey('private_key'),
            'Prefix rules must carry over.',
        );
        self::assertFalse(
            $extended->isSensitiveKey('MY_APP_PASSWORD'),
            'Disabled patterns must stay disabled.',
        );
    }
}
