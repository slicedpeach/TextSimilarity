<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Persian News Similarity | Bag of Words</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"IBM Plex Sans"', 'Segoe UI', 'sans-serif'],
                        mono: ['"IBM Plex Mono"', 'ui-monospace', 'monospace'],
                    },
                    colors: {
                        ink: '#0f172a',
                        moss: '#0f766e',
                        ember: '#c2410c',
                    }
                }
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            background:
                radial-gradient(circle at 12% 8%, rgba(15, 118, 110, 0.12), transparent 42%),
                radial-gradient(circle at 88% 0%, rgba(194, 65, 12, 0.08), transparent 36%),
                linear-gradient(180deg, #f8fafc 0%, #eef2ff 100%);
        }
        .metric-bar {
            height: 0.55rem;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
        }
        .metric-bar > span {
            display: block;
            height: 100%;
            background: linear-gradient(90deg, #0f766e, #14b8a6);
        }
        .metric-bar.ember > span {
            background: linear-gradient(90deg, #c2410c, #fb923c);
        }
        .chart-row {
            display: grid;
            grid-template-columns: 7rem 1fr 3rem;
            gap: 0.5rem;
            align-items: center;
        }
        .chart-track {
            height: 0.7rem;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
        }
        .chart-fill-a { background: #0f766e; height: 100%; }
        .chart-fill-b { background: #c2410c; height: 100%; }
        details.panel > summary {
            cursor: pointer;
            list-style: none;
        }
        details.panel > summary::-webkit-details-marker { display: none; }
        .vector-scroll { max-height: 28rem; overflow: auto; }
    </style>
</head>
<body class="font-sans text-ink min-h-screen">
<div class="max-w-6xl mx-auto px-4 py-8 sm:py-12">
    <nav class="mb-6 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('compare.index') }}"
           class="rounded-xl border border-teal-200 bg-teal-50 px-3 py-1.5 text-teal-900 font-medium">
            Document Similarity
        </a>
        <a href="{{ route('apriori.index') }}"
           class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 text-slate-600 hover:border-indigo-300 hover:text-indigo-800 transition">
            Apriori Mining
        </a>
        <a href="{{ route('tree.index') }}"
           class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 text-slate-600 hover:border-amber-300 hover:text-amber-800 transition">
            Decision Tree
        </a>
    </nav>

    <header class="mb-10">
        <p class="text-moss text-sm font-semibold mb-2">Data Mining · Document Similarity</p>
        <h1 class="text-3xl sm:text-4xl font-bold tracking-tight mb-3">
            Persian News Similarity
        </h1>
        <div class="mt-4 inline-flex items-center gap-2 text-sm">
            <span class="w-2.5 h-2.5 rounded-full {{ $apiOnline ? 'bg-teal-500' : 'bg-rose-500' }}"></span>
            <span class="text-slate-600">
                Python API: {{ $apiOnline ? 'online' : 'offline' }}
            </span>
        </div>
    </header>

    @if ($error)
        <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-rose-800">
            <p class="font-semibold mb-1">Error</p>
            <p class="leading-7">{{ $error }}</p>
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-amber-900">
            <ul class="list-disc pl-5 space-y-1">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $counts = $articleInventory['counts'] ?? ['total' => 0, 'zoomit' => 0, 'digiato' => 0, 'matches' => 0];
    @endphp

    <section class="mb-8 rounded-3xl bg-white/90 border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 mb-6">
            <h2 class="text-xl font-bold">Cross-site crawl &amp; match</h2>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                <div class="rounded-2xl bg-slate-50 px-3 py-3">
                    <p class="text-xs text-slate-500">Stored</p>
                    <p class="text-xl font-bold">{{ $counts['total'] ?? 0 }}</p>
                </div>
                <div class="rounded-2xl bg-teal-50 px-3 py-3">
                    <p class="text-xs text-slate-500">Zoomit</p>
                    <p class="text-xl font-bold text-moss">{{ $counts['zoomit'] ?? 0 }}</p>
                </div>
                <div class="rounded-2xl bg-orange-50 px-3 py-3">
                    <p class="text-xs text-slate-500">Digiato</p>
                    <p class="text-xl font-bold text-ember">{{ $counts['digiato'] ?? 0 }}</p>
                </div>
                <div class="rounded-2xl bg-slate-50 px-3 py-3">
                    <p class="text-xs text-slate-500">Matches</p>
                    <p class="text-xl font-bold">{{ $counts['matches'] ?? 0 }}</p>
                </div>
            </div>
        </div>

        <div id="job-status" class="hidden mb-4 rounded-2xl border px-5 py-4">
            <div class="flex items-start justify-between gap-3 mb-2">
                <div>
                    <p id="job-status-title" class="font-semibold mb-1">Job status</p>
                    <p id="job-status-message" class="text-sm leading-7 text-slate-700">Starting…</p>
                </div>
                <span id="job-status-badge" class="text-xs font-semibold uppercase tracking-wide px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600">queued</span>
            </div>
            <div class="metric-bar"><span id="job-progress-bar" style="width: 0%"></span></div>
            <p id="job-status-meta" class="text-xs text-slate-500 mt-2"></p>
        </div>

        <div class="grid lg:grid-cols-2 gap-4 mb-6">
            <form method="POST" action="{{ route('crawl.run') }}" id="crawl-form" class="rounded-2xl border border-slate-200 bg-slate-50/70 p-5 space-y-4">
                @csrf
                <h3 class="font-semibold">1. Crawl listings</h3>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block text-sm">
                        <span class="text-slate-600">Articles / source</span>
                        <input type="number" name="limit_per_source" min="1" max="20" value="{{ old('limit_per_source', 8) }}"
                               class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm">
                        <span class="text-slate-600">Delay (sec)</span>
                        <input type="number" step="0.25" min="0" max="5" name="delay_seconds" value="{{ old('delay_seconds', 0.75) }}"
                               class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                    </label>
                </div>
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="skip_existing" value="1" class="rounded border-slate-300 text-moss" @checked(old('skip_existing', true))>
                    Skip URLs already in storage
                </label>
                <button type="submit" id="crawl-submit"
                        class="inline-flex items-center justify-center rounded-2xl bg-ink text-white px-5 py-2.5 font-semibold hover:bg-slate-800 transition"
                        @disabled(! $apiOnline)>
                    Crawl Zoomit + Digiato
                </button>
            </form>

            <form method="POST" action="{{ route('match.run') }}" id="match-form" class="rounded-2xl border border-slate-200 bg-slate-50/70 p-5 space-y-4">
                @csrf
                <h3 class="font-semibold">2. Find best Digiato match</h3>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block text-sm">
                        <span class="text-slate-600">Top-K per Zoomit</span>
                        <input type="number" name="top_k" min="1" max="5" value="{{ old('top_k', 1) }}"
                               class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                    </label>
                    <label class="block text-sm">
                        <span class="text-slate-600">Min cosine</span>
                        <input type="number" step="0.05" min="0" max="1" name="min_cosine" value="{{ old('min_cosine', 0) }}"
                               class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                    </label>
                </div>
                <div class="flex flex-col gap-2 text-sm">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="remove_stopwords" value="1" class="rounded border-slate-300 text-moss" @checked(true)>
                        Remove stop words
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="stemming" value="1" class="rounded border-slate-300 text-moss">
                        Stemming
                    </label>
                </div>
                <button type="submit" id="match-submit"
                        class="inline-flex items-center justify-center rounded-2xl bg-moss text-white px-5 py-2.5 font-semibold hover:bg-teal-800 transition"
                        @disabled(! $apiOnline || ($counts['zoomit'] ?? 0) < 1 || ($counts['digiato'] ?? 0) < 1)>
                    Rank cross-site matches
                </button>
            </form>
        </div>

        @if (!empty($matches))
            <div class="overflow-x-auto rounded-2xl border border-slate-200">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th class="px-4 py-3 font-medium">Zoomit</th>
                            <th class="px-4 py-3 font-medium">Best Digiato match</th>
                            <th class="px-4 py-3 font-medium">Cosine</th>
                            <th class="px-4 py-3 font-medium">Euclidean</th>
                            <th class="px-4 py-3 font-medium"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($matches as $match)
                            <tr class="border-t border-slate-100 align-top">
                                <td class="px-4 py-3">
                                    <p class="font-medium leading-6" dir="auto">{{ $match['zoomit_title'] ?? '—' }}</p>
                                    @if (!empty($match['zoomit_url']))
                                        <a href="{{ $match['zoomit_url'] }}" target="_blank" rel="noopener"
                                           class="text-xs text-moss break-all">source</a>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium leading-6" dir="auto">{{ $match['digiato_title'] ?? '—' }}</p>
                                    @if (!empty($match['digiato_url']))
                                        <a href="{{ $match['digiato_url'] }}" target="_blank" rel="noopener"
                                           class="text-xs text-ember break-all">source</a>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-mono">{{ number_format($match['cosine_similarity'] ?? 0, 4) }}</td>
                                <td class="px-4 py-3 font-mono">{{ number_format($match['euclidean_distance'] ?? 0, 4) }}</td>
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('compare.stored') }}">
                                        @csrf
                                        <input type="hidden" name="stored_a_id" value="{{ $match['zoomit_id'] }}">
                                        <input type="hidden" name="stored_b_id" value="{{ $match['digiato_id'] }}">
                                        <input type="hidden" name="remove_stopwords" value="1">
                                        <button type="submit"
                                                class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50">
                                            Full comparison
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if (!empty($articleInventory['articles']))
            <details class="panel mt-6">
                <summary class="font-semibold text-sm text-slate-700">Stored article inventory ({{ count($articleInventory['articles']) }} shown)</summary>
                <div class="mt-3 grid md:grid-cols-2 gap-3">
                    @foreach ($articleInventory['articles'] as $article)
                        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                            <p class="text-xs uppercase tracking-wide text-slate-500 mb-1">{{ $article['source'] ?? '' }}</p>
                            <p class="font-medium leading-6" dir="auto">{{ $article['title'] ?? '—' }}</p>
                            <p class="text-xs text-slate-500 mt-1">{{ $article['char_count'] ?? 0 }} chars</p>
                        </div>
                    @endforeach
                </div>
            </details>
        @endif
    </section>

    <form method="POST" action="{{ route('compare.run') }}" class="space-y-6" id="compare-form">
        @csrf

        <section class="rounded-3xl bg-white/90 border border-slate-200 shadow-sm p-6 sm:p-8">
            <h2 class="text-xl font-bold mb-4">Article inputs</h2>

            <div class="flex flex-wrap gap-2 mb-6" id="mode-tabs">
                <button type="button" data-mode="demo" class="mode-btn px-4 py-2 rounded-xl text-sm font-medium border">Demo scenarios</button>
                <button type="button" data-mode="urls" class="mode-btn px-4 py-2 rounded-xl text-sm font-medium border">Article URLs</button>
                <button type="button" data-mode="manual" class="mode-btn px-4 py-2 rounded-xl text-sm font-medium border">Manual text</button>
            </div>
            <input type="hidden" name="mode" id="mode" value="{{ old('mode', 'demo') }}">

            <div id="panel-demo" class="mode-panel space-y-4">
                <label class="block text-sm font-medium text-slate-700 mb-2">Demo</label>
                <select name="demo_id" class="w-full rounded-xl border-slate-300 border px-4 py-3 bg-white">
                    @forelse ($demos as $demo)
                        <option value="{{ $demo['id'] }}" @selected(old('demo_id', 'same_event') === $demo['id'])>
                            {{ $demo['label'] }}
                        </option>
                    @empty
                        <option value="same_event">Scenario 1: same tech event</option>
                        <option value="unrelated">Scenario 2: unrelated tech news</option>
                        <option value="similar_distribution_different_length">Scenario 3: similar distribution, different length</option>
                    @endforelse
                </select>
            </div>

            <div id="panel-urls" class="mode-panel hidden space-y-4">
                <div>
                    <label class="block text-sm font-medium mb-2">Zoomit article URL</label>
                    <input type="url" name="url_a" value="{{ old('url_a') }}" placeholder="https://www.zoomit.ir/..."
                           class="w-full rounded-xl border border-slate-300 px-4 py-3">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-2">Digiato article URL</label>
                    <input type="url" name="url_b" value="{{ old('url_b') }}" placeholder="https://digiato.com/..."
                           class="w-full rounded-xl border border-slate-300 px-4 py-3">
                </div>
            </div>

            <div id="panel-manual" class="mode-panel hidden space-y-4">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium mb-2">Article A (Zoomit) title / text</label>
                        <input type="text" name="title_a" value="{{ old('title_a') }}" placeholder="Optional title"
                               class="w-full rounded-xl border border-slate-300 px-4 py-3 mb-2">
                        <textarea name="text_a" rows="8" placeholder="Paste full article text"
                                  class="w-full rounded-xl border border-slate-300 px-4 py-3">{{ old('text_a') }}</textarea>
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-2">Article B (Digiato) title / text</label>
                        <input type="text" name="title_b" value="{{ old('title_b') }}" placeholder="Optional title"
                               class="w-full rounded-xl border border-slate-300 px-4 py-3 mb-2">
                        <textarea name="text_b" rows="8" placeholder="Paste full article text"
                                  class="w-full rounded-xl border border-slate-300 px-4 py-3">{{ old('text_b') }}</textarea>
                    </div>
                </div>
            </div>
        </section>

        <section class="rounded-3xl bg-white/90 border border-slate-200 shadow-sm p-6 sm:p-8">
            <h2 class="text-xl font-bold mb-4">Preprocessing controls</h2>
            <div class="flex flex-col sm:flex-row gap-4 sm:gap-8">
                <label class="inline-flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="remove_stopwords" value="1" class="w-5 h-5 rounded border-slate-300 text-moss"
                           @checked(old('remove_stopwords', true))>
                    <span>Remove stop words</span>
                </label>
                <label class="inline-flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="stemming" value="1" class="w-5 h-5 rounded border-slate-300 text-moss"
                           @checked(old('stemming', false))>
                    <span>Stemming</span>
                </label>
            </div>
            <div class="mt-6">
                <button type="submit"
                        class="inline-flex items-center justify-center rounded-2xl bg-moss text-white px-6 py-3 font-semibold hover:bg-teal-800 transition">
                    Compare
                </button>
            </div>
        </section>
    </form>

    @if ($result)
        @php
            $metrics = $result['metrics'] ?? [];
            $articles = $result['articles'] ?? [];
            $prep = $result['preprocessing'] ?? [];
            $bow = $result['bag_of_words'] ?? [];
            $calc = $metrics['calculation'] ?? [];
            $comparable = $metrics['comparable'] ?? [];
            $cosinePct = $metrics['cosine_similarity_percent'] ?? (($metrics['cosine_similarity'] ?? 0) * 100);
            $euclidSimPct = $metrics['euclidean_similarity_percent'] ?? (($metrics['euclidean_similarity'] ?? 0) * 100);
            $maxFreq = collect($bow['comparison_table'] ?? [])->max(fn ($row) => max($row['freq_a'], $row['freq_b'])) ?: 1;
            $vectorTable = $bow['vector_table'] ?? [];
        @endphp

        <section class="mt-8 space-y-6">
            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <h2 class="text-xl font-bold mb-6">Comparison results</h2>

                <div class="grid md:grid-cols-2 gap-4 mb-8">
                    <div class="rounded-2xl bg-slate-50 p-5">
                        <p class="text-xs text-slate-500 mb-1">Article A · {{ $articles['a']['source'] ?? '' }}</p>
                        <h3 class="font-bold text-lg mb-2" dir="auto">{{ $articles['a']['title'] ?? '—' }}</h3>
                        <p class="text-sm text-slate-600">
                            Original words: {{ $prep['a']['original_word_count'] ?? 0 }} ·
                            Processed: {{ $prep['a']['processed_word_count'] ?? 0 }} ·
                            Stop words removed: {{ $prep['a']['removed_stopword_count'] ?? 0 }}
                        </p>
                    </div>
                    <div class="rounded-2xl bg-slate-50 p-5">
                        <p class="text-xs text-slate-500 mb-1">Article B · {{ $articles['b']['source'] ?? '' }}</p>
                        <h3 class="font-bold text-lg mb-2" dir="auto">{{ $articles['b']['title'] ?? '—' }}</h3>
                        <p class="text-sm text-slate-600">
                            Original words: {{ $prep['b']['original_word_count'] ?? 0 }} ·
                            Processed: {{ $prep['b']['processed_word_count'] ?? 0 }} ·
                            Stop words removed: {{ $prep['b']['removed_stopword_count'] ?? 0 }}
                        </p>
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                    <div class="rounded-2xl border border-teal-100 bg-teal-50/60 p-5">
                        <p class="text-sm text-slate-600 mb-1">Cosine similarity</p>
                        <p class="text-3xl font-bold text-moss">{{ number_format($metrics['cosine_similarity'] ?? 0, 4) }}</p>
                        <p class="text-sm mt-1">{{ number_format($cosinePct, 2) }}%</p>
                        <div class="metric-bar mt-3"><span style="width: {{ min(100, $cosinePct) }}%"></span></div>
                    </div>
                    <div class="rounded-2xl border border-slate-200 p-5">
                        <p class="text-sm text-slate-600 mb-1">Cosine distance</p>
                        <p class="text-3xl font-bold">{{ number_format($metrics['cosine_distance'] ?? 0, 4) }}</p>
                    </div>
                    <div class="rounded-2xl border border-orange-100 bg-orange-50/50 p-5">
                        <p class="text-sm text-slate-600 mb-1">Euclidean distance</p>
                        <p class="text-3xl font-bold text-ember">{{ number_format($metrics['euclidean_distance'] ?? 0, 4) }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 p-5">
                        <p class="text-sm text-slate-600 mb-1">Vocabulary size</p>
                        <p class="text-3xl font-bold">{{ $bow['vocabulary_size'] ?? 0 }}</p>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-5 mb-6">
                    <h3 class="font-bold text-lg mb-4">Comparable scales</h3>
                    <div class="grid md:grid-cols-2 gap-5">
                        <div class="rounded-2xl bg-white border border-slate-200 p-4">
                            <p class="text-sm font-semibold mb-3">Similarity</p>
                            <div class="space-y-4">
                                <div>
                                    <div class="flex justify-between text-sm mb-1">
                                        <span>Cosine</span>
                                        <span class="font-mono">{{ number_format($metrics['cosine_similarity'] ?? 0, 4) }}</span>
                                    </div>
                                    <div class="metric-bar"><span style="width: {{ min(100, $cosinePct) }}%"></span></div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-sm mb-1">
                                        <span>Euclidean <span class="text-slate-400">1/(1+d)</span></span>
                                        <span class="font-mono">{{ number_format($metrics['euclidean_similarity'] ?? 0, 4) }}</span>
                                    </div>
                                    <div class="metric-bar ember"><span style="width: {{ min(100, $euclidSimPct) }}%"></span></div>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-2xl bg-white border border-slate-200 p-4">
                            <p class="text-sm font-semibold mb-3">Distance</p>
                            <div class="space-y-4">
                                <div>
                                    <div class="flex justify-between text-sm mb-1">
                                        <span>Cosine</span>
                                        <span class="font-mono">{{ number_format($metrics['cosine_distance'] ?? 0, 4) }}</span>
                                    </div>
                                    <div class="metric-bar"><span style="width: {{ min(100, ($metrics['cosine_distance'] ?? 0) * 100) }}%"></span></div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-sm mb-1">
                                        <span>Relative Euclidean <span class="text-slate-400">d/(‖A‖+‖B‖)</span></span>
                                        <span class="font-mono">{{ number_format($metrics['relative_euclidean_distance'] ?? 0, 4) }}</span>
                                    </div>
                                    <div class="metric-bar ember"><span style="width: {{ min(100, ($metrics['relative_euclidean_distance'] ?? 0) * 100) }}%"></span></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @if (!empty($articles['demo']))
                    <div class="rounded-2xl border border-teal-200 bg-teal-50/40 p-5 mb-2">
                        <p class="font-semibold">{{ $articles['demo']['label'] ?? '' }}</p>
                    </div>
                @endif
            </div>

            <details class="panel rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8" {{ old('show_math') ? 'open' : '' }}>
                <summary class="flex items-center justify-between gap-4">
                    <h3 class="font-bold text-lg">Vectors &amp; calculation</h3>
                    <span class="text-sm text-moss font-medium shrink-0">Show / hide</span>
                </summary>

                <div class="mt-6 space-y-6">
                    <div class="rounded-2xl bg-slate-50 border border-slate-200 p-5">
                        <p class="font-semibold mb-3">Step-by-step calculation</p>
                        <div class="grid sm:grid-cols-2 gap-3 text-sm font-mono mb-4">
                            <div>dot(A,B) = {{ $calc['components']['dot_product'] ?? '—' }}</div>
                            <div>‖A‖ = {{ $calc['components']['norm_a'] ?? '—' }}</div>
                            <div>‖B‖ = {{ $calc['components']['norm_b'] ?? '—' }}</div>
                            <div>Σ(Aᵢ−Bᵢ)² = {{ $calc['components']['squared_diff_sum'] ?? '—' }}</div>
                            <div>dimensions = {{ $calc['components']['dimension'] ?? '—' }}</div>
                        </div>
                        <ul class="space-y-2 text-sm leading-7">
                            <li><span class="font-medium">Cosine similarity:</span> <code class="font-mono text-xs sm:text-sm">{{ $calc['steps']['cosine_similarity'] ?? '' }}</code></li>
                            <li><span class="font-medium">Cosine distance:</span> <code class="font-mono text-xs sm:text-sm">{{ $calc['steps']['cosine_distance'] ?? '' }}</code></li>
                            <li><span class="font-medium">Euclidean (raw):</span> <code class="font-mono text-xs sm:text-sm">{{ $calc['steps']['euclidean_distance'] ?? '' }}</code></li>
                            <li><span class="font-medium">Relative Euclidean:</span> <code class="font-mono text-xs sm:text-sm">{{ $calc['steps']['relative_euclidean_distance'] ?? '' }}</code></li>
                            <li><span class="font-medium">Euclidean similarity:</span> <code class="font-mono text-xs sm:text-sm">{{ $calc['steps']['euclidean_similarity'] ?? '' }}</code></li>
                        </ul>
                    </div>

                    <div>
                        <p class="font-semibold mb-2">Largest per-dimension contributions to Euclidean</p>
                        <div class="overflow-x-auto rounded-xl border border-slate-200">
                            <table class="min-w-full text-sm">
                                <thead class="bg-slate-50 text-left">
                                <tr>
                                    <th class="px-3 py-2">Term</th>
                                    <th class="px-3 py-2">A</th>
                                    <th class="px-3 py-2">B</th>
                                    <th class="px-3 py-2">A−B</th>
                                    <th class="px-3 py-2">(A−B)²</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach ($calc['top_dimension_diffs'] ?? [] as $row)
                                    <tr class="border-t border-slate-100">
                                        <td class="px-3 py-2" dir="auto">{{ $row['term'] ?? ('#' . ($row['index'] ?? '')) }}</td>
                                        <td class="px-3 py-2 font-mono">{{ $row['a'] }}</td>
                                        <td class="px-3 py-2 font-mono">{{ $row['b'] }}</td>
                                        <td class="px-3 py-2 font-mono">{{ $row['diff'] }}</td>
                                        <td class="px-3 py-2 font-mono">{{ $row['squared_diff'] }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <p class="font-semibold mb-2">BoW vectors</p>
                        <div class="vector-scroll overflow-x-auto rounded-xl border border-slate-200">
                            <table class="min-w-full text-sm">
                                <thead class="bg-slate-50 text-left sticky top-0">
                                <tr>
                                    <th class="px-3 py-2">#</th>
                                    <th class="px-3 py-2">Term</th>
                                    <th class="px-3 py-2">A</th>
                                    <th class="px-3 py-2">B</th>
                                    <th class="px-3 py-2">A−B</th>
                                    <th class="px-3 py-2">(A−B)²</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse ($vectorTable as $row)
                                    <tr class="border-t border-slate-100 {{ ($row['a'] || $row['b']) ? '' : 'text-slate-300' }}">
                                        <td class="px-3 py-1.5 font-mono text-xs">{{ $row['index'] }}</td>
                                        <td class="px-3 py-1.5" dir="auto">{{ $row['term'] }}</td>
                                        <td class="px-3 py-1.5 font-mono">{{ $row['a'] }}</td>
                                        <td class="px-3 py-1.5 font-mono">{{ $row['b'] }}</td>
                                        <td class="px-3 py-1.5 font-mono">{{ $row['diff'] }}</td>
                                        <td class="px-3 py-1.5 font-mono">{{ $row['squared_diff'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="px-3 py-4 text-slate-500">No vector table available.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        <details class="mt-4">
                            <summary class="text-sm text-moss cursor-pointer font-medium">Show raw vector arrays</summary>
                            <div class="mt-2 grid md:grid-cols-2 gap-3">
                                <pre class="text-xs font-mono bg-slate-900 text-slate-100 rounded-xl p-3 overflow-x-auto">A = [{{ implode(', ', $bow['vector_a'] ?? []) }}]</pre>
                                <pre class="text-xs font-mono bg-slate-900 text-slate-100 rounded-xl p-3 overflow-x-auto">B = [{{ implode(', ', $bow['vector_b'] ?? []) }}]</pre>
                            </div>
                        </details>
                    </div>
                </div>
            </details>

            <div class="grid lg:grid-cols-2 gap-6">
                <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6">
                    <h3 class="font-bold text-lg mb-3">Shared words</h3>
                    <div class="flex flex-wrap gap-2">
                        @forelse (array_slice($bow['shared_words'] ?? [], 0, 40) as $word)
                            <span class="px-3 py-1 rounded-lg bg-teal-50 text-teal-900 text-sm" dir="auto">{{ $word }}</span>
                        @empty
                            <span class="text-slate-500 text-sm">No shared words.</span>
                        @endforelse
                    </div>
                </div>
                <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 space-y-4">
                    <div>
                        <h3 class="font-bold text-lg mb-3">Unique to A</h3>
                        <div class="flex flex-wrap gap-2">
                            @foreach (array_slice($bow['unique_to_a'] ?? [], 0, 20) as $word)
                                <span class="px-3 py-1 rounded-lg bg-slate-100 text-sm" dir="auto">{{ $word }}</span>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <h3 class="font-bold text-lg mb-3">Unique to B</h3>
                        <div class="flex flex-wrap gap-2">
                            @foreach (array_slice($bow['unique_to_b'] ?? [], 0, 20) as $word)
                                <span class="px-3 py-1 rounded-lg bg-orange-50 text-sm" dir="auto">{{ $word }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <div class="flex items-center justify-between gap-4 mb-4">
                    <h3 class="font-bold text-lg">Top-term frequency comparison</h3>
                    <div class="text-xs text-slate-500 flex gap-3">
                        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-moss"></span> A</span>
                        <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-ember"></span> B</span>
                    </div>
                </div>
                <div class="space-y-4">
                    @foreach ($bow['comparison_table'] ?? [] as $row)
                        <div>
                            <div class="chart-row mb-1">
                                <div class="text-sm truncate" dir="auto" title="{{ $row['term'] }}">{{ $row['term'] }}</div>
                                <div class="chart-track"><div class="chart-fill-a" style="width: {{ ($row['freq_a'] / $maxFreq) * 100 }}%"></div></div>
                                <div class="text-xs text-right text-slate-500">{{ $row['freq_a'] }}</div>
                            </div>
                            <div class="chart-row">
                                <div></div>
                                <div class="chart-track"><div class="chart-fill-b" style="width: {{ ($row['freq_b'] / $maxFreq) * 100 }}%"></div></div>
                                <div class="text-xs text-right text-slate-500">{{ $row['freq_b'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <h3 class="font-bold text-lg mb-4">Token previews</h3>
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <p class="font-medium mb-2">A</p>
                        <p class="text-sm leading-7 text-slate-600 break-words" dir="auto">
                            {{ implode(' · ', array_slice($prep['a']['token_preview'] ?? [], 0, 40)) }}
                        </p>
                    </div>
                    <div>
                        <p class="font-medium mb-2">B</p>
                        <p class="text-sm leading-7 text-slate-600 break-words" dir="auto">
                            {{ implode(' · ', array_slice($prep['b']['token_preview'] ?? [], 0, 40)) }}
                        </p>
                    </div>
                </div>
            </div>
        </section>
    @endif
</div>

<script>
    const modeInput = document.getElementById('mode');
    const panels = {
        demo: document.getElementById('panel-demo'),
        urls: document.getElementById('panel-urls'),
        manual: document.getElementById('panel-manual'),
    };

    function setMode(mode) {
        modeInput.value = mode;
        Object.keys(panels).forEach((key) => {
            panels[key].classList.toggle('hidden', key !== mode);
        });
        document.querySelectorAll('.mode-btn').forEach((btn) => {
            const active = btn.dataset.mode === mode;
            btn.classList.toggle('bg-moss', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('border-moss', active);
            btn.classList.toggle('bg-white', !active);
            btn.classList.toggle('text-slate-700', !active);
            btn.classList.toggle('border-slate-300', !active);
        });
    }

    document.querySelectorAll('.mode-btn').forEach((btn) => {
        btn.addEventListener('click', () => setMode(btn.dataset.mode));
    });

    setMode(modeInput.value || 'demo');

    const jobPanel = document.getElementById('job-status');
    const jobTitle = document.getElementById('job-status-title');
    const jobMessage = document.getElementById('job-status-message');
    const jobBadge = document.getElementById('job-status-badge');
    const jobBar = document.getElementById('job-progress-bar');
    const jobMeta = document.getElementById('job-status-meta');
    const crawlForm = document.getElementById('crawl-form');
    const matchForm = document.getElementById('match-form');
    const crawlSubmit = document.getElementById('crawl-submit');
    const matchSubmit = document.getElementById('match-submit');
    let pollTimer = null;

    function setJobBusy(busy) {
        @if ($apiOnline)
        if (crawlSubmit) crawlSubmit.disabled = busy;
        if (matchSubmit) {
            const zoomit = {{ (int) ($counts['zoomit'] ?? 0) }};
            const digiato = {{ (int) ($counts['digiato'] ?? 0) }};
            matchSubmit.disabled = busy || zoomit < 1 || digiato < 1;
        }
        @endif
    }

    function paintJob(job) {
        jobPanel.classList.remove('hidden', 'border-rose-200', 'bg-rose-50', 'border-teal-200', 'bg-teal-50', 'border-slate-200', 'bg-slate-50');
        const status = job.status || 'queued';
        jobBadge.textContent = status;
        jobMessage.textContent = job.message || job.error || 'Working…';
        jobBar.style.width = `${Math.round((job.progress || 0) * 100)}%`;
        jobMeta.textContent = job.job_id || job.id
            ? `Job ${job.job_id || job.id}`
            : '';

        if (status === 'failed') {
            jobPanel.classList.add('border-rose-200', 'bg-rose-50');
            jobTitle.textContent = 'Job failed';
            jobBadge.className = 'text-xs font-semibold uppercase tracking-wide px-2.5 py-1 rounded-lg bg-rose-100 text-rose-700';
        } else if (status === 'completed') {
            jobPanel.classList.add('border-teal-200', 'bg-teal-50');
            jobTitle.textContent = job.kind === 'match' ? 'Matching finished' : 'Crawl finished';
            jobBadge.className = 'text-xs font-semibold uppercase tracking-wide px-2.5 py-1 rounded-lg bg-teal-100 text-teal-800';
            const result = job.result || {};
            if (job.kind === 'crawl' || result.fetched_ok !== undefined) {
                jobMessage.textContent =
                    `Discovered Zoomit ${result.discovered_zoomit ?? 0} / Digiato ${result.discovered_digiato ?? 0} · ` +
                    `fetched ${result.fetched_ok ?? 0} · failed ${result.fetched_failed ?? 0} · ` +
                    `skipped existing ${result.skipped_existing ?? 0}`;
            } else {
                jobMessage.textContent = result.message || job.message || 'Done.';
            }
        } else {
            jobPanel.classList.add('border-slate-200', 'bg-slate-50');
            jobTitle.textContent = job.kind === 'match' ? 'Matching in progress' : 'Crawl in progress';
            jobBadge.className = 'text-xs font-semibold uppercase tracking-wide px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600';
        }
    }

    async function pollJob(jobId) {
        const response = await fetch(`{{ url('/jobs') }}/${jobId}`, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (!response.ok) {
            const err = await response.json().catch(() => ({}));
            throw new Error(err.message || `Status poll failed (${response.status})`);
        }
        return response.json();
    }

    function startPolling(jobId, kind) {
        if (pollTimer) clearInterval(pollTimer);
        setJobBusy(true);
        paintJob({ id: jobId, kind, status: 'queued', message: 'Job accepted by Python API…', progress: 0 });

        const tick = async () => {
            try {
                const job = await pollJob(jobId);
                job.kind = job.kind || kind;
                paintJob(job);
                if (job.done || job.status === 'completed' || job.status === 'failed') {
                    clearInterval(pollTimer);
                    pollTimer = null;
                    setJobBusy(false);
                    if (job.status === 'completed') {
                        // Refresh inventory / matches from the server.
                        setTimeout(() => window.location.reload(), 700);
                    }
                }
            } catch (error) {
                clearInterval(pollTimer);
                pollTimer = null;
                setJobBusy(false);
                paintJob({
                    kind,
                    status: 'failed',
                    message: error.message || 'Polling failed',
                    progress: 0,
                });
            }
        };

        tick();
        pollTimer = setInterval(tick, 1500);
    }

    async function submitJobForm(form, kind) {
        const submitBtn = form.querySelector('[type="submit"]');
        const originalLabel = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) submitBtn.textContent = 'Starting…';
        setJobBusy(true);

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(data.message || `Could not start ${kind}`);
            }
            if (!data.job_id) {
                throw new Error('Python API did not return a job_id');
            }
            startPolling(data.job_id, data.kind || kind);
        } catch (error) {
            setJobBusy(false);
            paintJob({
                kind,
                status: 'failed',
                message: error.message || `Failed to start ${kind}`,
                progress: 0,
            });
        } finally {
            if (submitBtn) submitBtn.textContent = originalLabel;
        }
    }

    if (crawlForm) {
        crawlForm.addEventListener('submit', (event) => {
            event.preventDefault();
            submitJobForm(crawlForm, 'crawl');
        });
    }
    if (matchForm) {
        matchForm.addEventListener('submit', (event) => {
            event.preventDefault();
            submitJobForm(matchForm, 'match');
        });
    }
</script>
</body>
</html>
