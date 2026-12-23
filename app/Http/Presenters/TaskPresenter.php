<?php

namespace App\Http\Presenters;

use App\Contracts\Actor;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Tasks for the pages (D-108).
 */
class TaskPresenter
{
    /**
     * Overdue first, then by due date (none last), then the newest.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public static function ordered(Builder $query): Builder
    {
        return $query
            ->orderByRaw('case when due_on is not null and due_on < ? then 0 else 1 end', [CarbonImmutable::today()->toDateString()])
            ->orderByRaw('due_on asc nulls last')
            ->orderByDesc('created_at');
    }

    /**
     * Open tasks first (in the order above), then the last done ones.
     *
     * @param  Builder<Task>  $query
     * @return list<array<string, mixed>>
     */
    public static function list(Builder $query, Actor $actor, int $doneLimit = 20): array
    {
        $open = self::ordered((clone $query)->whereNull('done_at'))->with(self::RELATIONS)->get();
        $done = (clone $query)->whereNotNull('done_at')->latest('done_at')->limit($doneLimit)->with(self::RELATIONS)->get();

        return self::items($open->concat($done), $actor);
    }

    public const array RELATIONS = ['assignee:id,name', 'affair:id,title,short_number', 'vote:id,title,council,committee_id', 'person:id,first_name,last_name'];

    /**
     * @param  iterable<Task>  $tasks
     * @return list<array<string, mixed>>
     */
    public static function items(iterable $tasks, Actor $actor): array
    {
        $gate = Gate::forUser($actor);
        $items = [];

        foreach ($tasks as $task) {
            $items[] = [
                'id' => $task->id,
                'title' => $task->title,
                'body' => $task->body,
                'assignee' => $task->assignee === null ? null : ['id' => $task->assignee->id, 'name' => $task->assignee->name],
                'dueOn' => $task->due_on?->toDateString(),
                'overdue' => $task->isOverdue(),
                'done' => $task->isDone(),
                'doneAt' => $task->done_at?->toIso8601String(),
                'affair' => $task->affair === null ? null : ['id' => $task->affair->id, 'title' => $task->affair->title, 'shortNumber' => $task->affair->short_number],
                'vote' => $task->vote === null ? null : [
                    'id' => $task->vote->id, 'title' => $task->vote->title, 'council' => $task->vote->council->value, 'committee' => $task->vote->committee_id !== null,
                ],
                'person' => $task->person === null ? null : ['id' => $task->person->id, 'name' => $task->person->full_name],
                'can' => [
                    'update' => $gate->allows('update', $task),
                    'complete' => $gate->allows('complete', $task),
                    'delete' => $gate->allows('delete', $task),
                ],
            ];
        }

        return $items;
    }

    /**
     * @param  Collection<int, User>  $members
     * @return list<array{value: string, label: string}>
     */
    public static function assignees(Collection $members): array
    {
        return array_values($members->sortBy('name', SORT_LOCALE_STRING)
            ->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name])->all());
    }
}
