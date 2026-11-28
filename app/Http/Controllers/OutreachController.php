<?php

namespace App\Http\Controllers;

use App\Domain\Leads\Models\Lead;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Outreach\Services\ApprovedEmailSender;
use App\Domain\Outreach\Services\EmailDraftService;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Services\ProposalSharing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OutreachController extends Controller
{
    public function index()
    {
        // Standalone emails only. Campaign messages are reviewed one by one inside their campaign.
        return Inertia::render('Outreach/Index', [
            'messages' => OutreachMessage::whereNull('campaign_id')->latest()->paginate(20),
        ]);
    }

    public function draft(Request $request, Lead $lead, Proposal $proposal, EmailDraftService $service)
    {
        abort_unless($proposal->lead_id === $lead->id, 404);
        abort_unless($proposal->status === 'approved', 409, 'Setujui proposal terlebih dulu.');
        $data = $request->validate(['recipient_email' => 'required|email|max:255']);

        $pending = OutreachMessage::whereNull('campaign_id')->where('proposal_id', $proposal->id)
            ->whereRaw('lower(recipient_email) = ?', [strtolower($data['recipient_email'])])->whereIn('status', ['draft', 'approved'])->exists();
        if ($pending) {
            return redirect()->route('outreach.index')->with('error', 'Draf email ke penerima ini untuk proposal ini sudah ada. Edit atau kirim yang sudah ada.');
        }
        try {
            $service->create($lead, $proposal, $data['recipient_email']);
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('outreach.index')->with('error', 'Draf email ke penerima ini sudah ada.');
        }

        return redirect()->route('outreach.index')->with('success', 'Draf email dibuat. Tinjau, setujui, lalu kirim.');
    }

    public function update(Request $request, OutreachMessage $message)
    {
        $this->standalone($message);
        abort_unless($message->status === 'draft', 409, 'Hanya draf yang bisa diedit. Batalkan persetujuan dulu.');
        $data = $request->validate([
            'recipient_email' => 'required|email|max:255',
            'subject' => 'required|string|max:200',
            'body' => 'required|string|max:10000',
        ]);
        try {
            $message->update($data);
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', 'Sudah ada draf email ke penerima ini untuk proposal yang sama.');
        }

        return back()->with('success', 'Draf email diperbarui.');
    }

    public function approve(Request $request, OutreachMessage $message)
    {
        $this->standalone($message);
        abort_unless($message->status === 'draft', 409);
        $message->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);

        return back()->with('success', 'Email disetujui. Belum dikirim.');
    }

    /** Pull an approved (not yet sent) email back to draft so it can be edited again. */
    public function unapprove(OutreachMessage $message)
    {
        $this->standalone($message);
        abort_unless($message->status === 'approved', 409);
        $message->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);

        return back()->with('success', 'Persetujuan dibatalkan. Email kembali menjadi draf.');
    }

    public function send(OutreachMessage $message, ApprovedEmailSender $sender)
    {
        $this->standalone($message);
        $sender->send($message);

        // A proposal that went out by e-mail gets the same H+3 / H+7 reminders as a shared link.
        $proposal = $message->proposal_id ? Proposal::find($message->proposal_id) : null;
        if ($proposal && $message->fresh()->status === 'sent') {
            app(ProposalSharing::class)->scheduleFollowUps($proposal, request()->user()?->id);
        }

        return back()->with('success', 'Email yang disetujui terkirim. Follow-up hari ke-3 dan ke-7 dijadwalkan.');
    }

    public function destroy(OutreachMessage $message)
    {
        $this->standalone($message);
        abort_unless(in_array($message->status, ['draft', 'approved', 'failed'], true), 409, 'Email yang sudah terkirim tidak bisa dihapus.');
        $message->delete();

        return back()->with('success', 'Draf email dihapus.');
    }

    private function standalone(OutreachMessage $message): void
    {
        abort_if($message->campaign_id !== null, 404);
    }
}
