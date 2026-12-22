<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One save of a text document (D-098).
 *
 * @property int $id
 * @property string $workspace_id
 * @property string $affair_document_id
 * @property int $version
 * @property string $title
 * @property array<string, mixed> $body_json
 * @property int|null $author_id
 * @property int|null $restored_from
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $author
 */
class AffairDocumentVersion extends Model
{
    use BelongsToWorkspace;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['body_json' => 'array', 'version' => 'integer', 'restored_from' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsTo<AffairDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(AffairDocument::class, 'affair_document_id');
    }
}
