<?php

namespace App\Domain\Sales\Services;

use Illuminate\Http\Request;

/**
 * Internal-only mode: the whole application runs in a single workspace.
 *
 * Every call returns the same key so that all phases share one scope. The signature is kept
 * (`key(?Request)`) so a real multi-workspace resolver can replace this class later without
 * touching callers. There is intentionally no per-user lookup here.
 */
class SalesWorkspace
{
    public const INTERNAL = 'internal';

    public function key(?Request $request = null): string
    {
        return self::INTERNAL;
    }
}
