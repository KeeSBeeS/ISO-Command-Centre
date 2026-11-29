<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\ClientAsset;
use App\Models\ClientChange;
use App\Models\ClientContact;
use App\Models\ClientPhoto;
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
 * Clients (the `customers` table). Shown as "Clients" since v3.3.0.
 * Salespeople add clients but cannot edit or delete them, and only see
 * the clients they added (see Customer::scopeVisibleTo()).
 */
class CustomerController extends Controller
{
    use ScopesClientAccess;

    public function index(Request $request)
    {
        abort_unless(Schema::hasTable('customers'), 404, 'Run the v2.6.10 update first.');
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $showDeleted = $status === 'deleted' && $user->hasPermission('clients.restore');
        $hierarchy = Schema::hasTable('client_sites');

        $customers = Customer::query()
            ->visibleTo($user)
            ->when($showDeleted, fn ($query) => $query->onlyTrashed())
            ->with('creator')
            ->when($hierarchy, fn ($query) => $query->withCount('sites'))
            ->when($search !== '', function ($query) use ($search, $hierarchy) {
                $query->where(function ($inner) use ($search, $hierarchy) {
                    $inner->where('company_name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%");
                    if (Schema::hasColumn('customers', 'location')) {
                        $inner->orWhere('location', 'like', "%{$search}%")->orWhere('industry', 'like', "%{$search}%");
                    }
                    if ($hierarchy) {
                        $inner->orWhereHas('sites', fn ($sites) => $sites->where('name', 'like', "%{$search}%")->orWhere('town', 'like', "%{$search}%"));
                    }
                });
            })
            ->when(in_array($status, ['active', 'inactive'], true), fn ($query) => $query->where('status', $status))
            ->orderBy('company_name')
            ->paginate(20)
            ->withQueryString();

        $visible = Customer::query()->visibleTo($user);
        $stats = [
            'total' => (clone $visible)->count(),
            'active' => (clone $visible)->where('status', 'active')->count(),
            'sites' => $hierarchy ? ClientSite::whereIn('customer_id', (clone $visible)->select('id'))->count() : 0,
            'contacts' => $hierarchy ? ClientContact::whereHas('site', fn ($q) => $q->whereIn('customer_id', (clone $visible)->select('id')))->count() : 0,
        ];

        return view('clients.index', compact('customers', 'search', 'status', 'stats', 'showDeleted', 'hierarchy'));
    }

    public function create()
    {
        abort_unless(Schema::hasTable('customers'), 404, 'Run the v2.6.10 update first.');

        return view('clients.create', ['customer' => new Customer(['status' => 'active'])]);
    }

    public function store(Request $request)
    {
        abort_unless(Schema::hasTable('customers'), 404, 'Run the v2.6.10 update first.');
        $data = $request->validate($this->rules(false));
        $data['status'] = 'active';
        $data['created_by'] = $request->user()->id;
        $customer = Customer::create($data);

        return redirect()->route('clients.show', $customer)->with('success', 'Client added. Now add its sites.');
    }

    /** Names of existing clients like the one being typed, so nobody adds a duplicate. */
    public function similar(Request $request)
    {
        $typed = self::normaliseName((string) $request->query('name', ''));
        if (mb_strlen($typed) < 3) {
            return response()->json(['own' => [], 'others' => 0]);
        }

        // Every client is compared, including ones this person cannot see:
        // a duplicate is a duplicate. Those are only counted, never named.
        $user = $request->user();
        $matches = Customer::query()->get(['id', 'company_name', 'created_by'])
            ->filter(fn (Customer $c) => self::namesLookAlike($typed, self::normaliseName((string) $c->company_name)));
        $visible = $matches->filter(fn (Customer $c) => $c->isVisibleTo($user));

        return response()->json([
            'own' => $visible->take(5)->map(fn ($c) => ['name' => $c->company_name, 'url' => route('clients.show', $c)])->values(),
            'others' => $matches->count() - $visible->count(),
        ]);
    }

    /** "DRD Gold Ltd." and "drd gold (pty) ltd" both become "drd gold". */
    private static function normaliseName(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY);
        $legal = ['ltd', 'pty', 'limited', 'inc', 'cc', 'the', 'co', 'company', 'sa', 'rf'];

        return implode(' ', array_diff($words, $legal));
    }

