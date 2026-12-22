<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DecisionTreePageTest extends TestCase
{
    public function test_tree_page_loads_when_python_is_offline(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/*' => Http::response(null, 500),
        ]);

        $response = $this->get('/tree');

        $response->assertOk();
        $response->assertSee('Decision Tree', false);
        $response->assertSee('offline', false);
        $response->assertSee('Apriori Mining', false);
    }

    public function test_tree_page_shows_dataset_when_api_online(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/health' => Http::response([
                'status' => 'ok',
                'service' => 'data-mining-lab',
            ]),
            'http://127.0.0.1:8001/tree/dataset*' => Http::response([
                'id' => 'student_result',
                'name' => 'Student Result (100 rows)',
                'description' => 'Categorical student records',
                'target' => 'result',
                'columns' => ['study', 'attendance', 'assignment', 'sleep', 'result'],
                'feature_columns' => ['study', 'attendance', 'assignment', 'sleep'],
                'row_count' => 100,
                'sample_rows' => [
                    [
                        'study' => 'high',
                        'attendance' => 'good',
                        'assignment' => 'complete',
                        'sleep' => 'ok',
                        'result' => 'pass',
                    ],
                ],
            ]),
        ]);

        $response = $this->get('/tree');

        $response->assertOk();
        $response->assertSee('online', false);
        $response->assertSee('Student Result (100 rows)', false);
        $response->assertSee('high', false);
    }

    public function test_tree_run_stores_result_in_session(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/tree/run' => Http::response($this->sampleTreePayload()),
            'http://127.0.0.1:8001/health' => Http::response(['status' => 'ok', 'service' => 'x']),
            'http://127.0.0.1:8001/tree/dataset*' => Http::response([
                'id' => 'student_result',
                'name' => 'Student Result',
                'target' => 'result',
                'columns' => ['study', 'result'],
                'feature_columns' => ['study'],
                'row_count' => 100,
                'sample_rows' => [],
            ]),
        ]);

        $response = $this->from('/tree')->post('/tree', [
            'source' => 'student_result',
            'target' => 'result',
            'max_depth' => 6,
        ]);

        $response->assertRedirect('/tree');
        $response->assertSessionHas('tree_result');

        $follow = $this->followRedirects($response);
        $follow->assertSee('study', false);
        $follow->assertSee('Visual tree', false);
        $follow->assertSee('IF study=high THEN pass', false);
    }

    private function sampleTreePayload(): array
    {
        return [
            'dataset' => ['id' => 'student_result', 'name' => 'Student Result'],
            'pipeline' => ['Load table', 'Compute Gain Ratio', 'Split'],
            'params' => ['target' => 'result', 'max_depth' => 4],
            'summary' => [
                'root_attribute' => 'study',
                'tree_depth' => 2,
                'leaf_count' => 3,
                'train_accuracy' => 1.0,
            ],
            'root_scores' => [
                [
                    'attribute' => 'study',
                    'info_gain' => 0.31,
                    'split_info' => 1.58,
                    'gain_ratio' => 0.20,
                ],
            ],
            'tree' => [
                'type' => 'split',
                'attribute' => 'study',
                'gain_ratio' => 0.20,
                'samples' => 100,
                'children' => [
                    'high' => [
                        'type' => 'leaf',
                        'prediction' => 'pass',
                        'samples' => 34,
                        'class_counts' => ['pass' => 34],
                    ],
                    'low' => [
                        'type' => 'leaf',
                        'prediction' => 'fail',
                        'samples' => 33,
                        'class_counts' => ['fail' => 30, 'pass' => 3],
                    ],
                ],
            ],
            'rules' => [
                'IF study=high THEN pass',
                'IF study=low THEN fail',
            ],
        ];
    }
}
