<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\ClientSite;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A client's sites. Every site needs a town and province. */
class ClientSiteController extends Controller
{
    use ScopesClientAccess;

    public function create(Request $request, Customer $customer)
    {
        $this->requireHierarchy();
        $this->authorizeClient($request, $customer);

        return view('clients.sites.form', ['customer' => $customer, 'site' => new ClientSite(['country' => 'South Africa'])]);
    }

    public function store(Request $request, Customer $customer)
    {
        $this->requireHierarchy();
        $this->authorizeClient($request, $customer);
        $site = $customer->sites()->create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('clients.show', $customer)->withFragment('site-'.$site->id)->with('success', 'Site added.');
    }

    public function edit(Request $request, Customer $customer, ClientSite $site)
    {
        $this->requireHierarchy();
        $this->authorizeSite($request, $customer, $site);

        return view('clients.sites.form', compact('customer', 'site'));
    }

    public function update(Request $request, Customer $customer, ClientSite $site)
    {
        $this->requireHierarchy();
        $this->authorizeSite($request, $customer, $site);
        $site->update($this->validated($request));

        return redirect()->route('clients.show', $customer)->withFragment('site-'.$site->id)->with('success', 'Site updated.');
    }

    public function destroy(Request $request, Customer $customer, ClientSite $site)
    {
        $this->requireHierarchy();
        $this->authorizeSite($request, $customer, $site);
        $site->delete();

        return redirect()->route('clients.show', $customer)->with('success', 'Site deleted. Its plants and contacts are hidden with it and come back if it is restored.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'town' => ['required', 'string', 'max:120'],
            'province' => ['required', 'string', Rule::in(ClientSite::PROVINCES)],
            'country' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:2000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]) + ['country' => 'South Africa'];
    }
}
