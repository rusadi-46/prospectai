<?php

namespace App\Http\Controllers;

use App\Domain\Leads\Models\Lead;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Models\ProposalItem;
use App\Domain\Sales\Models\ServiceCatalogItem;
use App\Domain\Sales\Services\ProposalPricingService;
use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SalesProposalController extends Controller
{
    public function create(Request $request, SalesWorkspace $workspace)
    {
        $key = $workspace->key($request);
        $lead = Lead::where('workspace_key', $key)->findOrFail($request->integer('lead_id'));

        return Inertia::render('Sales/ProposalBuilder', [
            'lead' => $lead->only(['id', 'business_name', 'website_url', 'email', 'city']),
            'services' => ServiceCatalogItem::where('workspace_key', $key)->where('is_active', true)->orderBy('name')->get(),
            'currency' => config('prospectai-sales.default_currency', 'IDR'),
            'defaultTaxRate' => config('prospectai-sales.default_tax_rate', 0),
        ]);
    }

    public function store(Request $request, SalesWorkspace $workspace, ProposalPricingService $pricing)
    {
        $key = $workspace->key($request);
        $data = $request->validate([
            'lead_id' => ['required', 'integer', Rule::exists('leads', 'id')->where('workspace_key', $key)],
            'title' => ['required', 'string', 'max:180'],
            'currency' => ['required', 'size:3'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'scope_of_work' => ['nullable', 'string', 'max:15000'],
            'timeline' => ['nullable', 'string', 'max:180'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.service_catalog_id' => ['nullable', 'integer'],
            'items.*.service_name' => ['required', 'string', 'max:180'],
            'items.*.description' => ['nullable', 'string', 'max:2000'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        $lead = Lead::where('workspace_key', $key)->findOrFail($data['lead_id']);
        if ($existing = Proposal::where('lead_id', $lead->id)->where('status', 'draft')->latest('id')->first()) {
            return redirect()->route('proposals.edit', $existing)->with('error', 'Lead ini sudah punya draf proposal. Lengkapi draf yang ada, atau setujui dulu sebelum membuat yang baru.');
        }

        foreach ($data['items'] as $item) {
            if (! empty($item['service_catalog_id'])) {
                abort_unless(ServiceCatalogItem::where('workspace_key', $key)->whereKey($item['service_catalog_id'])->exists(), 422, 'Selected service is outside this workspace.');
            }
        }

        $totals = $pricing->calculate(
            $data['items'],
            (float) ($data['discount_amount'] ?? 0),
            (float) ($data['tax_rate'] ?? 0)
        );

        try {
            $proposal = DB::transaction(function () use ($data, $key, $lead, $totals) {
                $proposal = Proposal::create([
                    'lead_id' => $lead->id,
                    'workspace_key' => $key,
                    'proposal_number' => 'PA-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                    'title' => $data['title'],
                    'version' => 1,
                    'content' => [
                        'lead_name' => $lead->business_name,
                        'generated_by' => 'sales_proposal_builder',
                        'created_at' => now()->toIso8601String(),
                    ],
                    ...$totals,
                    'currency' => strtoupper($data['currency']),
                    'status' => 'draft',
                    'valid_until' => $data['valid_until'] ?? null,
                    'scope_of_work' => $data['scope_of_work'] ?? null,
                    'timeline' => $data['timeline'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($data['items'] as $item) {
                    $quantity = (int) $item['quantity'];
                    $price = (float) $item['unit_price'];
                    ProposalItem::create([
                        'proposal_id' => $proposal->id,
                        'service_catalog_id' => $item['service_catalog_id'] ?? null,
                        'service_name' => $item['service_name'],
                        'description' => $item['description'] ?? null,
                        'quantity' => $quantity,
                        'unit_price' => $price,
                        'subtotal' => round($quantity * $price, 2),
                    ]);
                }

                return $proposal;
            });
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', 'Lead ini sudah punya draf proposal.');
        }

        return redirect()->route('proposals.show', $proposal)->with('success', 'Draf proposal dibuat. Tinjau lalu setujui.');
    }

    public function print(Request $request, SalesWorkspace $workspace, Proposal $proposal)
    {
        abort_unless(($proposal->workspace_key ?? 'internal') === $workspace->key($request), 404);
        $proposal->load(['items', 'lead']);

        return view('sales.proposal-print', ['proposal' => $proposal]);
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
