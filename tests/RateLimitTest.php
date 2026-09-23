<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\RateLimiter;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class RateLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $root = new ReflectionProperty(App::class, 'root');
        $root->setValue(null, dirname(__DIR__));
    }

    public function testBlocksAfterFiveAttempts(): void
    {
        $key = '2fa:user:test-' . bin2hex(random_bytes(4));
        RateLimiter::clear($key);
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse(RateLimiter::tooMany($key, 5, 900));
        }
        $this->assertTrue(RateLimiter::tooMany($key, 5, 900));
        RateLimiter::clear($key);
        $this->assertFalse(RateLimiter::tooMany($key, 5, 900));
        RateLimiter::clear($key);
    }
}
