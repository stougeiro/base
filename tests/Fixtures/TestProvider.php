<?php declare(strict_types=1);

namespace Tests\Fixtures;

use STDW\Contract\Container\ServiceProviderAbstract;


final class TestProvider extends ServiceProviderAbstract
{
    public static int $registered = 0;
    public static int $booted = 0;
    public static int $terminated = 0;


    public function register(): void
    {
        self::$registered++;
    }

    public function boot(): void
    {
        self::$booted++;
    }

    public function terminate(): void
    {
        self::$terminated++;
    }
}
