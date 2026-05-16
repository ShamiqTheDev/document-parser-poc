<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Nexus template family (e.g. `cjos_minor_subcontract_order`).
 * Has many versions; each version pins a set of fields.
 *
 * @property string $name
 */
final class Template extends Model
{
    protected $fillable = ['name'];

    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class);
    }
}
