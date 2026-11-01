<?php

namespace App\Domain\AI\Services;

use RuntimeException;

/** AI calls are switched off in settings. Callers should fall back to the free rule-based path. */
class AiDisabledException extends RuntimeException {}