    private static function namesLookAlike(string $a, string $b): bool
    {
        if ($b === '') {
            return false;
        }
        if (str_contains($a, $b) || str_contains($b, $a)) {
            return true;
        }
        similar_text($a, $b, $percent);
        if ($percent >= 80) {
            return true;
        }

        // A shared distinctive word, e.g. "Sibanye" in "Sibanye-Stillwater".
        $common = ['mining', 'mines', 'gold', 'platinum', 'coal', 'group', 'holdings', 'resources', 'industries', 'south', 'africa', 'african', 'manufacturing', 'engineering', 'services'];
        $distinctive = fn (string $s) => array_filter(explode(' ', $s), fn ($w) => mb_strlen($w) >= 4 && ! in_array($w, $common, true));

        return array_intersect($distinctive($a), $distinctive($b)) !== [];
    }

    public function show(Request $request, Customer $customer)
    {
        $this->authorizeClient($request, $customer);
        $sites = collect();
        if (Schema::hasTable('client_sites')) {
            $sites = $customer->sites()
                ->with([
                    'siteContacts' => fn ($q) => $q->with('role')->orderBy('status')->orderBy('first_name'),
                    'plants' => fn ($q) => Schema::hasTable('client_assets') ? $q->withCount('assets') : $q,
                    'plants.contacts' => fn ($q) => $q->with('role')->orderBy('status')->orderBy('first_name'),
                    'creator',
                ])
                ->get();
        }

        $deleted = $request->user()->hasPermission('clients.restore') && Schema::hasTable('client_sites')
            ? $this->deletedRecords($customer)
            : collect();

        return view('clients.show', compact('customer', 'sites', 'deleted'));
    }

    public function edit(Request $request, Customer $customer)
    {
        $this->authorizeClient($request, $customer);

        return view('clients.edit', compact('customer'));
    }

    public function update(Request $request, Customer $customer)
    {
        $this->authorizeClient($request, $customer);
        $customer->update($request->validate($this->rules(true, $customer->id)));

        return redirect()->route('clients.show', $customer)->with('success', 'Client updated.');
    }

    public function destroy(Request $request, Customer $customer)
    {
        $this->authorizeClient($request, $customer);
        $customer->delete();

        return redirect()->route('clients.index')->with('success', 'Client deleted. It can be restored from the deleted list.');
    }

    public function history(Request $request, Customer $customer)
    {
        $this->authorizeClient($request, $customer);
        $this->requireHierarchy();
        $changes = ClientChange::where('customer_id', $customer->id)->orderByDesc('created_at')->orderByDesc('id')->paginate(50);

        return view('clients.history', compact('customer', 'changes'));
    }

    /** Brings back a deleted client, site, plant or contact. */
    public function restore(Request $request, string $type, int $id)
    {
        $this->requireHierarchy();
        $model = match ($type) {
            'client' => Customer::onlyTrashed()->findOrFail($id),
            'site' => ClientSite::onlyTrashed()->findOrFail($id),
            'plant' => ClientPlant::onlyTrashed()->findOrFail($id),
            'contact' => ClientContact::onlyTrashed()->findOrFail($id),
            'asset' => ClientAsset::onlyTrashed()->findOrFail($id),
            'equipment' => InstalledEquipment::onlyTrashed()->findOrFail($id),
            'service' => EquipmentService::onlyTrashed()->findOrFail($id),
            'photo' => ClientPhoto::onlyTrashed()->findOrFail($id),
            'sample_point' => OilSamplePoint::onlyTrashed()->findOrFail($id),
            'oil_sample' => OilSample::onlyTrashed()->findOrFail($id),
            default => abort(404),
        };

        $customerId = $type === 'client' ? $model->id : $model->changeCustomerId();
        $customer = Customer::withTrashed()->findOrFail($customerId);
        $this->authorizeClient($request, $customer);
        abort_if($type !== 'client' && $customer->trashed(), 422, 'Restore the client first.');

        $model->restore();
        if ($model instanceof EquipmentService) {
            $model->equipment?->refreshLastService();
        }

        return redirect()->route('clients.show', $customer)->with('success', ucfirst($type).' restored.');
    }

