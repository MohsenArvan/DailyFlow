<?php

namespace App\Integrations\Mizito;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MizitoWorkspace
{
    // Fixed upstream and read-only paths. Never forward a token to a caller-supplied URL.
    private const API = 'https://app.mizito.ir/api';

    /** @return list<array{id: string, name: string}> */
    public function projects(string $token): array
    {
        $data = $this->read($token, '/projects/getList', []);
        $projects = $data['projects'] ?? null;
        if (! is_array($projects) || ! array_is_list($projects)) {
            throw new MizitoConnectionException('میزیتو فهرست معتبر پروژه‌ها را برنگرداند.');
        }

        $result = [];
        foreach ($projects as $project) {
            $id = $project['_id'] ?? null;
            $name = $project['title'] ?? null;
            if (is_string($id) && $id !== '' && strlen($id) <= 100) {
                $result[] = ['id' => $id, 'name' => is_string($name) && trim($name) !== '' ? mb_substr($name, 0, 255) : $id];
            }
        }

        return $result;
    }

    /** @return array<string, array> */
    public function tasks(string $token, string $projectId): array
    {
        $tasks = [];
        $deadline = hrtime(true) + 15_000_000_000;
        for ($page = 0; $page < 100; $page++) {
            $left = ($deadline - hrtime(true)) / 1_000_000_000;
            if ($left < 1) {
                break;
            }
            $rows = $this->read($token, '/tasks/upcoming', [
                'project_id' => $projectId,
                'all' => true,
                'sort_type' => 'default',
                'filter' => null,
                'from' => count($tasks),
            ], min($left, 6));

            if (! array_is_list($rows)) {
                throw new MizitoConnectionException('میزیتو فهرست معتبر تسک‌ها را برنگرداند.');
            }
            if ($rows === []) {
                return $tasks;
            }

            foreach ($rows as $row) {
                $id = $row['_id'] ?? null;
                if (! is_string($id) || trim($id) === '' || strlen($id) > 100 || isset($tasks[$id])) {
                    throw new MizitoConnectionException('شناسهٔ نامعتبر یا تکراری در پاسخ میزیتو دریافت شد.');
                }
                $tasks[$id] = $row;
            }
        }

        throw new MizitoConnectionException('دریافت تمام تسک‌ها از میزیتو کامل نشد. هیچ تسکی تغییر نکرد.');
    }

    private function read(string $token, string $path, array $params, float $timeout = 6): array
    {
        try {
            $response = Http::asJson()->acceptJson()
                ->withHeaders(['x-token' => $token])
                ->withoutRedirecting()->connectTimeout(2)->timeout($timeout)
                ->withBody(json_encode((object) $params, JSON_THROW_ON_ERROR), 'application/json')
                ->post(self::API.$path);
        } catch (ConnectionException) {
            throw new MizitoConnectionException('فعلاً دسترسی به میزیتو ممکن نیست. اتصال سرور DailyFlow به میزیتو را بررسی کنید.');
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new MizitoConnectionException('توکن میزیتو معتبر نیست یا دسترسی کافی ندارد. با توکن تازه دوباره امتحان کنید.', 422);
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || ! empty($data['error']) || ! empty($data['db_error'])) {
            throw new MizitoConnectionException('پاسخ معتبری از میزیتو دریافت نشد.');
        }

        return $data;
    }
}
