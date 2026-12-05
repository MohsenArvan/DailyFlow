<?php

use App\Models\MizitoConnection;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
    Http::preventStrayRequests();
});

it('requires a DailyFlow session to see integration settings', function () {
    $this->getJson('/api/v1/integrations/mizito')->assertUnauthorized();
});

it('tests and encrypts the credential, syncs one chosen project twice and disconnects without deleting tasks', function () {
    $user = User::factory()->create(['timezone' => 'Asia/Tehran']);
    $project = Project::factory()->create(['user_id' => $user->id]);
    $foreign = Project::factory()->create();
    $title = 'تسک میزیتو';
    Sanctum::actingAs($user);

    Http::fake(function (Request $request) use (&$title) {
        expect($request->header('x-token'))->toBe(['demo-private-token'])->and($request->method())->toBe('POST');

        return match ($request->url()) {
            'https://app.mizito.ir/api/projects/getList' => Http::response(['projects' => [['_id' => 'm1', 'title' => 'تیم محصول']]]),
            'https://app.mizito.ir/api/tasks/upcoming' => Http::response($request['from'] === 0 && $request['project_id'] === 'm1'
                ? [['_id' => 't1', 'title' => $title, 'notes' => 'متن نمونه', 'deadline' => '2026-12-05T22:30:00Z']] : []),
        };
    });

    $this->getJson('/api/v1/integrations/mizito')
        ->assertOk()->assertJsonPath('connected', false)->assertJsonCount(1, 'local_projects')
        ->assertJsonMissing(['id' => $foreign->id]);
    $this->postJson('/api/v1/integrations/mizito/test', ['mizito_token' => 'demo-private-token'])
        ->assertOk()->assertJsonPath('projects.0.name', 'تیم محصول')->assertDontSee('demo-private-token');
    expect(DB::table('mizito_connections')->where('user_id', $user->id)->value('session_token'))->not->toBe('demo-private-token');
    expect(MizitoConnection::query()->where('user_id', $user->id)->value('session_token'))->toBe('demo-private-token');

    $payload = ['source_project_id' => 'm1', 'local_project_id' => $project->id];
    $this->postJson('/api/v1/integrations/mizito/sync', $payload)
        ->assertOk()->assertJsonPath('counts.created', 1)->assertJsonPath('source_project_id', 'm1');
    $title = 'تسک ویرایش‌شده';
    $this->postJson('/api/v1/integrations/mizito/sync', $payload)->assertOk()->assertJsonPath('counts.updated', 1);
    $this->postJson('/api/v1/integrations/mizito/sync', $payload)->assertOk()->assertJsonPath('counts.unchanged', 1);

    $task = Task::forUser($user->id)->sole();
    expect($task->title)->toBe($title)->and($task->description)->toBe('متن نمونه')
        ->and($task->project_id)->toBe($project->id)->and($task->due_date->toDateString())->toBe('2026-12-06')
        ->and($task->due_time)->toBe('02:00:00');

    $this->getJson('/api/v1/integrations/mizito')->assertOk()->assertJsonPath('source_project_id', 'm1')->assertDontSee('demo-private-token');
    $this->deleteJson('/api/v1/integrations/mizito')->assertNoContent();
    $this->assertDatabaseMissing('mizito_connections', ['user_id' => $user->id]);
    $this->assertDatabaseHas('tasks', ['id' => $task->id]);
});

it('rejects invalid credentials without saving or echoing them', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    Http::fake(['https://app.mizito.ir/api/projects/getList' => Http::response(['error' => 'secret-invalid-token'], 401)]);

    $this->postJson('/api/v1/integrations/mizito/test', ['mizito_token' => 'secret-invalid-token'])
        ->assertUnprocessable()->assertDontSee('secret-invalid-token');
    $this->assertDatabaseMissing('mizito_connections', ['user_id' => $user->id]);
});

it('blocks foreign destination projects and source projects not on this workspace', function () {
    $user = User::factory()->create();
    $foreign = Project::factory()->create();
    Sanctum::actingAs($user);
    MizitoConnection::query()->create(['user_id' => $user->id, 'session_token' => 'seed-token']);
    Http::fake(['https://app.mizito.ir/api/projects/getList' => Http::response(['projects' => [['_id' => 'mine']]])]);

    $this->postJson('/api/v1/integrations/mizito/sync', ['source_project_id' => 'mine', 'local_project_id' => $foreign->id])
        ->assertUnprocessable()->assertJsonValidationErrors('local_project_id');
    Http::assertNothingSent();
    $this->postJson('/api/v1/integrations/mizito/sync', ['source_project_id' => 'someone-else'])->assertUnprocessable();
    Http::assertSentCount(1);
    $this->assertDatabaseCount('tasks', 0);
});

it('keeps credential and settings isolated between DailyFlow users', function () {
    $other = User::factory()->create();
    MizitoConnection::query()->create(['user_id' => $other->id, 'session_token' => 'someone-elses-token']);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/integrations/mizito')->assertOk()->assertJsonPath('connected', false);
    $this->postJson('/api/v1/integrations/mizito/test')->assertUnprocessable();
    $this->deleteJson('/api/v1/integrations/mizito')->assertNoContent();
    $this->assertDatabaseHas('mizito_connections', ['user_id' => $other->id]);
    Http::assertNothingSent();
});
