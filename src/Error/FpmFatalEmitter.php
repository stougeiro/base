<?php declare(strict_types=1);

namespace Sourcerer\Error;

use Throwable;


/**
 * FPM fallback emitter backed by the SAPI and Fallback::emit().
 */
class FpmFatalEmitter implements FatalEmitterInterface
{
    public function emit(Throwable $error): never
    {
        $this->fallback($error);
    }

    protected function fallback(Throwable $error): never
    {
        Fallback::emit($error);
    }
}
