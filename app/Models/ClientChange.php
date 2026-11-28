<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One add, edit, delete or restore of a client, site, plant or contact. Never edited. */
class ClientChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'customer_id', 'subject_type', 'subject_id', 'subject_label', 'action', 'changes', 'user_id', 'user_name', 'ip', 'created_at',
    ];

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];
}
