<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A document of an affair: an uploaded PDF (private disk), a link, or a text
 * written in Votometer with versions (D-098). One text per affair can be
 * pinned as its Briefing.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $affair_id
 * @property DocumentKind $kind
 * @property string $title
 * @property string|null $url
 * @property array<string, mixed>|null $body_json Text documents: Tiptap JSON.
 * @property string|null $body_html Rendered on the server (TiptapRenderer).
 * @property string|null $body_text
 * @property int $version Number of saves; a save based on an older one is refused.
 * @property bool $is_briefing
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Affair $affair
 * @property-read User|null $updater
 */
class AffairDocument extends Model implements HasMedia
{
    use BelongsToWorkspace, HasUuids, InteractsWithMedia;

    public const COLLECTION = 'file';

    protected $fillable = ['kind', 'title', 'url'];

    protected function casts(): array
    {
        return ['kind' => DocumentKind::class, 'body_json' => 'array', 'is_briefing' => 'boolean', 'version' => 'integer'];
    }

    public function isText(): bool
    {
        return $this->kind === DocumentKind::Text;
    }

    /**
     * @return HasMany<AffairDocumentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(AffairDocumentVersion::class)->orderByDesc('version');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(['application/pdf']);
    }

    public function file(): ?Media
    {
        return $this->getFirstMedia(self::COLLECTION);
    }

    /**
     * @return BelongsTo<Affair, $this>
     */
    public function affair(): BelongsTo
    {
        return $this->belongsTo(Affair::class);
    }
}
