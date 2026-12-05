<?php

namespace App\Integrations\Mizito;

use App\Actions\Task\SyncMizitoTasksAction;
use App\Models\MizitoConnection;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;

class ManageMizitoConnection
{
    public function __construct(private MizitoWorkspace $workspace, private SyncMizitoTasksAction $sync) {}

    public function settings(User $user): array
    {
        return [
            ...$this->summary($this->connection($user)),
            'local_projects' => Project::forUser($user->id)->ordered()->get(['id', 'name']),
        ];
    }

    public function test(User $user, ?string $token): array
    {
        $current = $this->connection($user);
        $projects = $this->workspace->projects($token ?? $this->sessionToken($current));

        if ($token !== null) {
            $keep = $current && in_array($current->source_project_id, array_column($projects, 'id'), true);
            $current = MizitoConnection::query()->updateOrCreate(['user_id' => $user->id], [
                'session_token' => $token,
                'source_project_id' => $keep ? $current->source_project_id : null,
                'source_project_name' => $keep ? $current->source_project_name : null,
                'local_project_id' => $keep ? $current->local_project_id : null,
                'last_synced_at' => $keep ? $current->last_synced_at : null,
            ]);
        }

        return [...$this->summary($current), 'projects' => $projects];
    }

    public function sync(User $user, string $source, ?int $destination): array
    {
        $current = $this->connection($user);
        $token = $this->sessionToken($current);
        $projects = array_column($this->workspace->projects($token), 'name', 'id');
        if (! array_key_exists($source, $projects)) {
            throw new MizitoConnectionException('پروژهٔ انتخابی در این حساب میزیتو در دسترس نیست. دوباره اتصال را تست کنید.', 422);
        }

        $counts = $this->sync->import($user, $source, $destination, $this->workspace->tasks($token, $source));
        $current->update([
            'source_project_id' => $source,
            'source_project_name' => $projects[$source],
            'local_project_id' => $destination,
            'last_synced_at' => now(),
        ]);

        return [...$this->summary($current), 'counts' => $counts];
    }

    public function disconnect(User $user): void
    {
        MizitoConnection::query()->where('user_id', $user->id)->delete();
    }

    private function sessionToken(?MizitoConnection $current): string
    {
        if (! $current) {
            throw new MizitoConnectionException('ابتدا توکن میزیتو را وارد و اتصال را تست کنید.', 422);
        }

        try {
            return $current->session_token;
        } catch (DecryptException) {
            throw new MizitoConnectionException('توکن ذخیره‌شده قابل خواندن نیست. توکن تازه وارد کنید.', 422);
        }
    }

    private function connection(User $user): ?MizitoConnection
    {
        return MizitoConnection::query()->where('user_id', $user->id)->first();
    }

    private function summary(?MizitoConnection $current): array
    {
        return [
            'connected' => $current !== null,
            'source_project_id' => $current?->source_project_id,
            'source_project_name' => $current?->source_project_name,
            'local_project_id' => $current?->local_project_id,
            'last_synced_at' => $current?->last_synced_at?->toIso8601String(),
        ];
    }
}
