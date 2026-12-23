<?php

namespace App\Models\Concerns;

use App\Support\Visitor;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rows owned by either a signed-in user (user_id) or an anonymous browser (guest_token).
 */
trait OwnedByVisitor
{
    public function scopeOwnedByVisitor(Builder $query): Builder
    {
        if ($id = Visitor::userId()) {
            return $query->where($this->getTable().'.user_id', $id);
        }

        return $query->whereNull($this->getTable().'.user_id')
            ->where($this->getTable().'.guest_token', Visitor::guestToken() ?? '-');
    }

    public function isOwnedByVisitor(): bool
    {
        if ($id = Visitor::userId()) {
            return (int) $this->user_id === (int) $id;
        }

        return $this->user_id === null && $this->guest_token !== null
            && hash_equals((string) $this->guest_token, (string) Visitor::guestToken());
    }

    public function fillOwner(): static
    {
        $this->user_id = Visitor::userId();
        $this->guest_token = Visitor::userId() ? null : Visitor::guestToken();

        return $this;
    }
}
