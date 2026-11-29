<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ClientAsset;
use App\Models\ClientPlant;
use App\Models\ClientSite;
use App\Models\Customer;
use App\Models\EquipmentService;
use App\Models\InstalledEquipment;
use App\Models\OilSample;
use App\Models\OilSamplePoint;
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

    protected function requireAssets(): void
    {
        abort_unless(Schema::hasTable('installed_equipment'), 404, 'Install the v3.4.0 update first.');
    }

    /** The asset's plant, after checking the whole chain up to the client in the address. */
    protected function authorizeAsset(Request $request, Customer $customer, ClientAsset $asset): ClientPlant
    {
        $plant = $asset->plant;
        abort_unless($plant && ! $plant->trashed(), 404);
        $this->authorizePlant($request, $customer, $plant);

        return $plant;
    }

    protected function authorizeEquipment(Request $request, Customer $customer, InstalledEquipment $equipment): ClientAsset
    {
        $asset = $equipment->asset;
        abort_unless($asset && ! $asset->trashed(), 404);
        $this->authorizeAsset($request, $customer, $asset);

        return $asset;
    }

    protected function authorizeService(Request $request, Customer $customer, EquipmentService $service): InstalledEquipment
    {
        $equipment = $service->equipment;
        abort_unless($equipment && ! $equipment->trashed(), 404);
        $this->authorizeEquipment($request, $customer, $equipment);

        return $equipment;
    }

    protected function requireOil(): void
    {
        abort_unless(Schema::hasTable('oil_samples'), 404, 'Install the v3.5.0 update first.');
    }

    protected function authorizePoint(Request $request, Customer $customer, OilSamplePoint $point): ClientAsset
    {
        $asset = $point->asset;
        abort_unless($asset && ! $asset->trashed(), 404);
        $this->authorizeAsset($request, $customer, $asset);

        return $asset;
    }

    protected function authorizeSample(Request $request, Customer $customer, OilSample $sample): OilSamplePoint
    {
        $point = $sample->point;
        abort_unless($point && ! $point->trashed(), 404);
        $this->authorizePoint($request, $customer, $point);

        return $point;
    }
}
