<?php declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;
use Sourcerer\Error\FpmFatalEmitter;
use Throwable;


final class FpmFatalEmitterTestable extends FpmFatalEmitter
{
    public bool $emitted = false;


    protected function fallback(Throwable $error): never
    {
        $this->emitted = true;

        throw new RuntimeException('emitted', previous: $error);
    }
}
