<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Wrapper sicuro per funzioni di processo e is_executable sotto open_basedir / disable_functions.
 * Iniettabile nei test via setOverrides().
 */
final class SafeProcess
{
    /** @var array<string, mixed>|null */
    private static ?array $overrides = null;

    /**
     * @param array{
     *   functions?: array<string, bool>,
     *   executables?: array<string, bool>,
     *   open_basedir?: string|false|null,
     *   disable_functions?: string|null
     * }|null $overrides
     */
    public static function setOverrides(?array $overrides): void
    {
        self::$overrides = $overrides;
    }

    public static function resetOverrides(): void
    {
        self::$overrides = null;
    }

    public static function functionAllowed(string $name): bool
    {
        $name = strtolower(ltrim($name, '\\'));
        if (isset(self::$overrides['functions'][$name])) {
            return (bool) self::$overrides['functions'][$name];
        }
        if (!\function_exists($name)) {
            return false;
        }
        $disabled = self::disabledFunctions();
        return !isset($disabled[$name]);
    }

    /** @return array<string, true> */
    public static function disabledFunctions(): array
    {
        if (array_key_exists('disable_functions', self::$overrides ?? [])) {
            $raw = (string) (self::$overrides['disable_functions'] ?? '');
        } else {
            $raw = (string) ini_get('disable_functions');
        }
        $out = [];
        foreach (preg_split('/\s*,\s*/', strtolower($raw)) ?: [] as $fn) {
            $fn = trim($fn);
            if ($fn !== '') {
                $out[$fn] = true;
            }
        }
        return $out;
    }

    public static function openBasedir(): ?string
    {
        if (array_key_exists('open_basedir', self::$overrides ?? [])) {
            $v = self::$overrides['open_basedir'];
            if ($v === false || $v === null || $v === '') {
                return null;
            }
            return (string) $v;
        }
        $raw = (string) ini_get('open_basedir');
        return $raw !== '' ? $raw : null;
    }

    /**
     * True se il path è ammissibile rispetto a open_basedir (o se open_basedir è assente).
     */
    public static function pathAllowed(string $path): bool
    {
        $basedir = self::openBasedir();
        if ($basedir === null) {
            return true;
        }
        $real = @realpath($path);
        $check = $real !== false ? $real : $path;
        foreach (explode(PATH_SEPARATOR, $basedir) as $root) {
            $root = rtrim($root, "/\\");
            if ($root === '') {
                continue;
            }
            $rootReal = @realpath($root);
            $base = $rootReal !== false ? $rootReal : $root;
            if ($check === $base || str_starts_with($check, $base . DIRECTORY_SEPARATOR) || str_starts_with($check, $base . '/')) {
                return true;
            }
            // Path not yet existing but clearly under an allowed prefix (e.g. /usr/bin/soffice)
            if (str_starts_with($path, $root . DIRECTORY_SEPARATOR) || str_starts_with($path, $root . '/')) {
                return true;
            }
        }
        return false;
    }

    public static function isExecutable(string $path): bool
    {
        if ($path === '') {
            return false;
        }
        if (isset(self::$overrides['executables'][$path])) {
            return (bool) self::$overrides['executables'][$path];
        }
        if (!self::pathAllowed($path)) {
            return false;
        }
        try {
            return @is_file($path) && @is_executable($path);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Cerca un binario solo su path assoluti noti (niente which/shell_exec).
     *
     * @param list<string> $candidates
     */
    public static function findBinary(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if ($candidate === '' || str_contains($candidate, "\0")) {
                continue;
            }
            // Solo path assoluti: evita shell_exec("command -v …")
            if (!str_starts_with($candidate, '/')) {
                continue;
            }
            if (self::isExecutable($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    /**
     * @param list<string> $command
     * @return array{ok:bool,exit:int,stdout:string,stderr:string,error?:string}
     */
    public static function run(array $command, ?string $cwd = null, int $timeoutSeconds = 30): array
    {
        if ($command === []) {
            return ['ok' => false, 'exit' => -1, 'stdout' => '', 'stderr' => '', 'error' => 'Comando vuoto.'];
        }
        if (!self::functionAllowed('proc_open')) {
            return ['ok' => false, 'exit' => -1, 'stdout' => '', 'stderr' => '', 'error' => 'proc_open non disponibile (disable_functions).'];
        }
        $bin = $command[0];
        if (!self::isExecutable($bin)) {
            return ['ok' => false, 'exit' => -1, 'stdout' => '', 'stderr' => '', 'error' => 'Binario non eseguibile o fuori open_basedir: ' . $bin];
        }

        $stdoutFile = null;
        $stderrFile = null;
        $base = App::path('storage/cache/proc');
        if (!is_dir($base)) {
            @mkdir($base, 0750, true);
        }
        if (!is_dir($base) || !is_writable($base)) {
            $base = rtrim((string) sys_get_temp_dir(), "/\\");
        }
        $stdoutFile = $base . '/out-' . bin2hex(random_bytes(6)) . '.txt';
        $stderrFile = $base . '/err-' . bin2hex(random_bytes(6)) . '.txt';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $stdoutFile, 'w'],
            2 => ['file', $stderrFile, 'w'],
        ];
        $proc = @\proc_open($command, $descriptors, $pipes, $cwd, null, ['bypass_shell' => true]);
        if (!\is_resource($proc)) {
            self::unlinkQuiet($stdoutFile);
            self::unlinkQuiet($stderrFile);
            return ['ok' => false, 'exit' => -1, 'stdout' => '', 'stderr' => '', 'error' => 'Impossibile avviare il processo.'];
        }
        if (isset($pipes[0]) && \is_resource($pipes[0])) {
            fclose($pipes[0]);
        }
        $start = time();
        $exit = -1;
        do {
            $status = \proc_get_status($proc);
            if (!$status['running']) {
                $exit = (int) $status['exitcode'];
                \proc_close($proc);
                break;
            }
            if ((time() - $start) >= $timeoutSeconds) {
                \proc_terminate($proc, 9);
                \proc_close($proc);
                $exit = -1;
                $stdout = is_file($stdoutFile) ? (string) file_get_contents($stdoutFile) : '';
                $stderr = is_file($stderrFile) ? (string) file_get_contents($stderrFile) : '';
                self::unlinkQuiet($stdoutFile);
                self::unlinkQuiet($stderrFile);
                return ['ok' => false, 'exit' => -1, 'stdout' => $stdout, 'stderr' => $stderr, 'error' => 'Timeout processo.'];
            }
            usleep(50000);
        } while (true);

        $stdout = is_file($stdoutFile) ? (string) file_get_contents($stdoutFile) : '';
        $stderr = is_file($stderrFile) ? (string) file_get_contents($stderrFile) : '';
        self::unlinkQuiet($stdoutFile);
        self::unlinkQuiet($stderrFile);

        return [
            'ok' => $exit === 0,
            'exit' => $exit,
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
    }

    public static function log(string $message): void
    {
        $line = '[' . date('c') . '] ' . $message . "\n";
        $path = App::path('storage/logs/php.log');
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
        error_log($message);
    }

    private static function unlinkQuiet(string $path): void
    {
        if ($path !== '' && is_file($path)) {
            @unlink($path);
        }
    }
}
