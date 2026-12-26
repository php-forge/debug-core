<?php

declare(strict_types=1);

namespace PHPForge\Debug\Panel\Runtime;

/**
 * Identity and presentation text of the Runtime panel, shared by every adapter that renders it.
 */
enum RuntimeMessage: string
{
    /**
     * Caption of the mode readout when the runtime starts the script for every request.
     */
    case CAPTION_CLASSIC = 'script started for every request';

    /**
     * `sprintf()` template of the memory readout caption, naming the PHP memory limit.
     */
    case CAPTION_LIMIT = 'limit %s';

    /**
     * Caption of the PHP readout for a build without thread safety.
     */
    case CAPTION_NTS = 'non-thread-safe build';

    /**
     * Caption of the mode readout when the process outlives the request.
     */
    case CAPTION_WORKER = 'process kept between requests';

    /**
     * Caption of the PHP readout for a thread-safe build.
     */
    case CAPTION_ZTS = 'thread-safe build';

    /**
     * Title of the section listing the allowed environment variables.
     */
    case ENVIRONMENT = 'Environment';

    /**
     * `sprintf()` template of the collection interval of a worker.
     */
    case EVERY_REQUESTS = 'every %d requests';

    /**
     * `sprintf()` template of a contributed value that breaks the contract: path, expected type, received type.
     */
    case EXPECTED = '`%s` ignored: expected %s, got %s.';

    /**
     * Expected type named when a contributed logo is too large.
     */
    case EXPECTED_LOGO = 'an SVG document of at most 16 KiB';

    /**
     * Expected type named when a contributed table is malformed.
     */
    case EXPECTED_TABLE = 'text columns and scalar rows of the same width';

    /**
     * Fact label of the garbage collection interval.
     */
    case GC_INTERVAL = 'Garbage collection';

    /**
     * Fact label telling whether the request arrived over TLS.
     */
    case HTTPS = 'HTTPS';

    /**
     * Stable identifier associating the panel with the captured payload, also used as its icon key.
     */
    case ID = 'runtime';

    /**
     * Pill label of the just-in-time compiler.
     */
    case JIT = 'JIT';

    /**
     * Glyph marking a section that continues the identity readouts.
     */
    case MARK_CONTINUATION = '//';

    /**
     * Glyph marking a primary section.
     */
    case MARK_PRIMARY = '::';

    /**
     * Fact label of the memory a worker used when it started.
     */
    case MEMORY_BASELINE = 'Memory at start';

    /**
     * Fact label of the memory at which a worker is replaced.
     */
    case MEMORY_LIMIT = 'Recycle threshold';

    /**
     * Readout label of the peak memory of the request.
     */
    case MEMORY_PEAK = 'Peak memory';

    /**
     * Fact label of the memory in use at capture time.
     */
    case MEMORY_USAGE = 'Memory in use';

    /**
     * Fact label of the highest memory a worker reached.
     */
    case MEMORY_WORKER_PEAK = 'Highest memory';

    /**
     * Readout label of the execution mode.
     */
    case MODE = 'Mode';

    /**
     * Mode of a runtime that starts the script for every request.
     */
    case MODE_CLASSIC = 'Classic';

    /**
     * Mode of a runtime whose process outlives the request.
     */
    case MODE_WORKER = 'Worker';

    /**
     * Negative answer shown for a `false` value.
     */
    case NO = 'no';

    /**
     * Notice shown for a worker whose application reports no statistics.
     */
    case NO_WORKER_STATS = 'The application reports no worker statistics.';

    /**
     * Pill label of the opcode cache.
     */
    case OPCACHE = 'OPcache';

    /**
     * Title of the opcode cache section.
     */
    case OPCODE_CACHE = 'Opcode cache';

    /**
     * Fact label of the components a worker keeps between requests.
     */
    case PERSISTENT_COMPONENTS = 'Persistent components';

    /**
     * Readout label of the PHP version.
     */
    case PHP = 'PHP';

    /**
     * Placeholder shown wherever the capture left a field empty.
     */
    case PLACEHOLDER = '—';

    /**
     * Pill label of the preloaded scripts.
     */
    case PRELOAD = 'Preloading';

    /**
     * Title of the section describing the process that served the request.
     */
    case PROCESS = 'Process';

    /**
     * Fact label of the process ID.
     */
    case PROCESS_ID = 'Process ID';

    /**
     * `sprintf()` template of a process ID that identifies no single worker.
     */
    case PROCESS_ID_SHARED = '%s (shared by all threads)';

    /**
     * Fact label of the HTTP version PHP received.
     */
    case PROTOCOL = 'Protocol';

    /**
     * Toolbar metric label of the requests a worker handled.
     */
    case REQUESTS = 'Requests';

    /**
     * Fact label of the requests a worker handled.
     */
    case REQUESTS_HANDLED = 'Requests handled';

    /**
     * Suffix appended to the number of handled requests in the summary header.
     */
    case REQUESTS_SUFFIX = ' requests handled';

    /**
     * Fact label of the callables that reset worker state after every request.
     */
    case RESETTERS = 'Resetters';

    /**
     * Panel title used in the debugger navigation, also the readout label of the runtime name.
     */
    case RUNTIME = 'Runtime';

    /**
     * Fact label of the PHP server API.
     */
    case SAPI = 'Server API';

    /**
     * Fact label of the server software PHP reports.
     */
    case SERVER_SOFTWARE = 'Server software';

    /**
     * State of a disabled opcode cache feature.
     */
    case STATE_OFF = 'off';

    /**
     * State of an enabled opcode cache feature.
     */
    case STATE_ON = 'on';

    /**
     * State of an opcode cache feature the process may not read.
     */
    case STATE_UNKNOWN = 'unavailable';

    /**
     * Fact label of the time a worker has been running.
     */
    case UPTIME = 'Uptime';

    /**
     * Title of the section describing the worker.
     */
    case WORKER = 'Worker process';

    /**
     * Affirmative answer shown for a `true` value.
     */
    case YES = 'yes';
}
