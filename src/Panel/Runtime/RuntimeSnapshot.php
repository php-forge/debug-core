<?php

declare(strict_types=1);

namespace PHPForge\Debug\Panel\Runtime;

use PHPForge\Debug\Helper\Coerce;
use PHPForge\Debug\Storage\{ArrayPayloadSnapshot, PanelSnapshot};

use function base64_encode;
use function explode;
use function in_array;
use function is_array;
use function is_int;

/**
 * Canonical Runtime panel snapshot.
 *
 * Adapters capture the payload with these keys; a missing key reads as not recorded:
 * - `php`: `version`, `sapi`, `zts`, `pid`, `memoryUsage`, `memoryPeak`, `memoryLimit`, `opcache`, `jit`, `preload`.
 * - `server`: `software`, `protocol`, `secure`.
 * - `environment`: allowed environment variables, `null` for an unset one.
 * - `name`, `version`, `logo`, `worker`, `stats`, `sections`, `own`, `tables`, `problems`: as returned by
 *   {@see RuntimeReport::data()}.
 */
final readonly class RuntimeSnapshot implements PanelSnapshot
{
    use ArrayPayloadSnapshot;

    /**
     * Display names of the server APIs shipped with PHP, which name the runtime better than the server in front of it.
     *
     * @var array<string, string>
     */
    private const array SAPI_NAMES = [
        'apache2handler' => 'Apache module',
        'cgi-fcgi' => 'PHP CGI',
        'cli' => 'PHP CLI',
        'cli-server' => 'PHP built-in server',
        'fpm-fcgi' => 'PHP-FPM',
    ];

    /**
     * Returns the captured runtime payload.
     *
     * @return array<array-key, mixed> Captured PHP, server, worker, and contributed data.
     */
    public function data(): array
    {
        return $this->values();
    }

    /**
     * Returns whether the process that served the request also serves later ones.
     *
     * @return bool `true` for a worker; `false` when the runtime starts the script for every request.
     */
    public function isWorker(): bool
    {
        return ($this->values()['worker'] ?? null) === true;
    }

    /**
     * Returns the logo of the runtime as the source of an image element.
     *
     * The contributed SVG is third-party markup, so never write it to a page: a browser that loads it as an image runs
     * no script in it and requests no other resource.
     *
     * @return string|null `data:` URI of the logo, or `null` when none was contributed.
     */
    public function logo(): string|null
    {
        $svg = Coerce::string($this->values()['logo'] ?? null);

        return $svg === ''
            ? null
            : 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Returns the display name of the runtime.
     *
     * @return string Contributed name, else the name of a server API shipped with PHP, else the product the server
     * software reports, else the server API; `''` when none was captured.
     */
    public function name(): string
    {
        $data = $this->values();

        $name = Coerce::string($data['name'] ?? null);
        $sapi = Coerce::string($this->slice('php')['sapi'] ?? null);
        $software = Coerce::string($this->slice('server')['software'] ?? null);

        return match (true) {
            $name !== '' => $name,
            isset(self::SAPI_NAMES[$sapi]) => self::SAPI_NAMES[$sapi],
            $software !== '' => explode('/', $software)[0],
            default => $sapi,
        };
    }

    /**
     * Returns whether a contributed section describes the runtime itself.
     *
     * @param string $title Section title.
     *
     * @return bool `true` when the runtime contributed the section, or when its title is the name of the runtime.
     */
    public function owns(string $title): bool
    {
        return $title === $this->name() || in_array($title, $this->slice('own'), true);
    }

    /**
     * Returns the number of requests the worker handled.
     *
     * @return int|null Handled requests, or `null` when the runtime is no worker or reports no count.
     */
    public function requests(): int|null
    {
        $requests = $this->slice('stats')['requests'] ?? null;

        return $this->isWorker() && is_int($requests)
            ? $requests
            : null;
    }

    /**
     * Returns a nested payload slice.
     *
     * @param string $key Slice to read.
     *
     * @return array<array-key, mixed> Captured slice, or `[]` when missing or malformed.
     */
    public function slice(string $key): array
    {
        $slice = $this->values()[$key] ?? null;

        return is_array($slice)
            ? $slice
            : [];
    }

    /**
     * Returns the contributed version of the server.
     *
     * @return string Server version, or `''` when none was contributed.
     */
    public function version(): string
    {
        return Coerce::string($this->values()['version'] ?? null);
    }

    /**
     * Returns the key under which the runtime payload is stored.
     *
     * @return string Payload key.
     */
    protected static function payloadKey(): string
    {
        return 'data';
    }
}
