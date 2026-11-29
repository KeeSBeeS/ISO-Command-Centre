<?php

namespace App\Http\Controllers;

use App\Models\AssetType;
use App\Models\EquipmentField;
use App\Models\EquipmentType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin → Asset settings: the lists management keeps. Removing an entry that
 * is in use only hides it, so nothing already recorded is lost; an unused
 * entry is deleted.
 */
class AssetSettingsController extends Controller
{
    public function index()
    {
        abort_unless(Schema::hasTable('equipment_types'), 404, 'Install the v3.4.0 update first.');

        return view('settings.assets.index', [
            'assetTypes' => AssetType::withCount('assets')->orderBy('sort_order')->orderBy('name')->get(),
            'equipmentTypes' => EquipmentType::withCount(['equipment', 'fields'])->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    // Asset types

    public function storeAssetType(Request $request)
    {
        $data = $this->validatedType($request, 'asset_types');
        AssetType::create($data + ['slug' => $this->uniqueSlug('asset_types', $data['name']), 'is_active' => true]);

        return back()->with('success', 'Asset type added.');
    }

    public function updateAssetType(Request $request, AssetType $assetType)
    {
        $data = $this->validatedType($request, 'asset_types', $assetType->id);
        $assetType->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Asset type saved.');
    }

    public function destroyAssetType(AssetType $assetType)
    {
        if ($assetType->assets()->withTrashed()->exists()) {
            $assetType->update(['is_active' => false]);

            return back()->with('success', $assetType->name.' is in use, so it was hidden instead of deleted. Existing assets keep it.');
        }
        $assetType->delete();

        return back()->with('success', $assetType->name.' removed.');
    }

    // Equipment types and their fields

    public function storeEquipmentType(Request $request)
    {
        $data = $this->validatedType($request, 'equipment_types');
        $type = EquipmentType::create($data + ['slug' => $this->uniqueSlug('equipment_types', $data['name']), 'is_active' => true]);

        return redirect()->route('asset_settings.equipment_types.edit', $type)->with('success', 'Equipment type added. Now add its extra fields.');
    }

    public function editEquipmentType(EquipmentType $equipmentType)
    {
        $equipmentType->load('fields');

        return view('settings.assets.equipment_type', ['type' => $equipmentType]);
    }

    public function updateEquipmentType(Request $request, EquipmentType $equipmentType)
    {
        $data = $this->validatedType($request, 'equipment_types', $equipmentType->id);
        $equipmentType->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Equipment type saved.');
    }

    public function destroyEquipmentType(EquipmentType $equipmentType)
    {
        if ($equipmentType->equipment()->withTrashed()->exists()) {
            $equipmentType->update(['is_active' => false]);

            return redirect()->route('asset_settings.index')->with('success', $equipmentType->name.' is in use, so it was hidden instead of deleted. Existing equipment keeps it.');
        }
        $equipmentType->delete();

        return redirect()->route('asset_settings.index')->with('success', $equipmentType->name.' removed.');
    }

    public function storeField(Request $request, EquipmentType $equipmentType)
    {
        $data = $this->validatedField($request);
        $key = Str::slug($data['label'], '_') ?: 'field';
        $base = $key;
        for ($i = 2; $equipmentType->fields()->where('key', $key)->exists(); $i++) {
            $key = $base.'_'.$i;
        }
        $equipmentType->fields()->create($data + ['key' => mb_substr($key, 0, 60), 'is_active' => true]);

        return back()->with('success', 'Field added.');
    }

    public function updateField(Request $request, EquipmentType $equipmentType, EquipmentField $field)
    {
        abort_unless($field->equipment_type_id === $equipmentType->id, 404);
        // The key stays: it is where existing values are stored.
        $field->update($this->validatedField($request) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Field saved.');
    }

    public function destroyField(EquipmentType $equipmentType, EquipmentField $field)
    {
        abort_unless($field->equipment_type_id === $equipmentType->id, 404);
        $inUse = $equipmentType->equipment()->withTrashed()->get(['details'])
            ->contains(fn ($equipment) => ($equipment->details[$field->key] ?? null) !== null);

        if ($inUse) {
            $field->update(['is_active' => false]);

            return back()->with('success', $field->label.' has values, so it was hidden instead of deleted. The values are kept.');
        }
        $field->delete();

        return back()->with('success', $field->label.' removed.');
    }

    private function validatedType(Request $request, string $table, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique($table, 'name')->ignore($ignoreId)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]) + ['sort_order' => 1000];
    }

    private function validatedField(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'field_type' => ['required', Rule::in(array_keys(EquipmentField::TYPES))],
            'unit' => ['nullable', 'string', 'max:20'],
            'options' => ['nullable', 'required_if:field_type,select', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ], ['options.required_if' => 'Give the choices for a choice list, one per line.']);

        $data['options'] = $data['field_type'] === 'select'
            ? array_values(array_unique(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|,/', (string) ($data['options'] ?? '')))))) : null;
        $data['unit'] = $data['field_type'] === 'number' ? ($data['unit'] ?? null) : null;
        $data['is_required'] = $request->boolean('is_required');
        $data['sort_order'] = $data['sort_order'] ?? 1000;

        return $data;
    }

    private function uniqueSlug(string $table, string $name): string
    {
        $base = Str::slug($name) ?: 'type';
        $slug = $base;
        for ($i = 2; DB::table($table)->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
