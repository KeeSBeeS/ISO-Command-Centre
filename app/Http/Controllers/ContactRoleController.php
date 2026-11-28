<?php

namespace App\Http\Controllers;

use App\Models\ContactRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Settings → Contact roles: the role list and the fields each role requires. */
class ContactRoleController extends Controller
{
    public function index()
    {
        abort_unless(Schema::hasTable('contact_roles'), 404, 'Install the v3.3.0 update first.');

        return view('settings.contact_roles.index', [
            'roles' => ContactRole::withCount('contacts')->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        abort_unless(Schema::hasTable('contact_roles'), 404, 'Install the v3.3.0 update first.');

        return view('settings.contact_roles.form', ['role' => new ContactRole([
            'applies_to' => 'both', 'needs_contact_method' => true, 'is_active' => true,
            'sort_order' => (int) ContactRole::max('sort_order') + 10, 'required_fields' => [],
        ])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['name']);
        ContactRole::create($data);

        return redirect()->route('contact_roles.index')->with('success', 'Contact role added.');
    }

    public function edit(ContactRole $contactRole)
    {
        return view('settings.contact_roles.form', ['role' => $contactRole]);
    }

    public function update(Request $request, ContactRole $contactRole)
    {
        $contactRole->update($this->validated($request, $contactRole->id));

        return redirect()->route('contact_roles.index')->with('success', 'Contact role updated.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('contact_roles', 'name')->ignore($ignoreId)],
            'applies_to' => ['required', Rule::in(array_keys(ContactRole::APPLIES_TO))],
            'required_fields' => ['nullable', 'array'],
            'required_fields.*' => [Rule::in(array_keys(ContactRole::FIELDS))],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);
        $data['required_fields'] = array_values($data['required_fields'] ?? []);
        $data['needs_contact_method'] = $request->boolean('needs_contact_method');
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        for ($i = 2; ContactRole::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
