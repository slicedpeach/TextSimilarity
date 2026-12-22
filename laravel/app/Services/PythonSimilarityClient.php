<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PythonSimilarityClient
{
    public function health(): array
    {
        $response = Http::timeout($this->timeout())
            ->acceptJson()
            ->get($this->baseUrl().'/health');

        $response->throw();

        return $response->json();
    }

    public function demos(): array
    {
        $response = Http::timeout($this->timeout())
            ->acceptJson()
            ->get($this->baseUrl().'/demos');

        $response->throw();

        return $response->json('demos', []);
    }

    public function compare(array $payload): array
    {
        return $this->postJson('/compare', $payload);
    }

    /**
     * Fire-and-forget crawl; returns { job_id, status, poll_url }.
     */
    public function crawl(array $payload): array
    {
        return $this->postJson('/crawl', $payload, 15);
    }

    /**
     * Fire-and-forget match; returns { job_id, status, poll_url }.
     */
    public function match(array $payload): array
    {
        return $this->postJson('/match', $payload, 15);
    }

    public function job(string $jobId): array
    {
        try {
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->get($this->baseUrl().'/jobs/'.$jobId);
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                'Python API is unavailable. Start FastAPI on port 8001 first.',
                previous: $exception
            );
        }

        if ($response->status() === 404) {
            throw new RuntimeException('Job not found.');
        }

        $response->throw();

        return $response->json();
    }

    public function articles(?string $source = null): array
    {
        $query = array_filter(['source' => $source, 'limit' => 50]);

        try {
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->get($this->baseUrl().'/articles', $query);
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                'Python API is unavailable. Start FastAPI on port 8001 first.',
                previous: $exception
            );
        }

        $response->throw();

        return $response->json();
    }

    public function matches(int $limit = 50): array
    {
        try {
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->get($this->baseUrl().'/matches', ['limit' => $limit]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                'Python API is unavailable. Start FastAPI on port 8001 first.',
                previous: $exception
            );
        }

        $response->throw();

        return $response->json();
    }

    public function aprioriDatasets(): array
    {
        try {
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->get($this->baseUrl().'/apriori/datasets');
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                'Python API is unavailable. Start FastAPI on port 8001 first.',
                previous: $exception
            );
        }

        $response->throw();

        return $response->json('datasets', []);
    }

    public function aprioriDataset(string $datasetId = 'groceries'): array
    {
        try {
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->get($this->baseUrl().'/apriori/dataset', [
                    'dataset_id' => $datasetId,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                'Python API is unavailable. Start FastAPI on port 8001 first.',
                previous: $exception
            );
        }

        $response->throw();

        return $response->json();
    }

    public function aprioriRun(array $payload): array
    {
        return $this->postJson('/apriori/run', $payload, max($this->timeout(), 120));
    }

    public function treeDatasets(): array
    {
        try {
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->get($this->baseUrl().'/tree/datasets');
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                'Python API is unavailable. Start FastAPI on port 8001 first.',
                previous: $exception
            );
        }

        $response->throw();

        return $response->json('datasets', []);
    }

    public function treeDataset(string $datasetId = 'student_result'): array
    {
        try {
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->get($this->baseUrl().'/tree/dataset', [
                    'dataset_id' => $datasetId,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                'Python API is unavailable. Start FastAPI on port 8001 first.',
                previous: $exception
            );
        }

        $response->throw();

        return $response->json();
    }

    public function treeRun(array $payload): array
    {
        return $this->postJson('/tree/run', $payload, max($this->timeout(), 120));
    }

    private function postJson(string $path, array $payload, ?int $timeout = null): array
    {
        try {
            $response = Http::timeout($timeout ?? $this->timeout())
                ->acceptJson()
                ->asJson()
                ->post($this->baseUrl().$path, $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                'Python API is unavailable. Start FastAPI on port 8001 first.',
                previous: $exception
            );
        }

        if ($response->status() === 422) {
            $detail = $response->json('detail');
            $message = is_array($detail)
                ? ($detail['message'] ?? json_encode($detail, JSON_UNESCAPED_UNICODE))
                : (string) $detail;

            throw new RuntimeException($message ?: 'Validation error from the Python API.');
        }

        try {
            $response->throw();
        } catch (RequestException $exception) {
            throw new RuntimeException(
                'Similarity service error: '.$exception->getMessage(),
                previous: $exception
            );
        }

        return $response->json();
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('similarity.python_api_url'), '/');
    }

    private function timeout(): int
    {
        return (int) config('similarity.python_api_timeout', 60);
    }
}
