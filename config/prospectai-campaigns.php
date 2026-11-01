<?php

return [
    'default_workspace' => env('PROSPECTAI_SALES_DEFAULT_WORKSPACE', 'internal'),
    'queue' => env('PROSPECTAI_CAMPAIGN_QUEUE', 'default'),
    'max_recipients_per_campaign' => (int) env('PROSPECTAI_CAMPAIGN_MAX_RECIPIENTS', 250),
    'default_opt_out_text' => 'If this is not relevant, reply "unsubscribe" and I will not contact you again.',
    'allowed_reply_labels' => ['interested', 'not_interested', 'unsubscribe', 'question', 'out_of_office', 'unknown'],
];
