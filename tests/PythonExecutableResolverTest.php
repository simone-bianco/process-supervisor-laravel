<?php

declare(strict_types=1);

namespace SimoneBianco\ProcessSupervisorLaravel\Tests;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SimoneBianco\ProcessSupervisorLaravel\Install\PythonEngineInstaller;
use SimoneBianco\ProcessSupervisorLaravel\Services\SupervisorPythonExecutableResolver;

final class PythonExecutableResolverTest extends TestCase
{
    private Container $previous;

    private Repository $configuration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previous = Container::getInstance();
        $container = new Container;
        $this->configuration = new Repository;
        $container->instance('config', $this->configuration);
        Container::setInstance($container);
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
        parent::tearDown();
    }

    public function test_configured_absolute_executable_resolves_without_global_fallback(): void
    {
        $this->configuration->set('process-supervisor.python.executable', PHP_BINARY);
        self::assertSame(PHP_OS_FAMILY === 'Windows' ? realpath(PHP_BINARY) : PHP_BINARY, (new SupervisorPythonExecutableResolver)->resolve());
        $this->configuration->set('process-supervisor.python.executable', PHP_BINARY.'/missing');
        $this->expectException(RuntimeException::class);
        (new SupervisorPythonExecutableResolver)->resolve();
    }

    public function test_sync_refuses_unmanaged_interpreter_before_invoking_uv(): void
    {
        $venv = sys_get_temp_dir().DIRECTORY_SEPARATOR.'absent-supervisor-'.bin2hex(random_bytes(8));
        $this->configuration->set('process-supervisor.python.venv', $venv);
        $this->configuration->set('process-supervisor.python.executable', PHP_BINARY);
        $this->configuration->set('process-supervisor.python.uv_binary', $venv.DIRECTORY_SEPARATOR.'absent-uv');
        $this->configuration->set('process-supervisor.python.package', 'fixture');
        try {
            (new PythonEngineInstaller(new SupervisorPythonExecutableResolver))->sync();
            self::fail('Unmanaged executable accepted for synchronization.');
        } catch (RuntimeException $exception) {
            self::assertSame('The configured Python executable is outside the managed invocation.', $exception->getMessage());
            self::assertDirectoryDoesNotExist($venv);
        }
    }

    public function test_posix_venv_entry_preserves_invocation_identity_and_rejects_invalid_target(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Requires POSIX executable permissions and symlinks.');
        }
        $root = sys_get_temp_dir().'/supervisor-executable-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($root, 0700));
        $target = $root.'/base';
        $venv = $root.'/venv';
        $entry = $venv.'/bin/python';
        try {
            self::assertTrue(mkdir($venv.'/bin', 0700, true));
            self::assertNotFalse(file_put_contents($target, '#!/bin/sh'."\nexit 0\n"));
            self::assertTrue(chmod($target, 0700));
            self::assertTrue(symlink($target, $entry));
            $this->configuration->set('process-supervisor.python.venv', $venv);
            self::assertSame($entry, (new SupervisorPythonExecutableResolver)->resolve());
            self::assertNotSame(realpath($entry), (new SupervisorPythonExecutableResolver)->resolve());
            $this->configuration->set('process-supervisor.python.executable', $entry);
            self::assertSame($entry, (new SupervisorPythonExecutableResolver)->resolve());
            self::assertTrue(chmod($target, 0600));
            clearstatcache(true);
            $this->assertRefused();
            self::assertTrue(unlink($target));
            clearstatcache(true);
            $this->assertRefused();
            $this->configuration->set('process-supervisor.python.executable', 'relative/python');
            $this->assertRefused();
        } finally {
            if (is_link($entry)) {
                unlink($entry);
            }
            if (is_file($target)) {
                unlink($target);
            }
            rmdir($venv.'/bin');
            rmdir($venv);
            rmdir($root);
        }
    }

    private function assertRefused(): void
    {
        try {
            (new SupervisorPythonExecutableResolver)->resolve();
            self::fail('Unsafe Python executable accepted.');
        } catch (RuntimeException $exception) {
            self::assertSame('The Process Supervisor Python executable is unavailable.', $exception->getMessage());
        }
    }
}
