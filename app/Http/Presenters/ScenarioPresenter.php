<?php

namespace App\Http\Presenters;

use App\Contracts\Actor;
use App\Models\Scenario;
use App\Tally\ScenarioService;
use Illuminate\Support\Facades\Gate;

/**
 * One scenario with its state and what the actor may do with it: for the
 * vote page and the list of scenarios.
 */
class ScenarioPresenter
{
    public function __construct(private readonly ScenarioService $scenarios) {}

    /**
     * @return array<string, mixed>
     */
    public function detail(Scenario $scenario): array
    {
        return [
            ...self::summary($scenario),
            'description' => $scenario->description,
            // @phpstan-ignore-next-line nullsafe.neverNull (the locking user may be deleted)
            'lockedBy' => $scenario->locked_at !== null ? $scenario->lockedBy?->actorName() : null,
            'lockedAt' => $scenario->locked_at?->toIso8601String(),
            'parentName' => $scenario->parent?->name,
            'verification' => $this->scenarios->verificationState($scenario),
        ];
    }

    /**
     * @return array{id: string, name: string, isMain: bool, locked: bool}
     */
    public static function summary(Scenario $scenario): array
    {
        return [
            'id' => $scenario->id,
            'name' => $scenario->name,
            'isMain' => $scenario->is_main,
            'locked' => $scenario->isLocked(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    public static function permissions(Scenario $scenario, Actor $actor): array
    {
        $gate = Gate::forUser($actor);

        return [
            'update' => $gate->allows('update', $scenario),
            'setMain' => $gate->allows('setMain', $scenario),
            'lock' => $gate->allows('lock', $scenario),
            'unlock' => $gate->allows('unlock', $scenario),
            'verify' => $gate->allows('verify', $scenario),
            'delete' => $gate->allows('delete', $scenario),
        ];
    }
}
