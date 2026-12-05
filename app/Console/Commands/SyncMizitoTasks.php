<?php

namespace App\Console\Commands;

use App\Actions\Task\SyncMizitoTasksAction;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use RuntimeException;

class SyncMizitoTasks extends Command
{
    protected $signature = 'mizito:sync-tasks';

    protected $description = 'Import open tasks from one Mizito project into DailyFlow (read-only in Mizito)';

    public function handle(SyncMizitoTasksAction $sync): int
    {
        $url = trim((string) config('mizito.mcp_url'));
        $project = trim((string) config('mizito.project_id'));
        $ownerId = filter_var(config('mizito.user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $destination = config('mizito.local_project_id');
        $localProjectId = $destination === null || $destination === ''
            ? null : filter_var($destination, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($url === '' || $project === '' || strlen($project) > 100 || $ownerId === false || $localProjectId === false) {
            $this->error('Configure MIZITO_MCP_URL, MIZITO_PROJECT_ID and MIZITO_DAILYFLOW_USER_ID (optional: MIZITO_DAILYFLOW_PROJECT_ID).');

            return self::FAILURE;
        }

        $owner = User::query()->find($ownerId);
        if (! $owner) {
            $this->error('The configured DailyFlow user does not exist.');

            return self::FAILURE;
        }

        try {
            $counts = $sync->execute($owner, $url, $project, $localProjectId);
        } catch (QueryException) {
            $this->error('DailyFlow database write failed. Verify that migrations are up to date; no sync changes were committed.');

            return self::FAILURE;
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Mizito sync: %d created, %d updated, %d unchanged, %d skipped.',
            $counts['created'],
            $counts['updated'],
            $counts['unchanged'],
            $counts['skipped'],
        ));

        return self::SUCCESS;
    }
}
