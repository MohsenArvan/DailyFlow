<?php

namespace App\Integrations\Mizito;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MizitoTaskSource
{
    /** @return array<string, array> */
    public function fetch(string $url, string $projectId): array
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['host']) || ! in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || (isset($parts['user']) || isset($parts['pass']))) {
            throw new RuntimeException('Configure a valid private MIZITO_MCP_URL.');
        }

        $tasks = [];
        $offset = 0;

        for ($page = 0; $page < 100; $page++) {
            $data = $this->call($url, 'mizito_list_tasks', [
                'scope' => 'project',
                'project_id' => $projectId,
                'offset' => $offset,
            ]);
            $rows = $data['tasks'] ?? null;

            if (! is_array($rows) || ! array_is_list($rows)) {
                throw new RuntimeException('Mizito did not return a task list.');
            }
            if ($rows === []) {
                return $tasks;
            }

            foreach ($rows as $row) {
                $id = is_array($row) ? ($row['_id'] ?? null) : null;
                if (! is_string($id) || trim($id) === '' || strlen($id) > 100 || isset($tasks[$id])) {
                    throw new RuntimeException('Mizito returned a missing, invalid or repeated task ID.');
                }

                $tasks[$id] = $row;
            }
            $offset += count($rows);
        }

        throw new RuntimeException('Mizito task pagination did not finish within 100 pages.');
    }

    private function call(string $url, string $tool, array $arguments): array
    {
        try {
            $response = Http::asJson()
                ->withHeaders(['Accept' => 'application/json, text/event-stream'])
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(15)
                ->post($url, [
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'method' => 'tools/call',
                    'params' => ['name' => $tool, 'arguments' => $arguments],
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Could not connect to the private Mizito MCP service.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('Mizito MCP returned HTTP '.$response->status().'.');
        }

        $rpc = $response->json();
        $result = $rpc['result'] ?? null;
        if (! is_array($result) || ($rpc['id'] ?? null) !== 1 || ($result['isError'] ?? false)) {
            throw new RuntimeException('Mizito MCP rejected the read. Check the connector session and project access.');
        }

        $data = $result['structuredContent'] ?? null;
        if (! is_array($data)) {
            $first = $result['content'][0] ?? [];
            $data = ($first['type'] ?? null) === 'text' && is_string($first['text'] ?? null)
                ? json_decode($first['text'], true) : null;
        }

        if (! is_array($data)) {
            throw new RuntimeException('Mizito MCP returned an unexpected response.');
        }

        return $data;
    }
}
