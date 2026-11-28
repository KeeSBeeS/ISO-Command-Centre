<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A client (shown as "Clients" since v3.3.0; the table is still `customers`).
 * Client > Site > Plant, with contacts on sites and plants.
 */
class Customer extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    protected $fillable = [
        'company_name',
        'location',
        'industry',
        'customer_code',
        'contact_person',
        'email',
        'phone',
        'address',
        'status',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'created_by' => 'integer',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sites()
    {
        return $this->hasMany(ClientSite::class)->orderBy('name');
    }

    /**
     * Clients this person may see: every client with "View All Clients",
     * otherwise only the ones they added.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission('clients.view_all') ? $query : $query->where('created_by', $user->id);
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->hasPermission('clients.view_all') || (int) $this->created_by === (int) $user->id;
    }

    /** Details captured before v3.3.0 (one contact and address per customer). */
    public function hasEarlierDetails(): bool
    {
        return collect([$this->customer_code, $this->contact_person, $this->email, $this->phone, $this->address])
            ->filter(fn ($value) => trim((string) $value) !== '')->isNotEmpty();
    }

    public function changeSubjectType(): string
    {
        return 'client';
    }

    public function changeSubjectLabel(): string
    {
        return (string) $this->company_name;
    }

    public function changeCustomerId(): ?int
    {
        return $this->getKey();
    }
}
