<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\Database;
use App\Core\Env;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

abstract class DatabaseTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $root = dirname(__DIR__);
        $rootProp = new ReflectionProperty(App::class, 'root');
        $rootProp->setValue(null, $root);
        $envProp = new ReflectionProperty(Env::class, 'items');
        $envProp->setValue(null, [
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => 'database/testing.sqlite',
            'APP_ENV' => 'testing',
            'APP_KEY' => 'test-key',
        ]);
        $this->removeDatabase();
        Database::migrate();
    }

    protected function tearDown(): void
    {
        Database::disconnect();
        $this->removeDatabase();
        parent::tearDown();
    }

    private function removeDatabase(): void
    {
        Database::disconnect();
        $base = dirname(__DIR__) . '/database/testing.sqlite';
        foreach ([$base, $base . '-wal', $base . '-shm', $base . '-journal'] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}
