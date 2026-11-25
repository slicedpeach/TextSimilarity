<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompareArticlesRequest;
use App\Services\PythonSimilarityClient;
use Illuminate\Http\RedirectResponse;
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

        try {
            $this->client->health();
            $apiOnline = true;
            $demos = $this->client->demos();
        } catch (Throwable) {
            $apiOnline = false;
        }

        return view('compare', [
            'demos' => $demos,
            'apiOnline' => $apiOnline,
            'result' => session('compare_result'),
            'error' => session('compare_error'),
            'oldInput' => session()->getOldInput(),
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
