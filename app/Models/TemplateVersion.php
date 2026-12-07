<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot of a template at a given version. Never modified afterwards.
 *
 * @property int $id
 * @property int $template_id
 * @property int $version
 * @property string|null $subject
 * @property string $body
 * @property list<array{type: string, data: array<string, mixed>}>|null $blocks
 * @property int|null $created_by
 * @property-read Template $template
 * @property-read User|null $author
 */
#[Fillable(['template_id', 'version', 'subject', 'body', 'blocks', 'created_by'])]
class TemplateVersion extends Model
{
    /**
     * @return BelongsTo<Template, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'blocks' => 'array',
        ];
    }
}
