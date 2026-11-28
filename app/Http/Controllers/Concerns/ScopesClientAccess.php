<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ClientPlant;
use App\Models\ClientSite;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Shared checks for the client screens: the hierarchy tables exist, the
 * person may see the client (salespeople only see their own), and nested
 * records really belong to the client in the address.
 */
trait ScopesClientAccess
{
    protected function requireHierarchy(): void
    {
        abort_unless(Schema::hasTable('client_sites'), 404, 'Install the v3.3.0 update first.');
    }

    /** Not found rather than forbidden, so clients of others are not revealed. */
    protected function authorizeClient(Request $request, Customer $customer): void
    {
        abort_unless($customer->isVisibleTo($request->user()), 404);
    }

    protected function authorizeSite(Request $request, Customer $customer, ClientSite $site): void
    {
        $this->authorizeClient($request, $customer);
        abort_unless((int) $site->customer_id === (int) $customer->id, 404);
    }

    protected function authorizePlant(Request $request, Customer $customer, ClientPlant $plant): ClientSite
    {
        $site = $plant->site;
        abort_unless($site && ! $site->trashed(), 404);
        $this->authorizeSite($request, $customer, $site);

        return $site;
    }
}
