<?php

namespace App\Http\Controllers;

use App\Domain\Leads\Models\Lead;
use Inertia\Inertia;

class CrmController extends Controller
{
    public function index()
    {
        $statuses = ['new', 'audited', 'qualified', 'proposal_ready', 'contacted', 'replied', 'meeting', 'negotiation', 'won', 'lost'];
        $pipeline = collect($statuses)->mapWithKeys(fn ($status) => [$status => Lead::where('status', $status)->latest()->get(['id', 'business_name', 'city', 'lead_score'])]);

        return Inertia::render('CRM/Index', ['pipeline' => $pipeline]);
    }
}
