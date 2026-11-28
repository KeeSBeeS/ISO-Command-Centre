<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\ClientContact;
use App\Models\ClientPlant;
use App\Models\ClientSite;
use App\Models\ContactRole;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Contacts on a site (site-wide) or on one plant. The role is picked first
 * and decides which fields are required. Salespeople cannot change a
 * contact: when details change they add a new one.
 */
class ClientContactController extends Controller
{
    use ScopesClientAccess;

    public function create(Request $request, Customer $customer, ClientSite $site)
    {
        $this->requireHierarchy();
        $this->authorizeSite($request, $customer, $site);
        $plant = $this->plantFromRequest($request, $site);

        return view('clients.contacts.form', [
            'customer' => $customer,
            'site' => $site,
            'plant' => $plant,
            'contact' => new ClientContact(['status' => 'active']),
            'roles' => $this->roles($plant !== null),
        ]);
    }

    public function store(Request $request, Customer $customer, ClientSite $site)
    {
        $this->requireHierarchy();
        $this->authorizeSite($request, $customer, $site);
        $plant = $this->plantFromRequest($request, $site);
        $data = $this->validated($request, $plant !== null);

        $contact = $site->contacts()->create($data + [
            'client_plant_id' => $plant?->id,
            'status' => 'active',
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('clients.show', $customer)->withFragment('site-'.$site->id)
            ->with('success', $contact->fullName().' added.');
    }

    public function edit(Request $request, Customer $customer, ClientContact $contact)
    {
        $this->requireHierarchy();
        $site = $this->authorizeContact($request, $customer, $contact);

        return view('clients.contacts.form', [
            'customer' => $customer,
            'site' => $site,
            'plant' => $contact->client_plant_id ? $contact->plant : null,
            'contact' => $contact,
            'roles' => $this->roles($contact->client_plant_id !== null, $contact->contact_role_id),
        ]);
    }

    public function update(Request $request, Customer $customer, ClientContact $contact)
    {
        $this->requireHierarchy();
        $site = $this->authorizeContact($request, $customer, $contact);
        $data = $this->validated($request, $contact->client_plant_id !== null, $contact->contact_role_id);
        $data += $request->validate(['status' => ['required', 'in:active,left']]);
        $contact->update($data);

        return redirect()->route('clients.show', $customer)->withFragment('site-'.$site->id)->with('success', 'Contact updated.');
    }

    public function destroy(Request $request, Customer $customer, ClientContact $contact)
    {
        $this->requireHierarchy();
        $site = $this->authorizeContact($request, $customer, $contact);
        $contact->delete();

        return redirect()->route('clients.show', $customer)->withFragment('site-'.$site->id)->with('success', 'Contact deleted.');
    }

    private function authorizeContact(Request $request, Customer $customer, ClientContact $contact): ClientSite
    {
        $site = $contact->site;
        abort_unless($site && ! $site->trashed(), 404);
        $this->authorizeSite($request, $customer, $site);

        return $site;
    }

    /** The plant from ?plant= (or the form), which must be on this site. */
    private function plantFromRequest(Request $request, ClientSite $site): ?ClientPlant
    {
        $plantId = $request->input('plant');
        if (! $plantId) {
            return null;
        }

        $plant = ClientPlant::find($plantId);
        abort_unless($plant && (int) $plant->client_site_id === (int) $site->id, 404);

        return $plant;
    }

    /** Active roles for a site-wide or plant contact, plus the contact's current role. */
    private function roles(bool $forPlant, ?int $currentRoleId = null)
    {
        return ContactRole::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($currentRoleId, fn ($q2) => $q2->orWhere('id', $currentRoleId)))
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->filter(fn (ContactRole $role) => $role->fits($forPlant) || $role->id === $currentRoleId)
            ->values();
    }

    private function validated(Request $request, bool $forPlant, ?int $currentRoleId = null): array
    {
        $roleIds = $this->roles($forPlant, $currentRoleId)->pluck('id')->all();
        $role = ContactRole::find($request->input('contact_role_id'));

        $rules = [
            'contact_role_id' => ['required', 'integer', Rule::in($roleIds)],
            'first_name' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
        foreach (ContactRole::FIELDS as $field => $label) {
            $rules[$field] = [$role?->requires($field) ? 'required' : 'nullable', 'string', 'max:'.($field === 'email' ? 255 : 120)];
        }
        $rules['email'][] = 'email';

        $validator = validator($request->all(), $rules, [
            'contact_role_id.required' => 'Pick the contact\'s role first.',
        ], ['contact_role_id' => 'role'] + ContactRole::FIELDS);

        $validator->after(function (Validator $validator) use ($request, $role) {
            if ($role?->needs_contact_method && ! $request->filled('phone') && ! $request->filled('mobile') && ! $request->filled('email')) {
                $validator->errors()->add('phone', 'Give at least one way to reach this person: phone, mobile or email.');
            }
        });

        return $validator->validate();
    }
}
