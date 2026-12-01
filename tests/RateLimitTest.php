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

    public function testLockAndClearRemovesLockout(): void
    {
        $key = 'login:user:ident:lock-test-' . bin2hex(random_bytes(4));
        RateLimiter::clear($key);
        RateLimiter::lock($key, 600, '203.0.113.50');
        $this->assertGreaterThan(0, RateLimiter::remainingLock($key));
        $this->assertSame('203.0.113.50', RateLimiter::lockedIp($key));

        RateLimiter::clear($key);
        $this->assertSame(0, RateLimiter::remainingLock($key));
        $this->assertNull(RateLimiter::lockedIp($key));
    }

    public function testClearLoginLockClearsIdentIpAndTwoFactor(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $email = 'locked-' . $suffix . '@example.test';
        $username = 'user_' . $suffix;
        $ip = '198.51.100.' . random_int(1, 254);
        $userId = random_int(1000, 9999);

        $emailKey = 'login:user:ident:' . $email;
        $userKey = 'login:user:ident:' . $username;
        $ipKey = 'login:user:' . $ip;
        $twoFaUser = '2fa:user:' . $userId;
        $twoFaIp = '2fa:user:ip:' . $ip;

        RateLimiter::lock($emailKey, 900, $ip);
        RateLimiter::lock($userKey, 900);
        RateLimiter::lock($ipKey, 900);
        RateLimiter::lock($twoFaUser, 900);
        RateLimiter::lock($twoFaIp, 900);
        RateLimiter::hit($emailKey);
        RateLimiter::hit($ipKey);

        $this->assertTrue(RateLimiter::isLoginLocked('user', [$email, $username], $ip));

        RateLimiter::clearLoginLock('user', [$email, $username], $ip, $userId);

        $this->assertSame(0, RateLimiter::remainingLock($emailKey));
        $this->assertSame(0, RateLimiter::remainingLock($userKey));
        $this->assertSame(0, RateLimiter::remainingLock($ipKey));
        $this->assertSame(0, RateLimiter::remainingLock($twoFaUser));
        $this->assertSame(0, RateLimiter::remainingLock($twoFaIp));
        $this->assertFalse(RateLimiter::isLoginLocked('user', [$email, $username], $ip));
        // After clear, attempts start fresh again.
        $this->assertFalse(RateLimiter::tooMany($emailKey, 5, 900));
        RateLimiter::clear($emailKey);
    }

    public function testClearLoginLockUsesAssociatedIpFromIdentLock(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $email = 'assoc-' . $suffix . '@example.test';
        $ip = '192.0.2.' . random_int(1, 254);
        $emailKey = 'login:user:ident:' . $email;
        $ipKey = 'login:user:' . $ip;

        RateLimiter::lock($emailKey, 900, $ip);
        RateLimiter::lock($ipKey, 900);
        $this->assertGreaterThan(0, RateLimiter::remainingLock($ipKey));

        RateLimiter::clearLoginLock('user', [$email], null, null);

        $this->assertSame(0, RateLimiter::remainingLock($emailKey));
        $this->assertSame(0, RateLimiter::remainingLock($ipKey));
    }
}
