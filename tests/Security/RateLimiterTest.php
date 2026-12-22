<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Security;

use Alef\IdLogin\Tests\Support\WordPressState;
use Alef\IdLogin\Tests\TestCase;
use Alef\IdLogin\WordPress\RateLimiter;
use RuntimeException;

final class RateLimiterTest extends TestCase
{
    public function testAuthenticationAttemptsAreBoundedWithoutStoringRawIp(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.44';
        $limiter = new RateLimiter();
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $limiter->assertAllowed('login');
        }

        try {
            $limiter->assertAllowed('login');
            self::fail('The eleventh attempt must be rejected.');
        } catch (RuntimeException) {
        }
        self::assertStringNotContainsString('192.0.2.44', serialize(WordPressState::$options));
        self::assertFalse(WordPressState::$optionAutoload[RateLimiter::OPTION]);
        unset($_SERVER['REMOTE_ADDR']);
    }

    public function testExpiredRateLimitEntriesAreRemoved(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.0.2.44';
        update_option(RateLimiter::OPTION, [
            'stale' => ['count' => 10, 'expires' => time() - 10],
        ], false);

        (new RateLimiter())->assertAllowed('login');

        $records = WordPressState::$options[RateLimiter::OPTION];
        self::assertArrayNotHasKey('stale', $records);
        self::assertCount(1, $records);
        unset($_SERVER['REMOTE_ADDR']);
    }
}
