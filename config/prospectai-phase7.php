<?php

return [
    'cost_per_1k' => [
        'input' => env('PROSPECTAI_PHASE7_INPUT_COST_PER_1K'),
        'output' => env('PROSPECTAI_PHASE7_OUTPUT_COST_PER_1K'),
    ],
    'red_team_max_cases' => (int) env('PROSPECTAI_PHASE7_RED_TEAM_MAX_CASES', 20),
];
