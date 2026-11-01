<?php

namespace App\Http\Controllers;

use App\Domain\Leads\Models\Lead;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Outreach\Services\ApprovedEmailSender;
use App\Domain\Outreach\Services\EmailDraftService;
use App\Domain\Proposals\Models\Proposal;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OutreachController extends Controller
{
    public function index()
    {
        return Inertia::render('Outreach/Index', ['messages' => OutreachMessage::latest()->paginate(20)]);
    }

    public function draft(Request $request, Lead $lead, Proposal $proposal, EmailDraftService $service)
    {
        abort_unless($proposal->lead_id === $lead->id, 404);
        $data = $request->validate(['recipient_email' => 'required|email|max:255']);
        $message = $service->create($lead, $proposal, $data['recipient_email']);

        return back()->with('success', 'Email draft created. Review before approval.');
    }

    public function approve(Request $request, OutreachMessage $message)
    {
        abort_unless($message->status === 'draft', 409);
        $message->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);

        return back()->with('success', 'Email approved. It has not been sent yet.');
    }

    public function send(OutreachMessage $message, ApprovedEmailSender $sender)
    {
        $sender->send($message);

        return back()->with('success', 'Approved email sent.');
    }
}
