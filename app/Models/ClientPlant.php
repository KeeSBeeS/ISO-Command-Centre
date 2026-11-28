<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A plant on a client site. Assets come here in Phase 3. */
class ClientPlant extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    protected $fillable = ['client_site_id', 'name', 'description', 'created_by'];

    public function site()
    {
        return $this->belongsTo(ClientSite::class, 'client_site_id')->withTrashed();
    }

    public function contacts()
    {
        return $this->hasMany(ClientContact::class);
    }

    public function assets()
    {
        return $this->hasMany(ClientAsset::class)->orderBy('area')->orderBy('name');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function changeSubjectType(): string
    {
        return 'plant';
    }

    public function changeSubjectLabel(): string
    {
        return $this->name;
    }

    public function changeCustomerId(): ?int
    {
        return $this->site?->customer_id;
    }
}
