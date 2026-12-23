<?php

namespace App\Models\Concerns;

use App\Contracts\Actor;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Into the trash and back (D-111): soft delete with who did it. Children of
 * a deleted Geschäft or Entscheid stay as they are; the parent hides them,
 * so restoring it brings back exactly what was deleted with it.
 *
 * @mixin Model
 */
trait Trashable
{
    use SoftDeletes;

    public function moveToTrash(?Actor $by): void
    {
        // A soft delete writes only its timestamps, so who did it goes first.
        $this->forceFill(['deleted_by' => $by instanceof User ? $by->id : null])->saveQuietly();
        $this->delete();
    }

    public function restoreFromTrash(): void
    {
        $this->forceFill(['deleted_by' => null]);
        $this->restore(); // saves the model, deleted_by included
    }
}
