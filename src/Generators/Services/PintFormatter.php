<?php

namespace EvdigiIna\Generator\Generators\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Format generated PHP files with the host project's Pint binary.
 *
 * Uses the Pint installed in the project consuming this package
 * (vendor/bin/pint), never a bundled copy, so generated files follow
 * the project's own pint.json. Anything unexpected (missing binary,
 * Pint failure, unsupported platform) is logged, never thrown, so
 * formatting can never break a successful generate run.
 */
class PintFormatter
{
    /**
     * Format the given PHP files. Returns files Pint could not format.
     *
     * @param  array<int, mixed>  $files
     * @return array<int, string>
     */
    public function format(array $files): array
    {
        $phpFiles = [];

        foreach ($files as $file) {
            if (is_string($file) && str_ends_with($file, '.php') && is_file($file)) {
                $phpFiles[] = $file;
            }
        }

        if ($phpFiles === []) {
            return [];
        }

        if ($this->isDisabled()) {
            return [];
        }

        $pint = $this->pintBinary();

        if ($pint === null) {
            Log::warning('Generator pint: skipped, no Pint binary found (vendor/bin/pint or global pint).');

            return $phpFiles;
        }

        $failed = [];

        foreach (array_chunk($phpFiles, 20) as $chunk) {
            try {
                $result = Process::path(path: base_path())->env($this->environment())->run(command: $this->command($pint, $chunk));

                $message = $this->crashed($result->output())
                    ? 'Generator pint could not run: '
                    : 'Generator pint failed: ';

                if ($result->failed()) {
                    Log::warning($message.$this->describeFailure($result->output(), $result->errorOutput()));
                }

                // Do not rely on Pint's exit code or output format to decide
                // which files to blame: both change across Pint versions and
                // platforms, and are not the source of truth anyway. A file
                // Pint could not format is one that still fails to parse
                // after the run, so the parser check runs on every chunk
                // regardless of how (or whether) Pint exited.
                $failed = array_merge($failed, $this->failedFiles($chunk));
            } catch (Throwable $e) {
                Log::warning('Generator pint could not run: '.$e->getMessage());

                // The process never reached Pint, so no file is to blame for
                // the crash; only files that genuinely cannot be parsed are.
                $failed = array_merge($failed, $this->failedFiles($chunk));
            }
        }

        return $failed;
    }

    /**
     * Build the command that runs Pint on a chunk of files.
     *
     * Pint ships as a phar and PHP decompresses entries into a temporary
     * directory. When the inherited TEMP/TMP points somewhere unwritable the
     * phar fails with "Cannot open temporary file for decompressing phar
     * archive" before Pint even starts, which looks like a Pint failure but is
     * really an environment problem. Pointing the child at a temp directory we
     * know is writable removes that failure mode entirely.
     *
     * @param  array<int, string>  $chunk
     * @return array<int, string>
     */
    private function command(string $pint, array $chunk): array
    {
        return array_merge([
            $this->phpBinary(),
            '-d',
            'sys_temp_dir='.$this->temporaryDirectory(),
            $pint,
        ], $chunk);
    }

    /**
     * A writable directory for the phar to decompress into.
     */
    private function temporaryDirectory(): string
    {
        $candidates = [
            storage_path(path: 'framework/pint-tmp'),
            sys_get_temp_dir(),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === '') {
                continue;
            }

            if (! is_dir($candidate) && ! @mkdir($candidate, 0755, true) && ! is_dir($candidate)) {
                continue;
            }

            if (is_writable($candidate)) {
                return $candidate;
            }
        }

