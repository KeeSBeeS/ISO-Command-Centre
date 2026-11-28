<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A client's physical location, such as a mine or a factory. */
class ClientSite extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    protected $fillable = ['customer_id', 'name', 'town', 'province', 'country', 'address', 'latitude', 'longitude', 'notes', 'created_by'];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float'];

    public const PROVINCES = ['Eastern Cape', 'Free State', 'Gauteng', 'KwaZulu-Natal', 'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape', 'Western Cape', 'Outside South Africa'];

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function plants()
    {
        return $this->hasMany(ClientPlant::class)->orderBy('name');
    }

    public function contacts()
    {
        return $this->hasMany(ClientContact::class);
    }

    /** Contacts for the whole site rather than one plant. */
    public function siteContacts()
    {
        return $this->hasMany(ClientContact::class)->whereNull('client_plant_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "Brakpan, Gauteng" */
    public function locationLabel(): string
    {
        return collect([$this->town, $this->province])->filter()->implode(', ');
    }

    /** A Google Maps link to the pin, or to the address when there is no pin. */
    public function mapUrl(): string
    {
        $query = $this->latitude !== null && $this->longitude !== null
            ? $this->latitude.','.$this->longitude
            : collect([$this->address, $this->town, $this->province, $this->country])->filter()->implode(', ');

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query);
    }

    public function changeSubjectType(): string
    {
        return 'site';
    }

    public function changeSubjectLabel(): string
    {
        return $this->name;
    }

    public function changeCustomerId(): ?int
    {
        return $this->customer_id;
    }
}
