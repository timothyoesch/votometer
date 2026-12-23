<?php

namespace App\Models\Parliament;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone Lobbywatch.ch records as holding one of a member's access badges,
 * former holders included (D-100, GitHub issue #8). CC BY-SA 4.0.
 *
 * @property int $id
 * @property int $person_id
 * @property int $lobbywatch_person_id
 * @property string $name
 * @property string|null $function
 * @property list<array{organisation: string, kind: string|null, function: string|null, branch: string|null}> $mandates
 * @property-read Person $person
 */
class LobbywatchGuest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['mandates' => 'array'];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
