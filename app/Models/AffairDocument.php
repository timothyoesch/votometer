<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A document of an affair: an uploaded PDF (private disk) or a link.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $affair_id
 * @property DocumentKind $kind
 * @property string $title
 * @property string|null $url
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Affair $affair
 */
class AffairDocument extends Model implements HasMedia
{
    use BelongsToWorkspace, HasUuids, InteractsWithMedia;

    public const COLLECTION = 'file';

    protected $fillable = ['kind', 'title', 'url'];

    protected function casts(): array
    {
        return ['kind' => DocumentKind::class];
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
