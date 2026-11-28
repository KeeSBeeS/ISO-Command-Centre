<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\ClientAsset;
use App\Models\Customer;
use App\Models\OilApplication;
use App\Models\OilSamplePoint;
use App\Oil\TrendService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Oil compartments on an asset, and the trend page of each. */
class OilSamplePointController extends Controller
{
    use ScopesClientAccess;

    public function create(Request $request, Customer $customer, ClientAsset $asset)
    {
        $this->requireOil();
        $plant = $this->authorizeAsset($request, $customer, $asset);

        return view('oil.points.form', [
            'customer' => $customer, 'site' => $plant->site, 'plant' => $plant, 'asset' => $asset,
            'point' => new OilSamplePoint(['application' => 'gearbox', 'is_active' => true]),
            'applications' => OilApplication::options(),
            'next' => $request->query('next'),
        ]);
    }

    public function store(Request $request, Customer $customer, ClientAsset $asset)
    {
        $this->requireOil();
        $this->authorizeAsset($request, $customer, $asset);
        $point = $asset->samplePoints()->create($this->validated($request) + ['created_by' => $request->user()->id, 'is_active' => true]);

        if ($request->input('next') === 'reading' && $request->user()->hasPermission('oil.create')) {
            return redirect()->route('oil.samples.create', [$customer, $point])->with('success', $point->name.' added. Now enter the reading.');
        }

        return redirect()->route('oil.points.show', [$customer, $point])->with('success', $point->name.' added.');
    }

    public function show(Request $request, Customer $customer, OilSamplePoint $point, TrendService $trends)
    {
        $this->requireOil();
        $asset = $this->authorizePoint($request, $customer, $point);
        $readings = $trends->readings($point);

        return view('oil.points.show', [
            'customer' => $customer, 'site' => $asset->plant->site, 'plant' => $asset->plant, 'asset' => $asset, 'point' => $point,
            'readings' => $readings->reverse()->values(),
            'series' => $trends->series($point, $readings),
        ]);
    }

    public function edit(Request $request, Customer $customer, OilSamplePoint $point)
    {
        $this->requireOil();
        $asset = $this->authorizePoint($request, $customer, $point);

        return view('oil.points.form', [
            'customer' => $customer, 'site' => $asset->plant->site, 'plant' => $asset->plant, 'asset' => $asset, 'point' => $point,
            'applications' => OilApplication::options(false), 'next' => null,
        ]);
    }

    public function update(Request $request, Customer $customer, OilSamplePoint $point)
    {
        $this->requireOil();
        $this->authorizePoint($request, $customer, $point);
        $point->update($this->validated($request) + ['is_active' => $request->boolean('is_active')]);

        // Readings not yet approved are judged again against the new details.
        $point->samples()->where('status', '!=', 'approved')->get()->each->reevaluate();

        return redirect()->route('oil.points.show', [$customer, $point])->with('success', 'Sample point updated.');
    }

    public function destroy(Request $request, Customer $customer, OilSamplePoint $point)
    {
        $this->requireOil();
        $asset = $this->authorizePoint($request, $customer, $point);
        $point->delete();

        return redirect()->route('clients.assets.show', [$customer, $asset])->with('success', $point->name.' deleted. Its readings are hidden with it and come back if it is restored.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'application' => ['required', Rule::in(array_keys(OilApplication::options(false)))],
            'oil_brand' => ['nullable', 'string', 'max:120'],
            'oil_product' => ['nullable', 'string', 'max:120'],
            'iso_vg' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'reference_visc40' => ['nullable', 'numeric', 'min:0.1', 'max:100000'],
            'reference_visc100' => ['nullable', 'numeric', 'min:0.1', 'max:100000'],
            'capacity_l' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
