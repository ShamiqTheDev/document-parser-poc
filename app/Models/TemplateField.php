<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A field binding within a TemplateVersion. The combination of
 * (group_index, order_in_group) preserves the nested grouping from
 * short_code_mapping.json — likely Doc Creator form sections.
 *
 * `shortcode_key` references Shortcode.key (not a hard FK because
 * shortcodes are versioned independently of templates).
 *
 * @property int $template_version_id
 * @property string $shortcode_key
 * @property int $group_index
 * @property int $order_in_group
 */
final class TemplateField extends Model
{
    protected $fillable = [
        'template_version_id',
        'shortcode_key',
        'group_index',
        'order_in_group',
    ];

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(TemplateVersion::class);
    }
}
