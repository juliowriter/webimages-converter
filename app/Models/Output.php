<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Output extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_main' => 'boolean', 'tayon_saved_at' => 'datetime'];
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Image::class);
    }

    public function absPath(): ?string
    {
        return $this->path ? $this->image->outDir().'/'.$this->path : null;
    }

    public function exists(): bool
    {
        return $this->path && is_file($this->absPath());
    }

    public function url(bool $download = false): string
    {
        return route('outputs.show', [$this->image->uuid, $this->id]).($download ? '?dl=1' : '');
    }
}
