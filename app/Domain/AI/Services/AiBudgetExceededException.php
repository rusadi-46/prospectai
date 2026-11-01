<?php

namespace App\Domain\AI\Services;

use RuntimeException;

/** The monthly token cap has been reached. */
class AiBudgetExceededException extends RuntimeException {}
