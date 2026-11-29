<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\ClientAsset;
use App\Models\Customer;
use App\Models\EquipmentService;
use App\Models\EquipmentType;
use App\Models\InstalledEquipment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Equipment we fit or service on an asset. The type is picked first and
 * brings its own extra fields (EquipmentField), stored in `details`.
 */
class InstalledEquipmentController extends Controller
{
    use ScopesClientAccess;

    public function create(Request $request, Customer $customer, ClientAsset $asset)
    {
        $this->requireAssets();
        $plant = $this->authorizeAsset($request, $customer, $asset);
        $types = EquipmentType::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $type = $request->filled('type') ? $types->firstWhere('id', (int) $request->query('type')) : null;

        if (! $type) {
            return view('clients.equipment.pick_type', ['customer' => $customer, 'site' => $plant->site, 'plant' => $plant, 'asset' => $asset, 'types' => $types]);
        }

        $type->load('activeFields');

        return view('clients.equipment.form', [
            'customer' => $customer, 'site' => $plant->site, 'plant' => $plant, 'asset' => $asset, 'type' => $type,
            'equipment' => new InstalledEquipment(['quantity' => 1, 'supplied_by_us' => true, 'installed_on' => today(), 'status' => 'active', 'details' => []]),
        ]);
    }

    public function store(Request $request, Customer $customer, ClientAsset $asset)
    {
        $this->requireAssets();
        $this->authorizeAsset($request, $customer, $asset);
        $type = EquipmentType::where('is_active', true)->findOrFail((int) $request->input('equipment_type_id'));
        $data = $this->validated($request, $type);

        $equipment = $asset->equipment()->create($data + [
            'equipment_type_id' => $type->id,
            'status' => 'active',
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('clients.equipment.show', [$customer, $equipment])->with('success', $equipment->label().' added.');
    }

    public function show(Request $request, Customer $customer, InstalledEquipment $equipment)
    {
        $this->requireAssets();
        $asset = $this->authorizeEquipment($request, $customer, $equipment);
        $equipment->load(['type.fields', 'photos', 'creator', 'replacedBy', 'replaces', 'services' => fn ($q) => $q->with('photos')]);
        $plant = $asset->plant;

        return view('clients.equipment.show', ['customer' => $customer, 'site' => $plant->site, 'plant' => $plant, 'asset' => $asset, 'equipment' => $equipment]);
    }

    public function edit(Request $request, Customer $customer, InstalledEquipment $equipment)
    {
        $this->requireAssets();
        $asset = $this->authorizeEquipment($request, $customer, $equipment);
        $plant = $asset->plant;
        $type = $equipment->type ?? new EquipmentType(['name' => 'Equipment']);
        $type->setRelation('activeFields', $equipment->type ? $equipment->type->fields->filter(fn ($f) => $f->is_active || array_key_exists($f->key, $equipment->details ?? [])) : collect());

        return view('clients.equipment.form', compact('customer', 'asset', 'plant', 'type', 'equipment') + ['site' => $plant->site]);
    }

    public function update(Request $request, Customer $customer, InstalledEquipment $equipment)
    {
        $this->requireAssets();
        $this->authorizeEquipment($request, $customer, $equipment);
        $data = $this->validated($request, $equipment->type, true);
        // Keep values of fields that were removed from the type since.
        $data['details'] = array_merge($equipment->details ?? [], $data['details']);
        $equipment->update($data);

        return redirect()->route('clients.equipment.show', [$customer, $equipment])->with('success', 'Equipment updated.');
    }

    public function destroy(Request $request, Customer $customer, InstalledEquipment $equipment)
    {
        $this->requireAssets();
        $asset = $this->authorizeEquipment($request, $customer, $equipment);
        $equipment->delete();

        return redirect()->route('clients.assets.show', [$customer, $asset])->with('success', $equipment->label().' deleted.');
    }

    /**
     * Replaces an item with a new one of the same kind. The old item keeps
     * its history, is marked Replaced and links to the new one.
     */
    public function replace(Request $request, Customer $customer, InstalledEquipment $equipment)
    {
        $this->requireAssets();
        $this->authorizeEquipment($request, $customer, $equipment);
        abort_unless($equipment->status === 'active', 422, 'Only active equipment can be replaced.');
        $data = $request->validate([
            'replaced_on' => ['required', 'date', 'before_or_equal:today'],
            'serial_numbers' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $new = DB::transaction(function () use ($equipment, $data, $request) {
            $new = $equipment->replicate(['last_service_on', 'next_service_due', 'replaced_by_id', 'serial_numbers', 'notes', 'created_by']);
            $new->fill([
                'installed_on' => $data['replaced_on'],
                'installed_by' => $request->user()->name,
                'last_service_on' => $data['replaced_on'],
                'serial_numbers' => $data['serial_numbers'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'active',
                'created_by' => $request->user()->id,
            ])->save();

            EquipmentService::create([
                'installed_equipment_id' => $equipment->id, 'serviced_on' => $data['replaced_on'], 'action' => 'removed',
                'performed_by' => $request->user()->name, 'notes' => 'Replaced by a new item.', 'created_by' => $request->user()->id,
            ]);
            $equipment->update(['status' => 'replaced', 'replaced_by_id' => $new->id]);

            return $new;
        });

        return redirect()->route('clients.equipment.show', [$customer, $new])->with('success', 'Replaced. The old item and its history are kept and linked below.');
    }

    private function validated(Request $request, ?EquipmentType $type, bool $editing = false): array
    {
        $rules = [
            'position' => ['nullable', 'string', 'max:255'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_numbers' => ['nullable', 'string', 'max:2000'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'installed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'installed_by' => ['nullable', 'string', 'max:120'],
            'service_interval_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'last_service_on' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
        if ($editing) {
            $rules['status'] = ['required', Rule::in(array_keys(InstalledEquipment::STATUSES))];
        }

        $fields = $type?->exists ? $type->fields()->where('is_active', true)->get() : collect();
        $names = [];
        foreach ($fields as $field) {
            $rules['details.'.$field->key] = $field->rules();
            $names['details.'.$field->key] = $field->label;
        }

        $data = $request->validate($rules, [], $names);
        $data['supplied_by_us'] = $request->boolean('supplied_by_us');

        $details = [];
        foreach ($fields as $field) {
            $value = $request->input('details.'.$field->key);
            $details[$field->key] = match ($field->field_type) {
                'boolean' => $request->boolean('details.'.$field->key),
                'number' => $value === null || $value === '' ? null : 0 + $value,
                default => $value === '' ? null : $value,
            };
        }
        $data['details'] = $details;

        return $data;
    }
}
