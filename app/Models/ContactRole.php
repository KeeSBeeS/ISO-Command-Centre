<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A contact's role (buyer, foreman, ...) and which contact fields it requires. */
class ContactRole extends Model
{
    /** Fields a role can make required, with their labels. First name is always required. */
    public const FIELDS = [
        'surname' => 'Surname',
        'job_title' => 'Job title',
        'email' => 'Email',
        'phone' => 'Phone',
        'mobile' => 'Mobile',
    ];

    public const APPLIES_TO = ['site' => 'Site-wide', 'plant' => 'Plant', 'both' => 'Site or plant'];

    protected $fillable = ['name', 'slug', 'applies_to', 'required_fields', 'needs_contact_method', 'sort_order', 'is_active'];

    protected $casts = [
        'required_fields' => 'array',
        'needs_contact_method' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function contacts()
    {
        return $this->hasMany(ClientContact::class);
    }

    public function requires(string $field): bool
    {
        return in_array($field, $this->required_fields ?? [], true);
    }

    /** Whether the role fits a site-wide contact (plant = false) or a plant contact. */
    public function fits(bool $forPlant): bool
    {
        return $this->applies_to === 'both' || $this->applies_to === ($forPlant ? 'plant' : 'site');
    }
}
