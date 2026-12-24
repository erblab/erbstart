<?php

namespace App\Models;

use App\Models\Concerns\Tracked;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Base of every record that has its own place in the program: logged, protected by rights, and deleted to the trash.
 *
 * @property ?Carbon $deleted_at
 */
#[Unguarded]
abstract class Record extends Model
{
    use SoftDeletes, Tracked;

    /** The name of a Bootstrap icon, e.g. telephone-fill. */
    protected const ICON = ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'];
}
