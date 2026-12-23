<?php

namespace App\Models;

use App\Models\Concerns\OwnedByVisitor;
use App\Services\SettingsSchema;
use App\Support\Limits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class Batch extends Model
{
    use OwnedByVisitor;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'submitted_at' => 'datetime',
            'expires_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Batch $b) {
            $b->uuid ??= (string) Str::uuid();
            $b->settings ??= SettingsSchema::defaults();
        });
        static::deleting(fn (Batch $b) => File::deleteDirectory($b->dir()));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(Image::class)->orderBy('position')->orderBy('id');
    }

    public function outputs(): HasManyThrough
    {
        return $this->hasManyThrough(Output::class, Image::class);
    }

    public function dir(): string
    {
        return storage_path('app/private/'.config('webimage.work_dir').'/'.$this->uuid);
    }

    public function isPurged(): bool
    {
        return $this->purged_at !== null;
    }

    public function isBusy(): bool
    {
        return in_array($this->status, ['queued', 'processing'], true);
    }

    public function settingsNormalized(): array
    {
        return SettingsSchema::normalize($this->settings);
    }

    /** Push the expiry forward after activity (uploads, conversions). */
    public function touchExpiry(): void
    {
        $this->expires_at = now()->addMinutes(Limits::retentionMinutes($this->user_id !== null));
    }

    /** Recompute status and byte totals from the images (called by the jobs). */
    public function refreshTotals(): void
    {
        $rows = $this->images()->reorder()->selectRaw('status, COUNT(*) n, SUM(bytes_in) bin, SUM(bytes_out) bout')->groupBy('status')->get()->keyBy('status');
        $count = (int) $rows->sum('n');
        $busy = (int) ($rows['queued']->n ?? 0) + (int) ($rows['processing']->n ?? 0);
        $done = (int) ($rows['done']->n ?? 0);
        $failed = (int) ($rows['failed']->n ?? 0);

        $status = $this->status;
        if ($this->submitted_at) {
            $status = match (true) {
                $busy > 0 => 'processing',
                $done > 0 && $failed > 0 => 'partial',
                $done > 0 => 'done',
                $failed > 0 => 'failed',
                default => $this->status,
            };
        }
        $this->forceFill([
            'status' => $status,
            'file_count' => $count,
            'bytes_in' => (int) $rows->sum('bin'),
            'bytes_out' => (int) ($rows['done']->bout ?? 0),
        ])->save();
    }

    public function savingsPercent(): ?int
    {
        $in = (int) $this->images()->where('status', 'done')->sum('bytes_in');

        return $in > 0 ? (int) round((1 - $this->bytes_out / $in) * 100) : null;
    }
}
