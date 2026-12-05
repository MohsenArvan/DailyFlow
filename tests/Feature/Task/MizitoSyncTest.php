<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->owner = User::factory()->create(['timezone' => 'Asia/Tehran']);
    config([
        'mizito.mcp_url' => 'http://mizito.test/mcp',
        'mizito.project_id' => 'work-project',
        'mizito.user_id' => $this->owner->id,
    ]);
    Http::preventStrayRequests();
});

function mizitoMockReply(Request $request, array $tasks)
{
    expect($request['method'])->toBe('tools/call')
        ->and($request['params']['name'])->toBe('mizito_list_tasks')
        ->and($request['params']['arguments']['scope'])->toBe('project')
        ->and($request['params']['arguments']['project_id'])->toBe('work-project');

    return Http::response([
        'jsonrpc' => '2.0',
        'id' => 1,
        'result' => ['structuredContent' => ['tasks' => $tasks]],
    ]);
}

it('imports one project, paginates, and updates the same tasks without duplicates', function () {
    $other = User::factory()->create();
    $project = Project::factory()->create(['user_id' => $this->owner->id]);
    config(['mizito.local_project_id' => $project->id]);
    $foreign = Task::factory()->create(['user_id' => $other->id]);
    $foreign->forceFill(['mizito_project_id' => 'work-project', 'mizito_task_id' => 'a'])->save();
    $title = 'شروع';
    Http::fake(function (Request $request) use (&$title) {
        return mizitoMockReply($request, match ($request['params']['arguments']['offset']) {
            0 => [['_id' => 'a', 'title' => $title, 'notes' => '<b>متن</b>', 'deadline' => '2026-12-05T22:30:00Z']],
            1 => [['_id' => 'b', 'title' => 'بدون ساعت', 'deadline' => '2026-12-05']],
            2 => [],
        });
    });

    $this->artisan('mizito:sync-tasks')->assertSuccessful();
    $task = Task::forUser($this->owner->id)->where('mizito_task_id', 'a')->firstOrFail();
    expect($task->title)->toBe('شروع')
        ->and($task->description)->toBe('متن')
        ->and($task->project_id)->toBe($project->id)
        ->and($task->due_date->toDateString())->toBe('2026-12-06')
        ->and($task->due_time)->toBe('02:00:00');
    $dateOnly = Task::forUser($this->owner->id)->where('mizito_task_id', 'b')->firstOrFail();
    expect($dateOnly->due_date->toDateString())->toBe('2026-12-05')->and($dateOnly->due_time)->toBeNull();

    $title = 'ویرایش';
    $this->artisan('mizito:sync-tasks')->assertSuccessful();
    expect(Task::forUser($this->owner->id)->count())->toBe(2)
        ->and($task->fresh()->title)->toBe('ویرایش')
        ->and($foreign->fresh()->title)->toBe($foreign->title);

    $dateOnly->delete();
    $this->artisan('mizito:sync-tasks')->assertSuccessful();
    expect($dateOnly->fresh()->trashed())->toBeTrue()
        ->and(Task::forUser($this->owner->id)->count())->toBe(1);
});

it('does not partially import when a later page fails', function () {
    Http::fake(fn (Request $request) => $request['params']['arguments']['offset'] === 0
        ? mizitoMockReply($request, [['_id' => 'a', 'title' => 'Example']])
        : Http::response([], 503));

    $this->artisan('mizito:sync-tasks')->assertFailed();
    expect(Task::forUser($this->owner->id)->count())->toBe(0);
});

it('accepts a text MCP response and does not delete tasks absent from the source', function () {
    Http::fake(fn (Request $request) => Http::response([
        'jsonrpc' => '2.0',
        'id' => 1,
        'result' => ['content' => [['type' => 'text', 'text' => json_encode([
            'tasks' => $request['params']['arguments']['offset'] === 0
                ? [['_id' => 'a', 'title' => 'Example']] : [],
        ], JSON_THROW_ON_ERROR)]]],
    ]));
    $this->artisan('mizito:sync-tasks')->assertSuccessful();

    Http::fake(fn (Request $request) => mizitoMockReply($request, []));
    $this->artisan('mizito:sync-tasks')->assertSuccessful();
    expect(Task::forUser($this->owner->id)->count())->toBe(1);
});

it('rejects binding to another user’s local project before calling MCP', function () {
    config(['mizito.local_project_id' => Project::factory()->create()->id]);
    Http::fake();
    $this->artisan('mizito:sync-tasks')->assertFailed();
    Http::assertNothingSent();
});
