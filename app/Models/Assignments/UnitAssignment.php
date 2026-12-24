<?php

namespace App\Models\Assignments;

use App\Models\Concerns\Tracked;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Str;

/**
 * Something belongs to a unit. Has no trash of its own: it is part of the content it assigns.
 *
 * @property int $unit_id
 */
abstract class UnitAssignment extends Pivot
{
    use Tracked;

    public $incrementing = true;

    public $timestamps = false;

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * The field that holds the content's id, e.g. link_id.
     */
    public static function ownerKey(): string
    {
        return Str::snake(Str::beforeLast(class_basename(static::class), class_basename(Unit::class))).'_id';
    }

    /**
     * The assigned content. While it is being created this is the very same instance, not a copy from the database.
     */
    public function owner(): Model
    {
        $relation = $this->{Str::camel(Str::beforeLast(static::ownerKey(), '_id'))}();
        $id = $this->getAttribute(static::ownerKey());

        return $this->pivotParent instanceof ($relation->getRelated()::class) && $this->pivotParent->getKey() == $id
            ? $this->pivotParent
            : $relation->getRelated()->newQueryWithoutScopes()->findOrFail($id);
    }

    public function recordLabel(): string
    {
        return $this->labelOf(static::ownerKey()).' – '.$this->labelOf('unit_id');
    }
}
