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
        try {
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->asJson()
                ->post($this->baseUrl().'/compare', $payload);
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
