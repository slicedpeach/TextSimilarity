<?php

namespace App\Http\Controllers;

use App\Services\PythonSimilarityClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AprioriController extends Controller
{
    public function __construct(
        private readonly PythonSimilarityClient $client
    ) {
    }

    public function index(): View
    {
        $apiOnline = false;
        $datasets = [];
        $dataset = null;

        try {
            $this->client->health();
            $apiOnline = true;
            $datasets = $this->client->aprioriDatasets();
            $dataset = $this->client->aprioriDataset('groceries');
        } catch (Throwable) {
            $apiOnline = false;
        }

        return view('apriori', [
            'apiOnline' => $apiOnline,
            'datasets' => $datasets,
            'dataset' => $dataset,
            'result' => session('apriori_result'),
            'error' => session('apriori_error'),
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'dataset_id' => ['required', 'string', 'max:64'],
            'min_support' => ['required', 'numeric', 'gt:0', 'lte:1'],
            'min_confidence' => ['required', 'numeric', 'gt:0', 'lte:1'],
            'max_length' => ['nullable', 'integer', 'min:1', 'max:10'],
            'max_transactions' => ['nullable', 'integer', 'min:50', 'max:20000'],
        ]);

        $payload = [
            'dataset_id' => $validated['dataset_id'],
            'min_support' => (float) $validated['min_support'],
            'min_confidence' => (float) $validated['min_confidence'],
            'max_length' => isset($validated['max_length'])
                ? (int) $validated['max_length']
                : 4,
        ];

        if (! empty($validated['max_transactions'])) {
            $payload['max_transactions'] = (int) $validated['max_transactions'];
        }

        try {
            $result = $this->client->aprioriRun($payload);
        } catch (RuntimeException $exception) {
            return back()
                ->withInput()
                ->with('apriori_error', $exception->getMessage());
        } catch (Throwable $exception) {
            return back()
                ->withInput()
                ->with('apriori_error', 'Unexpected error: '.$exception->getMessage());
        }

        return back()
            ->withInput()
            ->with('apriori_result', $result);
    }
}
