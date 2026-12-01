<?php

declare(strict_types=1);

namespace App\Core;

/** Trava por arquivo (flock) para o cron não rodar duas cópias ao mesmo tempo. */
final class Lock
{
    /** @var resource|null */
    private $handle;

    private function __construct($handle)
    {
        $this->handle = $handle;
    }

    public static function acquire(string $dir, string $name): ?self
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $handle = @fopen($dir . '/' . $name . '.lock', 'c');
        if ($handle === false) {
            return null;
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return new self($handle);
    }

    public function release(): void
    {
        if ($this->handle !== null) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
            $this->handle = null;
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