    private function deletedRecords(Customer $customer)
    {
        $siteIds = ClientSite::withTrashed()->where('customer_id', $customer->id)->pluck('id');
        $sites = ClientSite::onlyTrashed()->where('customer_id', $customer->id)->get()->map(fn ($m) => ['type' => 'site', 'model' => $m, 'label' => $m->name]);
        $plants = ClientPlant::onlyTrashed()->whereIn('client_site_id', $siteIds)->with('site')->get()->map(fn ($m) => ['type' => 'plant', 'model' => $m, 'label' => $m->name.' ('.$m->site?->name.')']);
        $contacts = ClientContact::onlyTrashed()->whereIn('client_site_id', $siteIds)->with('site')->get()->map(fn ($m) => ['type' => 'contact', 'model' => $m, 'label' => $m->fullName().' ('.$m->site?->name.')']);

        $rows = $sites->concat($plants)->concat($contacts);

        if (Schema::hasTable('installed_equipment')) {
            $plantIds = ClientPlant::withTrashed()->whereIn('client_site_id', $siteIds)->pluck('id');
            $assetIds = ClientAsset::withTrashed()->whereIn('client_plant_id', $plantIds)->pluck('id');
            $equipmentIds = InstalledEquipment::withTrashed()->whereIn('client_asset_id', $assetIds)->pluck('id');
            $serviceIds = EquipmentService::withTrashed()->whereIn('installed_equipment_id', $equipmentIds)->pluck('id');
            $rows = $rows
                ->concat(ClientAsset::onlyTrashed()->whereIn('id', $assetIds)->get()->map(fn ($m) => ['type' => 'asset', 'model' => $m, 'label' => $m->name]))
                ->concat(InstalledEquipment::onlyTrashed()->whereIn('id', $equipmentIds)->with(['type', 'asset'])->get()->map(fn ($m) => ['type' => 'equipment', 'model' => $m, 'label' => $m->changeSubjectLabel()]))
                ->concat(EquipmentService::onlyTrashed()->whereIn('id', $serviceIds)->get()->map(fn ($m) => ['type' => 'service', 'model' => $m, 'label' => $m->changeSubjectLabel()]))
                ->concat(ClientPhoto::onlyTrashed()->where(fn ($q) => $q
                    ->where(fn ($q2) => $q2->where('photoable_type', 'asset')->whereIn('photoable_id', $assetIds))
                    ->orWhere(fn ($q2) => $q2->where('photoable_type', 'equipment')->whereIn('photoable_id', $equipmentIds))
                    ->orWhere(fn ($q2) => $q2->where('photoable_type', 'service')->whereIn('photoable_id', $serviceIds)))
                    ->get()->map(fn ($m) => ['type' => 'photo', 'model' => $m, 'label' => $m->changeSubjectLabel()]));

            if (Schema::hasTable('oil_samples')) {
                $pointIds = OilSamplePoint::withTrashed()->whereIn('client_asset_id', $assetIds)->pluck('id');
                $rows = $rows
                    ->concat(OilSamplePoint::onlyTrashed()->whereIn('id', $pointIds)->with('asset')->get()->map(fn ($m) => ['type' => 'sample_point', 'model' => $m, 'label' => 'Sample point '.$m->changeSubjectLabel()]))
                    ->concat(OilSample::onlyTrashed()->whereIn('oil_sample_point_id', $pointIds)->with('point')->get()->map(fn ($m) => ['type' => 'oil_sample', 'model' => $m, 'label' => $m->changeSubjectLabel()]));
            }
        }

        return $rows->sortByDesc(fn ($row) => $row['model']->deleted_at)->values();
    }

    private function rules(bool $editing, ?int $ignoreId = null): array
    {
        $rules = [
            'company_name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'industry' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];

        if ($editing) {
            $rules += [
                'status' => ['required', 'in:active,inactive'],
                'customer_code' => ['nullable', 'string', 'max:80', 'unique:customers,customer_code,'.$ignoreId],
                'contact_person' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:80'],
                'address' => ['nullable', 'string', 'max:2000'],
            ];
        }

        return $rules;
    }
}
