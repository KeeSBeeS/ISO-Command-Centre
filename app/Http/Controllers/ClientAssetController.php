<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\AssetType;
use App\Models\ClientAsset;
use App\Models\ClientPlant;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/** The client's machines on a plant, such as Mill A. */
class ClientAssetController extends Controller
{
    use ScopesClientAccess;

    public function create(Request $request, Customer $customer, ClientPlant $plant)
    {
        $this->requireAssets();
        $site = $this->authorizePlant($request, $customer, $plant);

        return view('clients.assets.form', $this->formData($customer, $site, $plant, new ClientAsset(['status' => 'in_service'])));
    }

    public function store(Request $request, Customer $customer, ClientPlant $plant)
    {
        $this->requireAssets();
        $this->authorizePlant($request, $customer, $plant);
        $asset = $plant->assets()->create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('clients.assets.show', [$customer, $asset])->with('success', $asset->name.' added. Now add the equipment on it.');
    }

    public function show(Request $request, Customer $customer, ClientAsset $asset)
    {
        $this->requireAssets();
        $plant = $this->authorizeAsset($request, $customer, $asset);
        $asset->load(['type', 'creator', 'photos', 'equipment' => fn ($q) => $q->with('type')->orderByRaw("case status when 'active' then 0 else 1 end")->orderBy('position')]);
        if (Schema::hasTable('oil_samples')) {
            $asset->load(['samplePoints.latestSample']);
        }

        return view('clients.assets.show', ['customer' => $customer, 'site' => $plant->site, 'plant' => $plant, 'asset' => $asset]);
    }

    public function edit(Request $request, Customer $customer, ClientAsset $asset)
    {
        $this->requireAssets();
        $plant = $this->authorizeAsset($request, $customer, $asset);

        return view('clients.assets.form', $this->formData($customer, $plant->site, $plant, $asset));
    }

    public function update(Request $request, Customer $customer, ClientAsset $asset)
    {
        $this->requireAssets();
        $this->authorizeAsset($request, $customer, $asset);
        $asset->update($this->validated($request, $asset->asset_type_id));

        return redirect()->route('clients.assets.show', [$customer, $asset])->with('success', 'Asset updated.');
    }

    public function destroy(Request $request, Customer $customer, ClientAsset $asset)
    {
        $this->requireAssets();
        $plant = $this->authorizeAsset($request, $customer, $asset);
        $asset->delete();

        return redirect()->route('clients.plants.show', [$customer, $plant])->with('success', $asset->name.' deleted. Its equipment is hidden with it and comes back if it is restored.');
    }

    private function formData(Customer $customer, $site, ClientPlant $plant, ClientAsset $asset): array
    {
        return [
            'customer' => $customer,
            'site' => $site,
            'plant' => $plant,
            'asset' => $asset,
            'types' => AssetType::where('is_active', true)->orWhere('id', $asset->asset_type_id)->orderBy('sort_order')->orderBy('name')->get(),
            // Areas already used on this plant, offered while typing.
            'areas' => ClientAsset::where('client_plant_id', $plant->id)->whereNotNull('area')->distinct()->orderBy('area')->pluck('area'),
        ];
    }

    private function validated(Request $request, ?int $currentTypeId = null): array
    {
        $typeIds = AssetType::where('is_active', true)->pluck('id')->push($currentTypeId)->filter()->all();

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'asset_type_id' => ['nullable', 'integer', Rule::in($typeIds)],
            'area' => ['nullable', 'string', 'max:120'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'criticality' => ['nullable', Rule::in(array_keys(ClientAsset::CRITICALITY))],
            'status' => ['required', Rule::in(array_keys(ClientAsset::STATUSES))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
