<?php

namespace App\Http\Controllers;

use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Services\ProposalDocument;
use App\Domain\Proposals\Services\ProposalSharing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The client's online proposal (/p/{token}): no login. The 40-character random token is the only key, drafts are
 * never reachable, and the page is marked noindex. Opening it and answering it are recorded for the sales team.
 */
class PublicProposalController extends Controller
{
    private const VISIBLE = ['sent', 'approved', 'accepted', 'rejected'];

    public function show(Request $request, string $token, ProposalDocument $document, ProposalSharing $sharing)
    {
        $proposal = $this->find($token);
        $sharing->recordView($proposal, $request);

        return response()
            ->view('sales.proposal-print', $document->data($proposal, public: true) + ['answered' => session('answered')])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function respond(Request $request, string $token, ProposalSharing $sharing)
    {
        $proposal = $this->find($token);
        $data = $request->validate([
            'type' => ['required', Rule::in(ProposalSharing::RESPONSES)],
            'name' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'required_if:type,question', 'string', 'max:2000'],
            'website' => ['prohibited'],   // honeypot: hidden field only bots fill in
        ], ['message.required_if' => 'Tuliskan pertanyaan Anda.']);

        // A decided proposal keeps its decision; later clicks are still logged as messages.
        if (in_array($proposal->status, ['accepted', 'rejected'], true) && in_array($data['type'], ['accept', 'decline'], true)) {
            return back()->with('answered', $proposal->client_response);
        }
        $sharing->respond($proposal, $request, $data['type'], $data['name'] ?? null, $data['message'] ?? null);

        return back()->with('answered', $data['type']);
    }

    private function find(string $token): Proposal
    {
        abort_unless(strlen($token) === 40 && ctype_alnum($token), 404);

        return Proposal::where('share_token', $token)->whereIn('status', self::VISIBLE)->firstOrFail();
    }
}
