<?php

namespace App\Actions\Task;

use App\Integrations\Mizito\MizitoTaskSource;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SyncMizitoTasksAction
{
    public function __construct(private MizitoTaskSource $source, private CreateTaskAction $createTask) {}

    /** @return array{created: int, updated: int, unchanged: int, skipped: int} */
    public function execute(User $user, string $url, string $sourceProject, ?int $localProjectId): array
    {
        if ($localProjectId !== null && ! Project::forUser($user->id)->whereKey($localProjectId)->exists()) {
            throw new RuntimeException('The destination project does not belong to the configured DailyFlow user.');
        }

        return $this->import($user, $sourceProject, $localProjectId, $this->source->fetch($url, $sourceProject));
    }

    /** @return array{created: int, updated: int, unchanged: int, skipped: int} */
    public function import(User $user, string $sourceProject, ?int $localProjectId, array $rows): array
    {
        $mapped = [];
        foreach ($rows as $id => $row) {
            $mapped[$id] = $this->map($row, $user->timezone ?: 'UTC');
        }

        return DB::transaction(function () use ($mapped, $user, $sourceProject, $localProjectId) {
            // Serialize overlapping imports for this user; the unique index is a second guard.
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($localProjectId !== null && ! Project::forUser($owner->id)->lockForUpdate()->find($localProjectId)) {
                throw new RuntimeException('The destination DailyFlow project is no longer available.');
            }

            $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];

            foreach ($mapped as $id => $values) {
                $task = Task::forUser($owner->id)->withTrashed()
                    ->where('mizito_project_id', $sourceProject)
                    ->where('mizito_task_id', (string) $id)
                    ->first();

                if ($task === null) {
                    $this->createTask->execute($owner, $values + ['project_id' => $localProjectId])
                        ->forceFill(['mizito_project_id' => $sourceProject, 'mizito_task_id' => (string) $id])->save();
                    $counts['created']++;
                } elseif ($task->trashed()) {
                    $counts['skipped']++;
                } else {
                    if ($task->recurrence_rule && $values['due_date'] === null) {
                        unset($values['due_date'], $values['due_time']);
                    }
                    $task->fill($values);
                    if ($task->isDirty()) {
                        $task->save();
                        $counts['updated']++;
                    } else {
                        $counts['unchanged']++;
                    }
                }
            }

            return $counts;
        }, attempts: 3);
    }

    private function map(array $row, string $timezone): array
    {
        $title = $row['title'] ?? null;
        if (! is_string($title) || trim($title) === '') {
            throw new RuntimeException('Mizito returned a task without a usable title.');
        }

        $notes = $row['notes'] ?? $row['description'] ?? null;
        if (is_string($notes)) {
            $notes = preg_replace('/<\s*(?:br\s*\/?|\/(?:p|div|li))\s*>/iu', "\n", $notes) ?? $notes;
            $notes = trim(html_entity_decode(strip_tags($notes), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        [$date, $time] = $this->deadline($row['deadline'] ?? null, $timezone);

        return [
            'title' => mb_substr(trim($title), 0, 255),
            'description' => is_string($notes) && $notes !== '' ? $notes : null,
            'due_date' => $date,
            'due_time' => $time,
        ];
    }

    private function deadline(mixed $value, string $timezone): array
    {
        if ($value === null || $value === '' || $value === false || $value === 0) {
            return [null, null];
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            [$year, $month, $day] = array_map('intval', explode('-', $value));
            if (checkdate($month, $day, $year)) {
                return [$value, null];
            }
        } elseif (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            [$year, $month, $day] = array_map('intval', explode('-', substr($value, 0, 10)));
            if (checkdate($month, $day, $year) && (int) substr($value, 11, 2) < 24
                && (int) substr($value, 14, 2) < 60 && (int) substr($value, 17, 2) < 60) {
                $local = CarbonImmutable::parse($value)->setTimezone($timezone);

                return [$local->toDateString(), $local->format('H:i:s')];
            }
        } elseif ((is_int($value) || is_string($value)) && preg_match('/^\d{13}$/D', (string) $value)) {
            $local = CarbonImmutable::createFromTimestampMs((string) $value, $timezone);

            return [$local->toDateString(), $local->format('H:i:s')];
        }

        throw new RuntimeException('Mizito returned an unsupported task deadline.');
    }
}
