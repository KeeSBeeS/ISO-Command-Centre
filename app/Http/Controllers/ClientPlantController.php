<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\ClientPlant;
use App\Models\ClientSite;
use App\Models\Customer;
use Illuminate\Http\Request;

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
