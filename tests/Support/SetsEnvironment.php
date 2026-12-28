<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Sets variables that are read while the application boots, such as the
 * switches that decide which routes exist. Call before parent::setUp().
 */
trait SetsEnvironment
{
    /** @var array<string, string|false> */
    private array $previousEnvironment = [];

    /**
     * @param  array<string, string>  $variables
     */
    protected function setEnvironment(array $variables): void
    {
        foreach ($variables as $name => $value) {
            $this->previousEnvironment[$name] ??= getenv($name);
            $_ENV[$name] = $_SERVER[$name] = $value;
            putenv("{$name}={$value}");
        }
    }

    protected function restoreEnvironment(): void
    {
        foreach ($this->previousEnvironment as $name => $value) {
            if ($value === false) {
                unset($_ENV[$name], $_SERVER[$name]);
                putenv($name);

                continue;
            }
            $_ENV[$name] = $_SERVER[$name] = $value;
            putenv("{$name}={$value}");
        }
        $this->previousEnvironment = [];
    }
}
