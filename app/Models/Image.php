<?php

namespace App\Models;

use App\Services\SettingsSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class Image extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['overrides' => 'array', 'processed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (Image $i) => $i->uuid ??= (string) Str::uuid());
        static::deleting(function (Image $i) {
            if ($i->path_original) {
                @unlink($i->absOriginal());
            }
            @unlink($i->previewPath());
            File::deleteDirectory($i->outDir());
        });
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(Output::class)->orderByDesc('is_main')->orderByDesc('width');
    }

    public function mainOutput(): ?Output
    {
        return $this->outputs->firstWhere('is_main', true);
    }

    public function absOriginal(): string
    {
        return $this->batch->dir().'/src/'.$this->path_original;
    }

    public function previewPath(): string
    {
        return $this->batch->dir().'/preview/'.$this->uuid.'.webp';
    }

    public function outDir(): string
    {
        return $this->batch->dir().'/out/'.$this->uuid;
    }

    public function hasPreview(): bool
    {
        return is_file($this->previewPath());
    }

    public function effectiveSettings(?array $batchSettings = null): array
    {
        return SettingsSchema::merge($batchSettings ?? $this->batch->settings ?? [], $this->overrides);
    }

    /** SEO-friendly base name (without extension) for the outputs. */
    public function baseName(array $settings): string
    {
        $n = $settings['naming'];
        $orig = pathinfo($this->original_name, PATHINFO_FILENAME);
        $name = match ($n['mode']) {
            'custom' => $n['custom'] !== '' ? $n['custom'].($this->batch->file_count > 1 ? '-'.($this->position + 1) : '') : $orig,
            'original' => preg_replace('/[^\w\-. ]+/u', '', $orig),
            default => Str::slug(Str::ascii($orig)),
        };
        if ($n['mode'] === 'custom') {
            $name = Str::slug(Str::ascii($name));
        }
        $name = trim((string) $name, '.- ');

        return Str::limit($name !== '' ? $name : 'image-'.($this->position + 1), 90, '');
    }

    public function savingsPercent(): ?int
    {
        return $this->status === 'done' && $this->bytes_in > 0 ? (int) round((1 - $this->bytes_out / $this->bytes_in) * 100) : null;
    }
}
