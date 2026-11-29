<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A photo of an asset, an installed equipment item or a service visit.
 * Files are in private storage and only shown through PhotoController.
 */
class ClientPhoto extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    public const OWNERS = [
        'asset' => ClientAsset::class,
        'equipment' => InstalledEquipment::class,
        'service' => EquipmentService::class,
    ];

    protected $fillable = ['photoable_type', 'photoable_id', 'path', 'thumb_path', 'original_name', 'width', 'height', 'size', 'caption', 'created_by'];

    /** The asset, equipment item or service the photo belongs to (also if deleted). */
    public function owner(): ?Model
    {
        $class = self::OWNERS[$this->photoable_type] ?? null;

        return $class ? $class::withTrashed()->find($this->photoable_id) : null;
    }

    public function changeSubjectType(): string
    {
        return 'photo';
    }

    public function changeSubjectLabel(): string
    {
        return 'Photo'.($this->caption ? ': '.$this->caption : '').' of '.$this->photoable_type;
    }

    public function changeCustomerId(): ?int
    {
        return $this->owner()?->changeCustomerId();
    }
}