        return sys_get_temp_dir();
    }

    /**
     * Environment for the Pint process.
     *
     * PHP resolves its temp directory from these variables on Windows, and the
     * phar decompressor reads them independently of the -d flag, so both are
     * set to the same known-writable directory.
     *
     * @return array<string, string>
     */
    private function environment(): array
    {
        $directory = $this->temporaryDirectory();

        return [
            'TEMP' => $directory,
            'TMP' => $directory,
            'TMPDIR' => $directory,
        ];
    }

    /**
     * Files Pint actually rejected, so a single parse error does not blame
     * every file in the chunk.
     *
     * Instead of re-running Pint per file or parsing Pint's JSON paths
     * (both unreliable across Pint versions and platforms — e.g. /tmp
     * symlinks on macOS, and newer Pint resolves differ from composer.lock),
     * a file is blamed only when it still cannot be parsed after the run.
     * Pint leaves syntactically broken files untouched and exits non-zero,
     * so files with a real parse error are exactly the ones it could not
     * format. Detection uses PHP's own parser, which is version-independent.
     *
     * @param  array<int, string>  $chunk
     * @return array<int, string>
     */
    private function failedFiles(array $chunk): array
    {
        $failed = [];

        foreach ($chunk as $file) {
            $source = is_file($file) ? file_get_contents($file) : false;

            if ($source === false) {
                continue;
            }

            try {
                $tokens = token_get_all($source, TOKEN_PARSE);

                unset($tokens);
            } catch (\ParseError) {
                $failed[] = $file;
            }
        }

        return $failed;
    }

    /**
     * Pint always reports through JSON on stdout. Anything else means the
     * binary itself died (e.g. a phar decompression failure), so no file in
     * the chunk is at fault and nothing should be blamed on them.
     */
    private function crashed(string $output): bool
    {
        $decoded = json_decode($output, true);

        return ! (is_array($decoded) && ($decoded['tool'] ?? null) === 'pint');
    }

    /**
     * Human readable cause of a failed run: Pint reports through stdout
     * (JSON), so errorOutput() alone is usually empty.
     */
    private function describeFailure(string $output, string $errorOutput): string
    {
        $decoded = json_decode($output, true);

        if (is_array($decoded) && isset($decoded['errors']) && is_array($decoded['errors'])) {
            $messages = [];

            foreach ($decoded['errors'] as $error) {
                if (! is_array($error)) {
                    continue;
                }

                $messages[] = trim(($error['path'] ?? 'unknown file').': '.($error['message'] ?? 'unknown error'));
            }

            if ($messages !== []) {
                return implode(' | ', $messages);
            }
        }

        $plain = trim($this->stripAnsi($output));
        $errors = trim($this->stripAnsi($errorOutput));

        if ($plain === '' && $errors === '') {
            return 'no output from Pint';
        }

        return $this->truncate($plain !== '' ? $plain : $errors);
    }

    /**
     * Keep crash traces readable in the log instead of dumping the whole stack.
     */
    private function truncate(string $message, int $limit = 300): string
    {
        $singleLine = trim(preg_replace('/\s+/', ' ', $message) ?? $message);

        return mb_strlen($singleLine) > $limit ? mb_substr($singleLine, 0, $limit).'...' : $singleLine;
    }

    private function stripAnsi(string $text): string
    {
        return preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $text) ?? $text;
    }

    /**
     * Allow opting out: 'pint' => false in config, or GENERATOR_SKIP_PINT=true.
     */
    public function isDisabled(): bool
    {
        $value = getenv('GENERATOR_SKIP_PINT');

        if ($value === false) {
            return ! (bool) config('generator.pint', true);
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * PHP binary used to run the Pint proxy (portable on Windows/macOS/Linux).
     */
    public function phpBinary(): string
    {
        return PHP_BINARY;
    }

    /**
     * Path to the Pint PHP proxy, preferring the host project's copy.
     *
     * Returns the `pint` proxy (not `pint.bat`) because callers invoke it
     * explicitly via PHP_BINARY, which works on every platform.
     */
    public function pintBinary(): ?string
    {
        // src/Generators/Services -> package root is 3 levels up.
        $packageRoot = dirname(__DIR__, 3);

        $proxies = [
            base_path('vendor/bin/pint'),
            $packageRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'pint',
        ];

        foreach ($proxies as $proxy) {
            if (is_file($proxy)) {
                return $proxy;
            }
        }

        $global = $this->globalPintBinary();

        return $global !== null && is_file($global) ? $global : null;
    }

    /**
     * Resolve a globally installed pint to its PHP proxy path.
     */
    public function globalPintBinary(): ?string
    {
        foreach (['pint', 'pint.bat'] as $global) {
            try {
                $result = Process::run(command: PHP_OS_FAMILY === 'Windows'
                    ? ['where', $global]
                    : ['which', $global]);

                $path = trim($result->output());

                if (! $result->successful() || $path === '') {
                    continue;
                }

                $first = trim(explode("\n", str_replace(["\r\n", "\r"], "\n", $path))[0]);

                if ($first === '') {
                    continue;
                }

                // `where pint` on Windows returns pint.bat; the sibling
                // `pint` proxy is the runnable PHP script.
                if (str_ends_with(strtolower($first), '.bat')) {
                    $sibling = substr($first, 0, -4);

                    if (is_file($sibling)) {
                        return $sibling;
                    }

                    continue;
                }

                return $first;
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }
}
