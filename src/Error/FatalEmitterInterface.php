<?php declare(strict_types=1);

namespace Sourcerer\Error;

use Throwable;


/**
 * Emits the final fatal response for a runtime.
 */
interface FatalEmitterInterface
{
    public function emit(Throwable $error): never;
}
