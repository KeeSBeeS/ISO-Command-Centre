<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\ClientAsset;
use App\Models\ClientPhoto;
use App\Models\Customer;
use App\Models\EquipmentService;
use App\Models\InstalledEquipment;
use App\Services\PhotoStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Adding, showing and deleting photos. Every photo is checked against the client in the address. */
class ClientPhotoController extends Controller
{
    use ScopesClientAccess;

    public function store(Request $request, Customer $customer, PhotoStorage $photos)
    {
        $this->requireAssets();
        $data = $request->validate([
            'owner_type' => ['required', Rule::in(array_keys(ClientPhoto::OWNERS))],
            'owner_id' => ['required', 'integer'],
            'caption' => ['nullable', 'string', 'max:255'],
            'photos' => ['required', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ], ['photos.required' => 'Choose at least one photo.', 'photos.*.max' => 'A photo is larger than 12 MB.']);

        $owner = $this->authorizedOwner($request, $customer, $data['owner_type'], (int) $data['owner_id']);
        foreach ($request->file('photos', []) as $file) {
            $photos->store($file, $data['owner_type'], $owner->id, $request->user()->id, $data['caption'] ?? null);
        }

        return back()->with('success', count($request->file('photos', [])) === 1 ? 'Photo added.' : 'Photos added.');
    }

    public function show(Request $request, Customer $customer, ClientPhoto $photo, string $size, PhotoStorage $photos)
    {
        $this->requireAssets();
        $this->authorizedOwner($request, $customer, $photo->photoable_type, (int) $photo->photoable_id);

        return $photos->response($photo, $size === 'thumb');
    }

    public function destroy(Request $request, Customer $customer, ClientPhoto $photo)
    {
        $this->requireAssets();
        $this->authorizedOwner($request, $customer, $photo->photoable_type, (int) $photo->photoable_id);
        $photo->delete();

        return back()->with('success', 'Photo deleted. It can be restored from the client page.');
    }

    private function authorizedOwner(Request $request, Customer $customer, string $type, int $id): Model
    {
        $owner = match ($type) {
            'asset' => ClientAsset::find($id),
            'equipment' => InstalledEquipment::find($id),
            'service' => EquipmentService::find($id),
            default => null,
        };
        abort_unless($owner, 404);

        match ($type) {
            'asset' => $this->authorizeAsset($request, $customer, $owner),
            'equipment' => $this->authorizeEquipment($request, $customer, $owner),
            'service' => $this->authorizeService($request, $customer, $owner),
        };

        return $owner;
    }
}
