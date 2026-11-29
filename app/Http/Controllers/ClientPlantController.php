<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\ClientPlant;
use App\Models\ClientSite;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** Plants on a client site. */
class ClientPlantController extends Controller
{
    use ScopesClientAccess;

    public function create(Request $request, Customer $customer, ClientSite $site)
    {
        $this->requireHierarchy();
        $this->authorizeSite($request, $customer, $site);

        return view('clients.plants.form', ['customer' => $customer, 'site' => $site, 'plant' => new ClientPlant]);
    }

    public function store(Request $request, Customer $customer, ClientSite $site)
    {
        $this->requireHierarchy();
        $this->authorizeSite($request, $customer, $site);
        $site->plants()->create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('clients.show', $customer)->withFragment('site-'.$site->id)->with('success', 'Plant added.');
    }

    /** The plant page: its assets grouped by area, with equipment that is due or overdue. */
    public function show(Request $request, Customer $customer, ClientPlant $plant)
    {
        $this->requireHierarchy();
        $site = $this->authorizePlant($request, $customer, $plant);
        $plant->load(['contacts' => fn ($q) => $q->with('role')->orderBy('status')->orderBy('first_name')]);

        $assets = collect();
        if (Schema::hasTable('client_assets') && $request->user()->hasPermission('assets.view')) {
            $assets = $plant->assets()
                ->with(['type', 'equipment' => fn ($q) => $q->where('status', 'active')])
                ->get();
        }
        $areas = $assets->groupBy(fn ($asset) => $asset->area ?: '');

        return view('clients.plants.show', compact('customer', 'site', 'plant', 'assets', 'areas'));
    }

    public function edit(Request $request, Customer $customer, ClientPlant $plant)
    {
        $this->requireHierarchy();
        $site = $this->authorizePlant($request, $customer, $plant);

        return view('clients.plants.form', compact('customer', 'site', 'plant'));
    }

    public function update(Request $request, Customer $customer, ClientPlant $plant)
    {
        $this->requireHierarchy();
        $site = $this->authorizePlant($request, $customer, $plant);
        $plant->update($this->validated($request));

        return redirect()->route('clients.show', $customer)->withFragment('site-'.$site->id)->with('success', 'Plant updated.');
    }

    public function destroy(Request $request, Customer $customer, ClientPlant $plant)
    {
        $this->requireHierarchy();
        $site = $this->authorizePlant($request, $customer, $plant);
        $plant->delete();

        return redirect()->route('clients.show', $customer)->withFragment('site-'.$site->id)->with('success', 'Plant deleted. Its contacts are hidden with it and come back if it is restored.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
