# Debug Core PHP benchmarks

Use the repository root and installed development tools. Use Linux on x86-64 or AArch64 with POSIX for Tally.
Do not point the seeder at a working application. Both targets below are private, disposable stores. The corpus
uses the first contract entry, the default row count and UTC. Keep the seeded directory outside the timed store.

```sh
B=$(mktemp -d)
mkdir -p "$B/a/runtime" "$B/b/runtime"
printf '{}\n' > "$B/a/composer.json"
cp "$B/a/composer.json" "$B/b/composer.json"
php tools/seed-debug-fixtures.php --app="$B/a" --app="$B/b"
export DEBUG_BENCH_FIXTURES="$B/a/runtime/debug"
vendor/bin/tally run --jobs=4 --output="$B/counts"
vendor/bin/phpbench run --report=aggregate --dump-file="$B/times.xml" --progress=none
```

Use the same PHP version, INI, runner, affinity, fixture path and tools for both sides. Disable coverage drivers,
profilers, tracing JIT and the OPcache file cache. Compare Tally metrics per case, not PHPBench time thresholds.
For a quicker paired run, append `--filter='/(captureText|captureCold|captureCustom)$/'` to the Tally command
and `--variant='(captureText|captureCold|captureCustom)$'` to the PHPBench command.

Each runner prepares a new store outside the measurement, times `Corpus::run()` once, and checks the resulting
fixture in teardown. `outputs.php` contains behavioral hashes, not machine-specific performance thresholds.
A mismatch requires reviewing the output, fixture and installed renderer versions; do not automatically accept it.
The exception check excludes harness-specific stack frames. Read and write cases operate only on the per-run copy.
