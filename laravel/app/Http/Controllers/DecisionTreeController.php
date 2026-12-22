<?php

namespace App\Http\Controllers;

use App\Services\PythonSimilarityClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class DecisionTreeController extends Controller
{
    public function __construct(
        private readonly PythonSimilarityClient $client
    ) {
    }

    public function index(): View
    {
        $apiOnline = false;
        $dataset = null;

        try {
            $this->client->health();
            $apiOnline = true;
            $dataset = $this->client->treeDataset('student_result');
        } catch (Throwable) {
            $apiOnline = false;
        }

        return view('tree', [
            'apiOnline' => $apiOnline,
            'dataset' => $dataset,
            'result' => session('tree_result'),
            'error' => session('tree_error'),
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'source' => ['required', 'in:student_result,play_tennis,custom'],
            'target' => ['nullable', 'string', 'max:64'],
            'max_depth' => ['nullable', 'integer', 'min:1', 'max:16'],
            'csv_text' => ['nullable', 'string', 'max:200000'],
            'csv_file' => ['nullable', 'file', 'max:1024'],
        ]);

        $payload = [
            'max_depth' => (int) ($validated['max_depth'] ?? 4),
        ];

        if (! empty($validated['target'])) {
            $payload['target'] = $validated['target'];
        }

        if ($validated['source'] === 'custom') {
            $csvText = trim((string) ($validated['csv_text'] ?? ''));
            if ($request->hasFile('csv_file')) {
                $csvText = trim((string) file_get_contents($request->file('csv_file')->getRealPath()));
            }
            if ($csvText === '') {
                return back()
                    ->withInput()
                    ->with('tree_error', 'Paste a CSV table or upload a CSV file.');
            }
            $payload['csv_text'] = $csvText;
            $payload['dataset_id'] = null;
        } else {
            $payload['dataset_id'] = $validated['source'];
        }

        try {
            $result = $this->client->treeRun($payload);
        } catch (RuntimeException $exception) {
            return back()
                ->withInput()
                ->with('tree_error', $exception->getMessage());
        } catch (Throwable $exception) {
            return back()
                ->withInput()
                ->with('tree_error', 'Unexpected error: '.$exception->getMessage());
        }

        return back()
            ->withInput()
            ->with('tree_result', $result);
    }
}
