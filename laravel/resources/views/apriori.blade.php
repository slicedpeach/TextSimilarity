<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Apriori | Frequent Itemsets &amp; Association Rules</title>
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
                radial-gradient(circle at 10% 12%, rgba(67, 56, 202, 0.10), transparent 40%),
                radial-gradient(circle at 90% 0%, rgba(15, 118, 110, 0.10), transparent 36%),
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
            background: linear-gradient(90deg, #4338ca, #818cf8);
        }
        details.panel > summary {
            cursor: pointer;
            list-style: none;
        }
        details.panel > summary::-webkit-details-marker { display: none; }
        .table-scroll { max-height: 22rem; overflow: auto; }
    </style>
</head>
<body class="font-sans text-ink min-h-screen">
<div class="max-w-6xl mx-auto px-4 py-8 sm:py-12">
    <nav class="mb-6 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('compare.index') }}"
           class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 text-slate-600 hover:border-moss hover:text-moss transition">
            Document Similarity
        </a>
        <a href="{{ route('apriori.index') }}"
           class="rounded-xl border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-indigo-800 font-medium">
            Apriori Mining
        </a>
        <a href="{{ route('tree.index') }}"
           class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 text-slate-600 hover:border-amber-300 hover:text-amber-800 transition">
            Decision Tree
        </a>
    </nav>

    <header class="mb-10">
        <p class="text-indigo-700 text-sm font-semibold mb-2">Data Mining · Association Rules</p>
        <h1 class="text-3xl sm:text-4xl font-bold tracking-tight mb-3">
            Apriori Algorithm
        </h1>
        <p class="text-slate-600 max-w-3xl leading-7">
            Frequent itemset discovery and association rule mining on a public categorical
            market-basket dataset, visualized level by level (C<sub>k</sub> → L<sub>k</sub>).
        </p>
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

    <section class="mb-8 rounded-3xl bg-white/90 border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 mb-6">
            <div>
                <h2 class="text-xl font-bold mb-2">Dataset</h2>
                @if ($dataset)
                    <p class="font-semibold text-indigo-900">{{ $dataset['name'] ?? 'Groceries' }}</p>
                    <p class="text-sm text-slate-600 mt-1 leading-6 max-w-2xl">
                        {{ $dataset['description'] ?? '' }}
                    </p>
                    @if (!empty($dataset['source_url']))
                        <a href="{{ $dataset['source_url'] }}" target="_blank" rel="noopener"
                           class="inline-block mt-2 text-sm text-moss hover:underline">
                            Public source on GitHub
                        </a>
                    @endif
                @else
                    <p class="text-slate-500 text-sm">Start the Python API to load the groceries dataset.</p>
                @endif
            </div>
            @if ($dataset)
                <div class="grid grid-cols-3 gap-3 text-center min-w-[16rem]">
                    <div class="rounded-2xl bg-slate-50 px-3 py-3">
                        <p class="text-xs text-slate-500">Baskets</p>
                        <p class="text-xl font-bold">{{ number_format($dataset['transaction_count'] ?? 0) }}</p>
                    </div>
                    <div class="rounded-2xl bg-indigo-50 px-3 py-3">
                        <p class="text-xs text-slate-500">Items</p>
                        <p class="text-xl font-bold text-indigo-800">{{ number_format($dataset['unique_item_count'] ?? 0) }}</p>
                    </div>
                    <div class="rounded-2xl bg-teal-50 px-3 py-3">
                        <p class="text-xs text-slate-500">Avg size</p>
                        <p class="text-xl font-bold text-moss">{{ $dataset['avg_basket_size'] ?? '—' }}</p>
                    </div>
                </div>
            @endif
        </div>

        @if (!empty($dataset['sample_transactions']))
            <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                <p class="font-semibold mb-3 text-sm">Sample transactions</p>
                <div class="space-y-2">
                    @foreach ($dataset['sample_transactions'] as $tx)
                        <div class="flex gap-3 text-sm">
                            <span class="font-mono text-slate-400 shrink-0 w-8">#{{ $tx['index'] }}</span>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($tx['items'] as $item)
                                    <span class="rounded-lg bg-white border border-slate-200 px-2 py-0.5 text-slate-700">{{ $item }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    <section class="mb-8 rounded-3xl bg-white/90 border border-slate-200 shadow-sm p-6 sm:p-8">
        <h2 class="text-xl font-bold mb-4">Run Apriori</h2>
        <form method="POST" action="{{ route('apriori.run') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="dataset_id" value="{{ old('dataset_id', 'groceries') }}">

            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <label class="block text-sm">
                    <span class="text-slate-600">Min support</span>
                    <input type="number" name="min_support" step="0.005" min="0.001" max="1"
                           value="{{ old('min_support', 0.02) }}"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                    <span class="text-xs text-slate-400 mt-1 block">e.g. 0.02 = 2% of baskets</span>
                </label>
                <label class="block text-sm">
                    <span class="text-slate-600">Min confidence</span>
                    <input type="number" name="min_confidence" step="0.05" min="0.05" max="1"
                           value="{{ old('min_confidence', 0.3) }}"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                </label>
                <label class="block text-sm">
                    <span class="text-slate-600">Max itemset size</span>
                    <input type="number" name="max_length" min="1" max="10"
                           value="{{ old('max_length', 4) }}"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                </label>
                <label class="block text-sm">
                    <span class="text-slate-600">Max transactions</span>
                    <input type="number" name="max_transactions" min="50" max="20000"
                           value="{{ old('max_transactions', '') }}"
                           placeholder="all (9835)"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                    <span class="text-xs text-slate-400 mt-1 block">Optional subset for faster runs</span>
                </label>
            </div>

            <button type="submit"
                    class="inline-flex items-center justify-center rounded-2xl bg-indigo-700 text-white px-6 py-2.5 font-semibold hover:bg-indigo-800 transition"
                    @disabled(! $apiOnline)>
                Mine frequent itemsets &amp; rules
            </button>
        </form>
    </section>

    @if ($result)
        @php
            $params = $result['params'] ?? [];
            $summary = $result['summary'] ?? [];
            $levels = $result['levels'] ?? [];
            $rules = $result['rules'] ?? [];
            $frequent = $result['frequent_itemsets'] ?? [];
            $pipeline = $result['pipeline'] ?? [];
            $activeLevel = (int) old('focus_level', $levels[0]['k'] ?? 1);
        @endphp

        <section class="space-y-6 mb-10">
            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <h2 class="text-xl font-bold mb-4">Results overview</h2>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-xs text-slate-500 mb-1">Frequent itemsets</p>
                        <p class="text-2xl font-bold">{{ $summary['frequent_itemset_count'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-xs text-slate-500 mb-1">Association rules</p>
                        <p class="text-2xl font-bold text-indigo-800">{{ $summary['rule_count'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-xs text-slate-500 mb-1">Levels (k)</p>
                        <p class="text-2xl font-bold">{{ $summary['levels_computed'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-xs text-slate-500 mb-1">Min support count</p>
                        <p class="text-2xl font-bold text-moss">{{ $params['min_support_count'] ?? '—' }}</p>
                    </div>
                </div>

                <div class="rounded-2xl bg-slate-50 border border-slate-200 p-5">
                    <p class="font-semibold mb-3">Pipeline</p>
                    <ol class="space-y-2 text-sm text-slate-700">
                        @foreach ($pipeline as $i => $step)
                            <li class="flex gap-3">
                                <span class="font-mono text-indigo-600 shrink-0">{{ $i + 1 }}.</span>
                                <span>{{ $step }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>

            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
                    <h2 class="text-xl font-bold">Step-by-step levels</h2>
                    <div class="flex flex-wrap gap-2" id="level-tabs">
                        @foreach ($levels as $level)
                            <button type="button"
                                    class="level-tab rounded-xl px-3 py-1.5 text-sm border transition
                                        {{ ($level['k'] ?? 0) === $activeLevel
                                            ? 'bg-indigo-700 text-white border-indigo-700'
                                            : 'bg-white text-slate-600 border-slate-200 hover:border-indigo-300' }}"
                                    data-level="{{ $level['k'] }}">
                                k = {{ $level['k'] }}
                                <span class="opacity-70">(L{{ $level['k'] }}={{ $level['frequent_count'] ?? 0 }})</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                @foreach ($levels as $level)
                    @php $k = $level['k'] ?? 0; @endphp
                    <div class="level-panel {{ $k === $activeLevel ? '' : 'hidden' }}" data-level="{{ $k }}">
                        <div class="rounded-2xl border border-indigo-100 bg-indigo-50/40 px-5 py-4 mb-5">
                            <p class="font-semibold mb-1">Level {{ $k }} · C<sub>{{ $k }}</sub> → L<sub>{{ $k }}</sub></p>
                            <p class="text-sm text-slate-700 leading-7">{{ $level['explanation'] ?? '' }}</p>
                            <div class="mt-3 flex flex-wrap gap-4 text-sm">
                                <span>Candidates: <strong>{{ $level['candidate_count'] ?? 0 }}</strong></span>
                                <span>Frequent: <strong class="text-moss">{{ $level['frequent_count'] ?? 0 }}</strong></span>
                                <span>Pruned: <strong class="text-ember">{{ ($level['candidate_count'] ?? 0) - ($level['frequent_count'] ?? 0) }}</strong></span>
                            </div>
                        </div>

                        <div class="grid lg:grid-cols-2 gap-5">
                            <div>
                                <p class="font-semibold mb-2">Frequent itemsets L<sub>{{ $k }}</sub></p>
                                <div class="table-scroll rounded-xl border border-slate-200">
                                    <table class="min-w-full text-sm">
                                        <thead class="bg-slate-50 text-left sticky top-0">
                                        <tr>
                                            <th class="px-3 py-2">Itemset</th>
                                            <th class="px-3 py-2">Count</th>
                                            <th class="px-3 py-2">Support</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse ($level['frequent'] ?? [] as $row)
                                            <tr class="border-t border-slate-100">
                                                <td class="px-3 py-2">
                                                    <div class="flex flex-wrap gap-1">
                                                        @foreach ($row['itemset'] ?? [] as $item)
                                                            <span class="rounded bg-teal-50 text-teal-900 px-1.5 py-0.5 text-xs">{{ $item }}</span>
                                                        @endforeach
                                                    </div>
                                                </td>
                                                <td class="px-3 py-2 font-mono">{{ $row['support_count'] }}</td>
                                                <td class="px-3 py-2 font-mono">{{ number_format($row['support'] ?? 0, 4) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="3" class="px-3 py-4 text-slate-500">No frequent itemsets at this level.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div>
                                <p class="font-semibold mb-2">Pruned / infrequent examples</p>
                                <div class="table-scroll rounded-xl border border-slate-200">
                                    <table class="min-w-full text-sm">
                                        <thead class="bg-slate-50 text-left sticky top-0">
                                        <tr>
                                            <th class="px-3 py-2">Itemset</th>
                                            <th class="px-3 py-2">Count</th>
                                            <th class="px-3 py-2">Support</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse ($level['pruned_examples'] ?? [] as $row)
                                            <tr class="border-t border-slate-100 text-slate-500">
                                                <td class="px-3 py-2">
                                                    <div class="flex flex-wrap gap-1">
                                                        @foreach ($row['itemset'] ?? [] as $item)
                                                            <span class="rounded bg-orange-50 text-orange-900 px-1.5 py-0.5 text-xs">{{ $item }}</span>
                                                        @endforeach
                                                    </div>
                                                </td>
                                                <td class="px-3 py-2 font-mono">{{ $row['support_count'] }}</td>
                                                <td class="px-3 py-2 font-mono">{{ number_format($row['support'] ?? 0, 4) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="3" class="px-3 py-4 text-slate-500">Nothing pruned at this level.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <details class="panel rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8" open>
                <summary class="flex items-center justify-between gap-4">
                    <h2 class="text-xl font-bold">All frequent itemsets</h2>
                    <span class="text-sm text-indigo-700 font-medium shrink-0">Show / hide</span>
                </summary>
                <div class="mt-5 table-scroll rounded-xl border border-slate-200">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left sticky top-0">
                        <tr>
                            <th class="px-3 py-2">Size</th>
                            <th class="px-3 py-2">Itemset</th>
                            <th class="px-3 py-2">Count</th>
                            <th class="px-3 py-2">Support</th>
                            <th class="px-3 py-2 w-40"></th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($frequent as $row)
                            <tr class="border-t border-slate-100">
                                <td class="px-3 py-2 font-mono">{{ $row['size'] }}</td>
                                <td class="px-3 py-2">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($row['itemset'] ?? [] as $item)
                                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">{{ $item }}</span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-3 py-2 font-mono">{{ $row['support_count'] }}</td>
                                <td class="px-3 py-2 font-mono">{{ number_format($row['support'] ?? 0, 4) }}</td>
                                <td class="px-3 py-2">
                                    <div class="metric-bar"><span style="width: {{ min(100, ($row['support'] ?? 0) * 400) }}%"></span></div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </details>

            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <h2 class="text-xl font-bold mb-2">Association rules</h2>
                <p class="text-sm text-slate-600 mb-5 leading-6">
                    Rules satisfy min confidence = {{ number_format($params['min_confidence'] ?? 0, 2) }}.
                    Lift &gt; 1 means the antecedent and consequent appear together more often than independence would predict.
                </p>
                <div class="table-scroll rounded-xl border border-slate-200">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left sticky top-0">
                        <tr>
                            <th class="px-3 py-2">Rule</th>
                            <th class="px-3 py-2">Support</th>
                            <th class="px-3 py-2">Confidence</th>
                            <th class="px-3 py-2">Lift</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($rules as $rule)
                            <tr class="border-t border-slate-100 align-top">
                                <td class="px-3 py-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @foreach ($rule['antecedent'] ?? [] as $item)
                                            <span class="rounded bg-indigo-50 text-indigo-900 px-1.5 py-0.5 text-xs">{{ $item }}</span>
                                        @endforeach
                                        <span class="text-slate-400 font-mono text-xs px-1">⇒</span>
                                        @foreach ($rule['consequent'] ?? [] as $item)
                                            <span class="rounded bg-teal-50 text-teal-900 px-1.5 py-0.5 text-xs">{{ $item }}</span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-3 py-3 font-mono">{{ number_format($rule['support'] ?? 0, 4) }}</td>
                                <td class="px-3 py-3">
                                    <div class="font-mono mb-1">{{ number_format($rule['confidence'] ?? 0, 4) }}</div>
                                    <div class="metric-bar"><span style="width: {{ min(100, ($rule['confidence'] ?? 0) * 100) }}%"></span></div>
                                </td>
                                <td class="px-3 py-3 font-mono {{ ($rule['lift'] ?? 0) >= 1 ? 'text-moss' : 'text-ember' }}">
                                    {{ number_format($rule['lift'] ?? 0, 4) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-3 py-6 text-slate-500">
                                    No rules met the confidence threshold. Try lowering min confidence or min support.
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif
</div>

<script>
    const tabs = document.querySelectorAll('.level-tab');
    const panels = document.querySelectorAll('.level-panel');

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const level = tab.dataset.level;
            tabs.forEach((t) => {
                const active = t.dataset.level === level;
                t.classList.toggle('bg-indigo-700', active);
                t.classList.toggle('text-white', active);
                t.classList.toggle('border-indigo-700', active);
                t.classList.toggle('bg-white', !active);
                t.classList.toggle('text-slate-600', !active);
                t.classList.toggle('border-slate-200', !active);
            });
            panels.forEach((panel) => {
                panel.classList.toggle('hidden', panel.dataset.level !== level);
            });
        });
    });
</script>
</body>
</html>
