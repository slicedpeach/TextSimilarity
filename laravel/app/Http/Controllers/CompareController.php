<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompareArticlesRequest;
use App\Services\PythonSimilarityClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class CompareController extends Controller
{
    public function __construct(
        private readonly PythonSimilarityClient $client
    ) {
    }

    public function index(): View
    {
        $demos = [];
        $apiOnline = false;
        $articleInventory = [
            'counts' => ['total' => 0, 'zoomit' => 0, 'digiato' => 0, 'matches' => 0],
            'articles' => [],
            'latest_crawl' => null,
        ];
        $matches = [];

        try {
            $this->client->health();
            $apiOnline = true;
            $demos = $this->client->demos();
            $articleInventory = $this->client->articles();
            $matches = $this->client->matches()['matches'] ?? [];
        } catch (Throwable) {
            $apiOnline = false;
        }

        return view('compare', [
            'demos' => $demos,
            'apiOnline' => $apiOnline,
            'result' => session('compare_result'),
            'error' => session('compare_error'),
            'oldInput' => session()->getOldInput(),
            'articleInventory' => $articleInventory,
            'matches' => $matches,
        ]);
    }

    public function compare(CompareArticlesRequest $request): RedirectResponse
    {
        $payload = $this->buildPayload($request);

        try {
            $result = $this->client->compare($payload);
        } catch (RuntimeException $exception) {
            return back()
                ->withInput()
                ->with('compare_error', $exception->getMessage());
        } catch (Throwable $exception) {
            return back()
                ->withInput()
                ->with('compare_error', 'Unexpected error: '.$exception->getMessage());
        }

        return back()
            ->withInput()
            ->with('compare_result', $result);
    }

    public function crawl(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'limit_per_source' => ['nullable', 'integer', 'min:1', 'max:20'],
            'delay_seconds' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'skip_existing' => ['sometimes', 'boolean'],
        ]);

        try {
            $started = $this->client->crawl([
                'limit_per_source' => (int) ($validated['limit_per_source'] ?? 8),
                'delay_seconds' => (float) ($validated['delay_seconds'] ?? 0.75),
                'skip_existing' => $request->boolean('skip_existing', true),
            ]);
        } catch (RuntimeException $exception) {
            return $this->jobStartFailure($request, $exception->getMessage());
        } catch (Throwable $exception) {
            return $this->jobStartFailure($request, 'Crawl failed: '.$exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json($started);
        }

        return back()->with('compare_error', 'Enable JavaScript to run crawl with live status polling.');
    }

    public function match(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'top_k' => ['nullable', 'integer', 'min:1', 'max:5'],
            'min_cosine' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'remove_stopwords' => ['sometimes', 'boolean'],
            'stemming' => ['sometimes', 'boolean'],
        ]);

        try {
            $started = $this->client->match([
                'top_k' => (int) ($validated['top_k'] ?? 1),
                'min_cosine' => (float) ($validated['min_cosine'] ?? 0.0),
                'options' => [
                    'remove_stopwords' => $request->boolean('remove_stopwords', true),
                    'stemming' => $request->boolean('stemming', false),
                ],
            ]);
        } catch (RuntimeException $exception) {
            return $this->jobStartFailure($request, $exception->getMessage());
        } catch (Throwable $exception) {
            return $this->jobStartFailure($request, 'Matching failed: '.$exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json($started);
        }

        return back()->with('compare_error', 'Enable JavaScript to run matching with live status polling.');
    }

    public function jobStatus(string $jobId): JsonResponse
    {
        try {
            $job = $this->client->job($jobId);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 502);
        } catch (Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 500);
        }

        return response()->json($job);
    }

    public function compareStored(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'stored_a_id' => ['required', 'integer', 'min:1'],
            'stored_b_id' => ['required', 'integer', 'min:1'],
            'remove_stopwords' => ['sometimes', 'boolean'],
            'stemming' => ['sometimes', 'boolean'],
        ]);

        try {
            $result = $this->client->compare([
                'stored_a_id' => (int) $validated['stored_a_id'],
                'stored_b_id' => (int) $validated['stored_b_id'],
                'options' => [
                    'remove_stopwords' => $request->boolean('remove_stopwords', true),
                    'stemming' => $request->boolean('stemming', false),
                ],
            ]);
        } catch (RuntimeException $exception) {
            return back()->with('compare_error', $exception->getMessage());
        } catch (Throwable $exception) {
            return back()->with('compare_error', 'Unexpected error: '.$exception->getMessage());
        }

        return back()->with('compare_result', $result);
    }

    private function jobStartFailure(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 502);
        }

        return back()->with('compare_error', $message);
    }

    private function buildPayload(CompareArticlesRequest $request): array
    {
        $options = [
            'remove_stopwords' => $request->boolean('remove_stopwords', true),
            'stemming' => $request->boolean('stemming', false),
        ];

        if ($request->input('mode') === 'demo') {
            return [
                'demo_id' => $request->input('demo_id'),
                'options' => $options,
            ];
        }

        if ($request->input('mode') === 'manual') {
            return [
                'article_a' => [
                    'text' => $request->input('text_a'),
                    'title' => $request->input('title_a') ?: 'Zoomit article (manual text)',
                    'source' => 'zoomit',
                ],
                'article_b' => [
                    'text' => $request->input('text_b'),
                    'title' => $request->input('title_b') ?: 'Digiato article (manual text)',
                    'source' => 'digiato',
                ],
                'options' => $options,
            ];
        }

        return [
            'article_a' => [
                'url' => $request->input('url_a'),
            ],
            'article_b' => [
                'url' => $request->input('url_b'),
            ],
            'options' => $options,
        ];
    }
}
