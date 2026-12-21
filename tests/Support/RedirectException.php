<?php

declare(strict_types=1);

namespace Alef\IdLogin\Tests\Support;

final class RedirectException extends \RuntimeException
{
    public function __construct(public readonly string $url, public readonly int $status)
    {
        parent::__construct('Redirect intercepted.');
    }
}
