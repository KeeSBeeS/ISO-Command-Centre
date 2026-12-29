<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class AttendanceImport extends Model
{
    /** Added to the notes of an emailed file whose email stays in the mailbox. */
    public const EMAIL_KEPT = 'The email was kept in the mailbox.';

    protected $fillable = [
        'source',
        'source_identifier',
        'filename',
        'received_from',
        'received_subject',
        'received_at',
        'imported_by',
        'raw_rows',
        'matched_rows',
        'skipped_rows',
        'day_rows',
        'status',
        'notes',
    ];

    protected $casts = [
        'received_at' => 'datetime',
        'raw_rows' => 'integer',
        'matched_rows' => 'integer',
        'skipped_rows' => 'integer',
        'day_rows' => 'integer',
    ];

    /** Whether every row was read and matched to an employee. */
    public function isComplete(): bool
    {
        return $this->status === 'completed' && $this->raw_rows > 0 && $this->skipped_rows === 0;
    }

    /**
     * Emailed files from the last 30 days that failed or had rows without a
     * matching employee, unless the same file was imported completely since.
     */
    public static function needingAttention(): Collection
    {
        $emailed = static::where('source', 'email')->where('created_at', '>=', now()->subDays(30))->orderBy('id')->get();

        return $emailed
            ->groupBy(fn (self $import) => $import->source_identifier.'|'.$import->filename)
            ->map(fn (Collection $imports) => $imports->last())
            // Before v3.6.1 the email was deleted either way, so there is nothing to fetch again.
            ->filter(fn (self $import) => ! $import->isComplete() && str_contains((string) $import->notes, self::EMAIL_KEPT))
            ->sortByDesc('id')
            ->values();
    }

    public function importer()
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function records()
    {
        return $this->hasMany(AttendanceRawRecord::class, 'attendance_import_id');
    }
}
