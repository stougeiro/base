<?php declare(strict_types=1);

use Tests\Support\FpmFatalEmitterTestable;

test('fpm fatal emitter delegates to its protected fallback', function () {
    $emitter = new FpmFatalEmitterTestable();
    $caught = null;

    try {
        $emitter->emit(new RuntimeException('boom'));
    } catch (RuntimeException $exception) {
        $caught = $exception;
    }

    expect($emitter->emitted)->toBeTrue()
        ->and($caught)->toBeInstanceOf(RuntimeException::class)
        ->and($caught?->getMessage())->toBe('emitted');
});
