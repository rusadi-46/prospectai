<?php

namespace App\Domain\Outreach\Services;

use App\Domain\Leads\Models\Lead;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Proposals\Models\Proposal;

class EmailDraftService
{
    public function create(Lead $lead, Proposal $proposal, string $recipient): OutreachMessage
    {
        return OutreachMessage::create([
            'lead_id' => $lead->id,
            'proposal_id' => $proposal->id,
            'recipient_email' => $recipient,
            'subject' => 'A few digital improvement ideas for '.$lead->business_name,
            'body' => "Hello,\n\nI came across {$lead->business_name} and reviewed some publicly available information about your website. I noticed a few areas that may be worth exploring:\n\n- Review your website structure and service pages\n- Improve technical SEO and content discoverability\n- Consider whether an AI-assisted inquiry workflow would be useful\n\nI have prepared an initial proposal for discussion. The observations are preliminary and can be validated together.\n\nWould you be open to a short conversation?\n\nBest regards,\n[Your name]\n\nIf this is not relevant, reply and I will not contact you again.",
            'status' => 'draft',
        ]);
    }
}
