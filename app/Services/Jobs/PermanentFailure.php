<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use RuntimeException;

final class PermanentFailure extends RuntimeException
{
}
