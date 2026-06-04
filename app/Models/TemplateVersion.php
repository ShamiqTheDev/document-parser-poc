<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A specific version of a Nexus template (e.g. `1.3`).
 * Holds the ordered set of fields bound to this template at this version.
 *
 * @property int $template_id
 * @property string $version
 */
final class TemplateVersion extends Model
{
    protected $fillable = ['template_id', 'version'];

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function fields(): HasMany
    {
        return $this->hasMany(TemplateField::class)
            ->orderBy('group_index')
            ->orderBy('order_in_group');
    }
}
