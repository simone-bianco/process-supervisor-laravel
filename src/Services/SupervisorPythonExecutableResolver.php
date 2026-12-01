<?php

declare(strict_types=1);

namespace SimoneBianco\ProcessSupervisorLaravel\Services;

use RuntimeException;

final readonly class SupervisorPythonExecutableResolver
{
    public function resolve(): string
    {
        $configured = config('process-supervisor.python.executable');
        if (is_string($configured) && trim($configured) !== '') {
            return $this->verified(trim($configured));
        }

        return $this->resolveManaged();
    }

    public function resolveManaged(): string
    {
        return $this->verified($this->managedVenvPath());
    }

    public function managedVenvPath(): string
    {
        $venv = config('process-supervisor.python.venv');
        if (! is_string($venv) || trim($venv) === '') {
            throw new RuntimeException('The Process Supervisor Python venv is not configured.');
        }
        $windows = PHP_OS_FAMILY === 'Windows';
        if (str_contains($venv, "\0") || (! $windows && ! str_starts_with($venv, '/'))) {
            throw new RuntimeException('The Process Supervisor Python venv path is invalid.');
        }

        return rtrim($venv, $windows ? '\\/' : '/').DIRECTORY_SEPARATOR.($windows
            ? 'Scripts'.DIRECTORY_SEPARATOR.'python.exe'
            : 'bin'.DIRECTORY_SEPARATOR.'python');
    }

    private function verified(string $candidate): string
    {
        $windows = PHP_OS_FAMILY === 'Windows';
        if (str_contains($candidate, "\0") || (! $windows && ! str_starts_with($candidate, '/'))) {
            throw new RuntimeException('The Process Supervisor Python executable is unavailable.');
        }
        $resolved = realpath($candidate);
        if (! is_string($resolved) || ! is_file($resolved) || (! $windows && ! is_executable($resolved))) {
            throw new RuntimeException('The Process Supervisor Python executable is unavailable.');
        }

        // POSIX virtualenv interpreters are commonly symlinks to the base
        // interpreter. Executing the target loses the venv's pyvenv.cfg.
        // Validate the target but retain the deployment-owned invocation path.
        return $windows ? $resolved : $candidate;
    }
}
