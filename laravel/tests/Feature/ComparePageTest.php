<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ComparePageTest extends TestCase
{
    public function test_compare_page_loads_when_python_is_offline(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/*' => Http::response(null, 500),
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Persian News Similarity', false);
        $response->assertSee('offline', false);
    }

    public function test_compare_page_shows_api_online_status(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/health' => Http::response([
                'status' => 'ok',
                'service' => 'persian-news-similarity',
            ]),
            'http://127.0.0.1:8001/demos' => Http::response([
                'demos' => [
                    [
                        'id' => 'same_event',
                        'label' => 'Scenario 1: two articles about the same tech event',
                        'description' => 'demo',
                        'article_a_title' => 'A',
                        'article_b_title' => 'B',
                    ],
                ],
            ]),
            'http://127.0.0.1:8001/articles*' => Http::response([
                'counts' => ['total' => 0, 'zoomit' => 0, 'digiato' => 0, 'matches' => 0],
                'articles' => [],
                'latest_crawl' => null,
            ]),
            'http://127.0.0.1:8001/matches*' => Http::response([
                'counts' => ['total' => 0, 'zoomit' => 0, 'digiato' => 0, 'matches' => 0],
                'matches' => [],
            ]),
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('online', false);
        $response->assertSee('Scenario 1', false);
        $response->assertSee('Cross-site crawl', false);
    }

    public function test_crawl_starts_python_job_and_returns_json(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/crawl' => Http::response([
                'job_id' => 'abc123',
                'status' => 'queued',
                'kind' => 'crawl',
                'poll_url' => '/jobs/abc123',
            ]),
        ]);

        $response = $this->postJson('/crawl', [
            'limit_per_source' => 5,
            'delay_seconds' => 0.5,
            'skip_existing' => true,
        ]);

        $response->assertOk();
        $response->assertJson([
            'job_id' => 'abc123',
            'status' => 'queued',
            'kind' => 'crawl',
        ]);
    }

    public function test_job_status_proxies_python(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/jobs/abc123' => Http::response([
                'id' => 'abc123',
                'kind' => 'crawl',
                'status' => 'running',
                'message' => 'Fetching…',
                'progress' => 0.4,
                'done' => false,
            ]),
        ]);

        $response = $this->getJson('/jobs/abc123');

        $response->assertOk();
        $response->assertJson([
            'id' => 'abc123',
            'status' => 'running',
            'progress' => 0.4,
        ]);
    }

    public function test_compare_posts_demo_and_renders_metrics_from_python(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/health' => Http::response(['status' => 'ok', 'service' => 'x']),
            'http://127.0.0.1:8001/demos' => Http::response(['demos' => []]),
            'http://127.0.0.1:8001/compare' => Http::response($this->sampleComparePayload()),
            'http://127.0.0.1:8001/articles*' => Http::response([
                'counts' => ['total' => 0, 'zoomit' => 0, 'digiato' => 0, 'matches' => 0],
                'articles' => [],
                'latest_crawl' => null,
            ]),
            'http://127.0.0.1:8001/matches*' => Http::response(['matches' => []]),
        ]);

        $response = $this->from('/')->post('/compare', [
            'mode' => 'demo',
            'demo_id' => 'same_event',
            'remove_stopwords' => '1',
        ]);

        $response->assertRedirect('/');
        $response->assertSessionHas('compare_result');

        $follow = $this->followRedirects($response);
        $follow->assertSee('0.8123', false);
        $follow->assertSee('Cosine similarity', false);
        $follow->assertSee('Euclidean distance', false);
        $follow->assertSee('Comparable scales', false);
        $follow->assertSee('Vectors &amp; calculation', false);
        $follow->assertSee('گوشی', false);
    }

    public function test_manual_compare_validation_requires_texts(): void
    {
        Http::fake();

        $response = $this->from('/')->post('/compare', [
            'mode' => 'manual',
            'text_a' => '',
            'text_b' => '',
        ]);

        $response->assertRedirect('/');
        $response->assertSessionHasErrors(['text_a', 'text_b']);
    }

    public function test_python_validation_error_is_surfaced(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/compare' => Http::response([
                'detail' => [
                    'message' => 'Could not extract the main article body. Please paste the text manually.',
                    'fallback' => 'manual_text',
                ],
            ], 422),
        ]);

        $response = $this->from('/')->post('/compare', [
            'mode' => 'urls',
            'url_a' => 'https://www.zoomit.ir/example/',
            'url_b' => 'https://digiato.com/example/',
        ]);

        $response->assertRedirect('/');
        $response->assertSessionHas('compare_error');
        $this->assertStringContainsString(
            'manually',
            session('compare_error')
        );
    }

    private function sampleComparePayload(): array
    {
        return [
            'articles' => [
                'a' => [
                    'title' => 'Sample article A',
                    'source' => 'zoomit',
                    'url' => null,
                    'extraction_method' => 'manual',
                    'char_count' => 120,
                ],
                'b' => [
                    'title' => 'Sample article B',
                    'source' => 'digiato',
                    'url' => null,
                    'extraction_method' => 'manual',
                    'char_count' => 110,
                ],
                'demo' => [
                    'id' => 'same_event',
                    'label' => 'Scenario 1',
                    'description' => 'Description',
                ],
            ],
            'preprocessing' => [
                'a' => [
                    'original_word_count' => 40,
                    'processed_word_count' => 25,
                    'removed_stopword_count' => 10,
                    'tokens' => ['گوشی', 'دوربین'],
                    'token_preview' => ['گوشی', 'دوربین', 'پردازنده'],
                ],
                'b' => [
                    'original_word_count' => 38,
                    'processed_word_count' => 24,
                    'removed_stopword_count' => 9,
                    'tokens' => ['گوشی', 'باتری'],
                    'token_preview' => ['گوشی', 'باتری', 'شارژ'],
                ],
            ],
            'bag_of_words' => [
                'vocabulary' => ['باتری', 'دوربین', 'گوشی'],
                'vocabulary_size' => 3,
                'vector_a' => [0, 2, 3],
                'vector_b' => [1, 0, 2],
                'vector_table' => [
                    ['term' => 'باتری', 'index' => 0, 'a' => 0, 'b' => 1, 'diff' => -1, 'squared_diff' => 1],
                    ['term' => 'دوربین', 'index' => 1, 'a' => 2, 'b' => 0, 'diff' => 2, 'squared_diff' => 4],
                    ['term' => 'گوشی', 'index' => 2, 'a' => 3, 'b' => 2, 'diff' => 1, 'squared_diff' => 1],
                ],
                'top_terms_a' => [['term' => 'گوشی', 'count' => 3]],
                'top_terms_b' => [['term' => 'گوشی', 'count' => 2]],
                'shared_words' => ['گوشی'],
                'unique_to_a' => ['دوربین'],
                'unique_to_b' => ['باتری'],
                'comparison_table' => [
                    ['term' => 'گوشی', 'freq_a' => 3, 'freq_b' => 2],
                    ['term' => 'دوربین', 'freq_a' => 2, 'freq_b' => 0],
                ],
            ],
            'metrics' => [
                'cosine_similarity' => 0.8123,
                'cosine_similarity_percent' => 81.23,
                'cosine_distance' => 0.1877,
                'euclidean_distance' => 2.2361,
                'relative_euclidean_distance' => 0.4,
                'euclidean_similarity' => 0.3091,
                'euclidean_similarity_percent' => 30.91,
                'comparable' => [
                    'as_similarity' => [
                        'cosine_similarity' => 0.8123,
                        'euclidean_similarity' => 0.3091,
                    ],
                    'as_distance' => [
                        'cosine_distance' => 0.1877,
                        'relative_euclidean_distance' => 0.4,
                    ],
                ],
                'calculation' => [
                    'components' => [
                        'dot_product' => 6.0,
                        'norm_a' => 3.605551,
                        'norm_b' => 2.236068,
                        'squared_diff_sum' => 5.0,
                        'dimension' => 3,
                    ],
                    'steps' => [
                        'cosine_similarity' => '6.000000 / (3.605551 * 2.236068) = 0.812300',
                        'cosine_distance' => '1 - 0.812300 = 0.187700',
                        'euclidean_distance' => 'sqrt(5.000000) = 2.236068',
                        'relative_euclidean_distance' => '2.236068 / (3.605551 + 2.236068) = 0.400000',
                        'euclidean_similarity' => '1 / (1 + 2.236068) = 0.309017',
                    ],
                    'top_dimension_diffs' => [
                        ['term' => 'دوربین', 'index' => 1, 'a' => 2, 'b' => 0, 'diff' => 2.0, 'squared_diff' => 4.0],
                    ],
                ],
            ],
            'pipeline' => ['Extract', 'Normalize'],
            'options' => [
                'remove_stopwords' => true,
                'stemming' => false,
            ],
        ];
    }
}
