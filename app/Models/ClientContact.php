<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A person at a client site, either site-wide or for one plant. */
class ClientContact extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    protected $fillable = [
        'client_site_id', 'client_plant_id', 'contact_role_id', 'first_name', 'surname', 'job_title',
        'email', 'phone', 'mobile', 'notes', 'status', 'created_by',
    ];

    public function site()
    {
        return $this->belongsTo(ClientSite::class, 'client_site_id')->withTrashed();
    }

    public function plant()
    {
        return $this->belongsTo(ClientPlant::class, 'client_plant_id')->withTrashed();
    }

    public function role()
    {
        return $this->belongsTo(ContactRole::class, 'contact_role_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->surname);
    }

    public function hasLeft(): bool
    {
        return $this->status === 'left';
    }

    public function changeSubjectType(): string
    {
        return 'contact';
    }

    public function changeSubjectLabel(): string
    {
        return $this->fullName();
    }

    public function changeCustomerId(): ?int
    {
        return $this->site?->customer_id;
    }
}
