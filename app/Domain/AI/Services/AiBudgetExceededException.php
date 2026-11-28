<?php

namespace App\Domain\AI\Services;

use RuntimeException;

/** The 5-hour or weekly token cap has been reached. */
class AiBudgetExceededException extends RuntimeException {}
