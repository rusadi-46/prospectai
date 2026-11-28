<?php

return [
    'skills' => [
        'lead_research_brief' => [
            'label' => 'Lead Research Brief',
            'purpose' => 'Summarize supplied public business facts and identify evidence-backed opportunities.',
            'required' => ['business_name', 'facts', 'evidence'],
            'output_keys' => ['summary', 'opportunities', 'missing_information', 'evidence_ids'],
            'max_words' => 150,
        ],
        'sales_email_review' => [
            'label' => 'Sales Email Review',
            'purpose' => 'Review an existing email draft for relevance, clarity, tone and factual support.',
            'required' => ['subject', 'body', 'evidence'],
            'output_keys' => ['verdict', 'issues', 'rewrite_suggestions', 'unsupported_claims', 'evidence_ids'],
            'max_words' => 150,
        ],
        'reply_next_action' => [
            'label' => 'Reply Next Action',
            'purpose' => 'Recommend a human next step from a prospect reply. Never compose or send a reply.',
            'required' => ['reply_text', 'evidence'],
            'output_keys' => ['category', 'summary', 'recommended_action', 'confidence', 'evidence_ids'],
            'max_words' => 100,
        ],
        'proposal_scope_review' => [
            'label' => 'Proposal Scope Review',
            'purpose' => 'Identify ambiguity, missing deliverables, dependencies and ungrounded promises in a proposal.',
            'required' => ['scope', 'deliverables', 'evidence'],
            'output_keys' => ['risks', 'missing_details', 'unsupported_promises', 'questions', 'evidence_ids'],
            'max_words' => 150,
        ],
    ],
];
