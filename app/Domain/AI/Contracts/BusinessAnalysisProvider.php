<?php

namespace App\Domain\AI\Contracts;

use App\Domain\Leads\Models\Lead;

interface BusinessAnalysisProvider
{
    public function analyze(Lead $lead): array;

    public function name(): string;
}
