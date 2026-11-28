<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\Customer;
use App\Models\EquipmentService;
use App\Models\InstalledEquipment;
use App\Services\PhotoStorage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Service visits to installed equipment. The newest sets "last service". */
class EquipmentServiceController extends Controller
{
    use ScopesClientAccess;

    public function create(Request $request, Customer $customer, InstalledEquipment $equipment)
    {
        $this->requireAssets();
        $asset = $this->authorizeEquipment($request, $customer, $equipment);
        $plant = $asset->plant;

        return view('clients.services.form', [
            'customer' => $customer, 'site' => $plant->site, 'plant' => $plant, 'asset' => $asset, 'equipment' => $equipment,
            'service' => new EquipmentService(['serviced_on' => today(), 'action' => 'inspection', 'performed_by' => $request->user()->name]),
        ]);
    }

    public function store(Request $request, Customer $customer, InstalledEquipment $equipment, PhotoStorage $photos)
    {
        $this->requireAssets();
        $this->authorizeEquipment($request, $customer, $equipment);
        abort_unless($equipment->status === 'active', 422, 'This equipment is no longer active.');
        $data = $request->validate([
            'serviced_on' => ['required', 'date', 'before_or_equal:today'],
            'action' => ['required', Rule::in(array_keys(EquipmentService::ACTIONS))],
            'performed_by' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ]);

        $service = $equipment->services()->create($data + ['created_by' => $request->user()->id]);
        foreach ($request->file('photos', []) as $file) {
            $photos->store($file, 'service', $service->id, $request->user()->id);
        }

        if ($data['action'] === 'removed') {
            $equipment->status = 'removed';
        }
        $equipment->refreshLastService();

        return redirect()->route('clients.equipment.show', [$customer, $equipment])->with('success', 'Service recorded.');
    }

    public function destroy(Request $request, Customer $customer, EquipmentService $service)
    {
        $this->requireAssets();
        $equipment = $this->authorizeService($request, $customer, $service);
        $service->delete();
        $equipment->refreshLastService();

        return redirect()->route('clients.equipment.show', [$customer, $equipment])->with('success', 'Service record deleted.');
    }
}
