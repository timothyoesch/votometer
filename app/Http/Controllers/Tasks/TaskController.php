<?php

namespace App\Http\Controllers\Tasks;

use App\Http\Controllers\Controller;
use App\Http\Presenters\TaskPresenter;
use App\Models\Affair;
use App\Models\Parliament\Person;
use App\Models\Task;
use App\Models\User;
use App\Models\Vote;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tasks (D-108): the page «Aufgaben» and creating, changing, ticking off
 * and deleting them from wherever they are shown.
 */
class TaskController extends Controller
{
    public function index(Request $request, Workspace $workspace): Response
    {
        Gate::authorize('viewAny', Task::class);
        $user = $this->user($request);

        $filter = $request->validate([
            'scope' => ['nullable', Rule::in(['mine', 'all'])],
            'state' => ['nullable', Rule::in(['open', 'done'])],
        ]);
        $scope = $filter['scope'] ?? 'mine';
        $state = $filter['state'] ?? 'open';

        $query = Task::query()->outsideTrash()->when($scope === 'mine', fn ($q) => $q->where('assignee_id', $user->id));
        $tasks = $state === 'open'
            ? TaskPresenter::ordered($query->whereNull('done_at'))->with(TaskPresenter::RELATIONS)->limit(500)->get()
            : $query->whereNotNull('done_at')->latest('done_at')->with(TaskPresenter::RELATIONS)->limit(200)->get();

        return Inertia::render('tasks/Index', [
            'tasks' => TaskPresenter::items($tasks, $user),
            'filter' => ['scope' => $scope, 'state' => $state],
            'assignees' => TaskPresenter::assignees($workspace->members()->get()),
            'canCreate' => Gate::allows('create', Task::class),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        Gate::authorize('create', Task::class);
        $user = $this->user($request);

        $task = new Task($this->validated($request, $workspace));
        $task->workspace_id = $workspace->id;
        $task->created_by = $user->id;
        $task->save();

        Audit::log('task.created', $task, ['affair_id' => $task->affair_id, 'vote_id' => $task->vote_id, 'person_id' => $task->person_id, 'assignee_id' => $task->assignee_id], $user);

        return back();
    }

    public function update(Request $request, Workspace $workspace, Task $task): RedirectResponse
    {
        $user = $this->user($request);

        // Ticking off: also for whoever it is assigned to.
        if ($request->has('done') && array_keys($request->except(['_method'])) === ['done']) {
            Gate::authorize('complete', $task);
            $done = $request->boolean('done');
            $task->forceFill(['done_at' => $done ? now() : null, 'done_by' => $done ? $user->id : null])->save();
            Audit::log($done ? 'task.completed' : 'task.reopened', $task, [], $user);

            return back();
        }

        Gate::authorize('update', $task);
        $task->fill($this->validated($request, $workspace))->save();
        Audit::log('task.updated', $task, [], $user);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Task $task): RedirectResponse
    {
        Gate::authorize('delete', $task);
        $task->delete();
        Audit::log('task.deleted', $task, [], $this->user($request));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Workspace $workspace): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:5000'],
            'assignee_id' => ['nullable', 'integer', Rule::in($workspace->members()->pluck('users.id')->all())],
            'due_on' => ['nullable', 'date'],
            'affair_id' => ['nullable', 'uuid'],
            'vote_id' => ['nullable', 'uuid'],
            'person_id' => ['nullable', 'integer'],
        ]);

        // Only what this workspace has and the actor may see (scopes, D-103).
        if (! empty($data['vote_id'])) {
            $vote = Vote::query()->whereKey($data['vote_id'])->first()
                ?? throw ValidationException::withMessages(['vote_id' => __('tasks.errors.invalid_link')]);
            $data['affair_id'] = $vote->affair_id;
        }
        if (! empty($data['affair_id']) && ! Affair::query()->whereKey($data['affair_id'])->exists()) {
            throw ValidationException::withMessages(['affair_id' => __('tasks.errors.invalid_link')]);
        }
        if (! empty($data['person_id']) && ! Person::query()->whereKey($data['person_id'])->exists()) {
            throw ValidationException::withMessages(['person_id' => __('tasks.errors.invalid_link')]);
        }

        return [
            ...$data,
            'affair_id' => $data['affair_id'] ?? null,
            'vote_id' => $data['vote_id'] ?? null,
            'person_id' => $data['person_id'] ?? null,
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
