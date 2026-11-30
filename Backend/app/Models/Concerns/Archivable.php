<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait Archivable
{
    public function scopeArchived(Builder $query): Builder
    {
        return $query->whereNotNull('archived_at');
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function archiveRecord(): bool
    {
        return $this->forceFill(['archived_at' => now()])->save();
    }

    public function unarchiveRecord(): bool
    {
        return $this->forceFill(['archived_at' => null])->save();
    }
}
