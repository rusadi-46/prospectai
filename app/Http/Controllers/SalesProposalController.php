<?php

namespace App\Http\Controllers;

use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Services\ProposalDocument;
use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SalesProposalController extends Controller
{
    public function print(Request $request, SalesWorkspace $workspace, Proposal $proposal, ProposalDocument $document)
    {
        abort_unless(($proposal->workspace_key ?? 'internal') === $workspace->key($request), 404);

        return view('sales.proposal-print', $document->data($proposal));
    }

    public function status(Request $request, SalesWorkspace $workspace, Proposal $proposal)
    {
        abort_unless(($proposal->workspace_key ?? 'internal') === $workspace->key($request), 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(['draft', 'sent', 'accepted', 'rejected'])],
        ]);

        $allowed = [
            'draft' => ['sent'],
            'sent' => ['accepted', 'rejected', 'draft'],
            'accepted' => [],
            'rejected' => ['draft'],
        ];
        abort_unless(in_array($data['status'], $allowed[$proposal->status] ?? [], true), 422, 'Invalid proposal status transition.');
        if ($data['status'] === 'draft' && Proposal::where('lead_id', $proposal->lead_id)->where('status', 'draft')->exists()) {
            return back()->with('error', 'Lead ini sudah punya draf proposal lain.');
        }

        $timestamps = match ($data['status']) {
            'sent' => ['sent_at' => now()],
            'accepted' => ['accepted_at' => now()],
            'rejected' => ['rejected_at' => now()],
            default => [],
        };

        $proposal->update(['status' => $data['status'], ...$timestamps]);

        return back()->with('success', 'Proposal status updated. No email has been sent.');
    }
}
