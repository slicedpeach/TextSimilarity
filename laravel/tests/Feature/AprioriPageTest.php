<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AprioriPageTest extends TestCase
{
    public function test_apriori_page_loads_when_python_is_offline(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/*' => Http::response(null, 500),
        ]);

        $response = $this->get('/apriori');

        $response->assertOk();
        $response->assertSee('Apriori Algorithm', false);
        $response->assertSee('offline', false);
        $response->assertSee('Document Similarity', false);
    }

    public function test_apriori_page_shows_dataset_when_api_online(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/health' => Http::response([
                'status' => 'ok',
                'service' => 'data-mining-lab',
            ]),
            'http://127.0.0.1:8001/apriori/datasets' => Http::response([
                'datasets' => [
                    [
                        'id' => 'groceries',
                        'name' => 'Groceries (Market Basket)',
                        'available' => true,
                        'transaction_count' => 9835,
                        'unique_item_count' => 169,
                    ],
                ],
            ]),
            'http://127.0.0.1:8001/apriori/dataset*' => Http::response([
                'id' => 'groceries',
                'name' => 'Groceries (Market Basket)',
                'description' => 'Categorical market-basket data',
                'source_url' => 'https://example.com/groceries.csv',
                'transaction_count' => 9835,
                'unique_item_count' => 169,
                'avg_basket_size' => 4.4,
                'sample_transactions' => [
                    ['index' => 0, 'items' => ['citrus fruit', 'margarine'], 'size' => 2],
                ],
            ]),
        ]);

        $response = $this->get('/apriori');

        $response->assertOk();
        $response->assertSee('online', false);
        $response->assertSee('Groceries (Market Basket)', false);
        $response->assertSee('citrus fruit', false);
    }

    public function test_apriori_run_stores_result_in_session(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/apriori/run' => Http::response($this->sampleAprioriPayload()),
            'http://127.0.0.1:8001/health' => Http::response(['status' => 'ok', 'service' => 'x']),
            'http://127.0.0.1:8001/apriori/datasets' => Http::response(['datasets' => []]),
            'http://127.0.0.1:8001/apriori/dataset*' => Http::response([
                'id' => 'groceries',
                'name' => 'Groceries',
                'transaction_count' => 100,
                'unique_item_count' => 10,
                'avg_basket_size' => 3,
                'sample_transactions' => [],
            ]),
        ]);

        $response = $this->from('/apriori')->post('/apriori', [
            'dataset_id' => 'groceries',
            'min_support' => 0.05,
            'min_confidence' => 0.3,
            'max_length' => 3,
        ]);

        $response->assertRedirect('/apriori');
        $response->assertSessionHas('apriori_result');

        $follow = $this->followRedirects($response);
        $follow->assertSee('whole milk', false);
        $follow->assertSee('Association rules', false);
        $follow->assertSee('Step-by-step levels', false);
        $follow->assertSee('0.5200', false);
    }

    private function sampleAprioriPayload(): array
    {
        return [
            'dataset' => [
                'id' => 'groceries',
                'name' => 'Groceries',
                'transaction_count' => 100,
            ],
            'pipeline' => ['Load transactions', 'Build C1', 'Prune to L1'],
            'params' => [
                'min_support' => 0.05,
                'min_confidence' => 0.3,
                'min_support_count' => 5,
                'transaction_count' => 100,
            ],
            'summary' => [
                'levels_computed' => 2,
                'frequent_itemset_count' => 2,
                'rule_count' => 1,
                'max_frequent_size' => 2,
            ],
            'levels' => [
                [
                    'k' => 1,
                    'explanation' => 'Counted items.',
                    'candidate_count' => 3,
                    'frequent_count' => 2,
                    'candidates' => [],
                    'frequent' => [
                        ['itemset' => ['whole milk'], 'support_count' => 20, 'support' => 0.2, 'frequent' => true],
                        ['itemset' => ['yogurt'], 'support_count' => 10, 'support' => 0.1, 'frequent' => true],
                    ],
                    'pruned_examples' => [
                        ['itemset' => ['soap'], 'support_count' => 1, 'support' => 0.01, 'frequent' => false],
                    ],
                ],
                [
                    'k' => 2,
                    'explanation' => 'Joined L1 into C2.',
                    'candidate_count' => 1,
                    'frequent_count' => 1,
                    'candidates' => [],
                    'frequent' => [
                        ['itemset' => ['whole milk', 'yogurt'], 'support_count' => 8, 'support' => 0.08, 'frequent' => true],
                    ],
                    'pruned_examples' => [],
                ],
            ],
            'frequent_itemsets' => [
                ['itemset' => ['whole milk'], 'size' => 1, 'support_count' => 20, 'support' => 0.2],
                ['itemset' => ['whole milk', 'yogurt'], 'size' => 2, 'support_count' => 8, 'support' => 0.08],
            ],
            'rules' => [
                [
                    'antecedent' => ['yogurt'],
                    'consequent' => ['whole milk'],
                    'support' => 0.08,
                    'confidence' => 0.52,
                    'lift' => 2.6,
                    'rule' => '{yogurt} ⇒ {whole milk}',
                ],
            ],
        ];
    }
}
