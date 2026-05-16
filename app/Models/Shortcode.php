<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A single Nexus shortcode entry — one row per (key, source_version).
 * Imported from planning/nexus-data/shortcodes-1.0.json.
 *
 * Mirrors the Nexus shape: snake_case `key`, CamelCase `code`, plus the
 * type taxonomy and resolution metadata. See planning/nexus-shortcodes-inventory.md.
 *
 * @property string $key
 * @property string $code
 * @property string|null $label
 * @property string $type
 * @property string|null $dataref
 * @property array<string,mixed>|null $options
 * @property array<string,mixed>|null $args
 * @property string|null $value
 * @property array<int,string>|null $synonyms
 * @property string $source_version
 * @property bool $in_scope
 */
final class Shortcode extends Model
{
    protected $fillable = [
        'key',
        'code',
        'label',
        'type',
        'dataref',
        'options',
        'args',
        'value',
        'synonyms',
        'source_version',
        'in_scope',
    ];

    protected $casts = [
        'options' => 'array',
        'args' => 'array',
        'synonyms' => 'array',
        'in_scope' => 'boolean',
    ];

    /**
     * Types in scope for the POC. See implementation-plan.md §3.
     */
    public const IN_SCOPE_TYPES = ['input', 'select', 'date', 'money', 'text', 'jit'];
}
