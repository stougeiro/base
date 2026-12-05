<?php declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;
use Sourcerer\Error\Fallback;


final class FallbackTestable extends Fallback
{
    protected static function randomBytes(int $length): string
    {
        throw new RuntimeException('entropy unavailable');
    }
}
