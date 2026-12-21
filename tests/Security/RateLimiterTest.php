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
        self::assertTrue(in_array(false, WordPressState::$optionAutoload, true));
        unset($_SERVER['REMOTE_ADDR']);
    }
}
