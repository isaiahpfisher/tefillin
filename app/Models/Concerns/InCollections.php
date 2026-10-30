<?php

namespace App\Models\Concerns;

use App\Models\Collection;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * For models that can be added to a collection (units, passages, documents).
 *
 * collection_items is polymorphic, so it has no foreign key to cascade;
 * memberships are removed when the item is deleted.
 */
trait InCollections
{
    public static function bootInCollections(): void
    {
        // No return value: a non-null result stops later "deleting" listeners.
        static::deleting(function (self $item) {
            $item->collections()->detach();
        });
    }

    /**
     * @return MorphToMany<Collection, $this>
     */
    public function collections(): MorphToMany
    {
        return $this->morphToMany(Collection::class, 'item', 'collection_items')->withPivot('position');
    }
}
