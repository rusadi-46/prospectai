<?php

namespace App\Http\Controllers;

use App\Domain\Sales\Models\ServiceCatalogItem;
use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ServiceCatalogController extends Controller
{
    public function index(Request $request, SalesWorkspace $workspace)
    {
        return Inertia::render('Sales/Services', [
            'services' => ServiceCatalogItem::where('workspace_key', $workspace->key($request))->orderBy('category')->orderBy('name')->get(),
            'currency' => config('prospectai-sales.default_currency', 'IDR'),
        ]);
    }

    public function store(Request $request, SalesWorkspace $workspace)
    {
        $key = $workspace->key($request);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:80', Rule::unique('service_catalog', 'code')->where('workspace_key', $key)],
            'name' => ['required', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:3000'],
            'billing_type' => ['required', Rule::in(['fixed', 'hourly', 'monthly', 'custom'])],
            'default_price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'size:3'],
        ]);

        ServiceCatalogItem::create([...$data, 'workspace_key' => $key, 'is_active' => true]);

        return back()->with('success', 'Service created.');
    }

    public function update(Request $request, SalesWorkspace $workspace, ServiceCatalogItem $service)
    {
        abort_unless($service->workspace_key === $workspace->key($request), 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:3000'],
            'billing_type' => ['sometimes', Rule::in(['fixed', 'hourly', 'monthly', 'custom'])],
            'default_price' => ['sometimes', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $service->update($data);

        return back()->with('success', 'Service updated.');
    }

    public function destroy(Request $request, SalesWorkspace $workspace, ServiceCatalogItem $service)
    {
        abort_unless($service->workspace_key === $workspace->key($request), 404);
        $service->update(['is_active' => false]);

        return back()->with('success', 'Service archived.');
    }
}
