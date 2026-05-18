<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A reusable template — either a Nexus template family (origin='nexus_import',
 * Phase B) or a CS-curated template emitted from a .docx upload
 * (origin='docx_upload', Phase E).
 *
 * @property string $name
 * @property ?string $html_content  Inlined HTML with shortcode tokens (docx_upload only).
 * @property string $origin         'nexus_import' | 'docx_upload'.
 * @property ?string $document_id   Source document UUID (docx_upload only).
 */
final class Template extends Model
{
    protected $fillable = ['name', 'html_content', 'origin', 'document_id'];

    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class);
    }
}
