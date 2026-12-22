<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Decision Tree | Gain Ratio</title>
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
                radial-gradient(circle at 10% 12%, rgba(180, 83, 9, 0.10), transparent 40%),
                radial-gradient(circle at 90% 0%, rgba(15, 118, 110, 0.10), transparent 36%),
                linear-gradient(180deg, #fffbeb 0%, #eef2ff 100%);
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
            background: linear-gradient(90deg, #b45309, #f59e0b);
        }
        .table-scroll { max-height: 28rem; overflow: auto; }
        .dtree-wrap {
            overflow: auto;
            max-height: min(72vh, 40rem);
            padding: 0.5rem 0.25rem 1rem;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            background: #fff;
        }
        .dtree {
            width: max-content;
            min-width: 100%;
            padding: 0.5rem 0.75rem 0.75rem;
        }
        .dtree ul {
            display: flex;
            justify-content: center;
            padding: 1.55rem 0 0;
            margin: 0;
            position: relative;
        }
        .dtree > ul { padding-top: 0; }
        .dtree li {
            list-style: none;
            text-align: center;
            position: relative;
            padding: 1.55rem 0.7rem 0;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .dtree > ul > li { padding-top: 0; }
        .dtree li::before,
        .dtree li::after {
            content: "";
            position: absolute;
            top: 0;
            right: 50%;
            border-top: 2px solid #94a3b8;
            width: 50%;
            height: 1.55rem;
        }
        .dtree li::after {
            right: auto;
            left: 50%;
            border-left: 2px solid #94a3b8;
        }
        .dtree li:only-child::before,
        .dtree li:only-child::after { display: none; }
        .dtree li:only-child { padding-top: 0; }
        .dtree li:first-child::before,
        .dtree li:last-child::after { border: 0 none; }
        .dtree li:last-child::before {
            border-right: 2px solid #94a3b8;
            border-radius: 0 8px 0 0;
        }
        .dtree li:first-child::after {
            border-radius: 8px 0 0 0;
        }
        .dtree ul ul::before {
            content: "";
            position: absolute;
            top: 0;
            left: 50%;
            border-left: 2px solid #94a3b8;
            width: 0;
            height: 1.55rem;
        }
        .dtree > ul::before { display: none; }
        .dtree-split, .dtree-leaf {
            min-width: 7.2rem;
            border-radius: 1rem;
            padding: 0.65rem 0.75rem;
            text-align: center;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
            position: relative;
            z-index: 1;
            background-clip: padding-box;
        }
        .dtree-split {
            background: #fff7ed;
            border: 1px solid #fdba74;
        }
        .dtree-leaf {
            background: #ecfdf5;
            border: 1px solid #6ee7b7;
        }
        .dtree-edge {
            font-family: "IBM Plex Mono", ui-monospace, monospace;
            font-size: 0.72rem;
            color: #92400e;
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 999px;
            padding: 0.12rem 0.5rem;
            margin: 0 0 0.45rem;
            display: inline-block;
            position: relative;
            z-index: 2;
        }
    </style>
</head>
<body class="font-sans text-ink min-h-screen">
<div class="max-w-7xl mx-auto px-4 py-8 sm:py-12">
    <nav class="mb-6 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('compare.index') }}"
           class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 text-slate-600 hover:border-moss hover:text-moss transition">
            Document Similarity
        </a>
        <a href="{{ route('apriori.index') }}"
           class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 text-slate-600 hover:border-indigo-300 hover:text-indigo-800 transition">
            Apriori Mining
        </a>
        <a href="{{ route('tree.index') }}"
           class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-1.5 text-amber-900 font-medium">
            Decision Tree
        </a>
    </nav>

    <header class="mb-10">
        <p class="text-amber-800 text-sm font-semibold mb-2">Data Mining · Classification</p>
        <h1 class="text-3xl sm:text-4xl font-bold tracking-tight mb-3">
            Decision Tree · Gain Ratio
        </h1>
        <p class="text-slate-600 max-w-3xl leading-7">
            C4.5-style tree for any categorical (or discrete) table.
            Continuous numeric columns are rejected. Each split uses Gain Ratio = Information Gain / Split Info.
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
                <h2 class="text-xl font-bold mb-2">Built-in dataset</h2>
                @if ($dataset)
                    <p class="font-semibold text-amber-900">{{ $dataset['name'] ?? 'Student Result' }}</p>
                    <p class="text-sm text-slate-600 mt-1 leading-6 max-w-2xl">
                        {{ $dataset['description'] ?? '' }}
                    </p>
                @else
                    <p class="text-slate-500 text-sm">Start the Python API to load the default 100-row dataset.</p>
                @endif
            </div>
            @if ($dataset)
                <div class="grid grid-cols-3 gap-3 text-center min-w-[16rem]">
                    <div class="rounded-2xl bg-slate-50 px-3 py-3">
                        <p class="text-xs text-slate-500">Rows</p>
                        <p class="text-xl font-bold">{{ $dataset['row_count'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-2xl bg-amber-50 px-3 py-3">
                        <p class="text-xs text-slate-500">Features</p>
                        <p class="text-xl font-bold text-amber-800">{{ count($dataset['feature_columns'] ?? []) }}</p>
                    </div>
                    <div class="rounded-2xl bg-teal-50 px-3 py-3">
                        <p class="text-xs text-slate-500">Target</p>
                        <p class="text-xl font-bold text-moss">{{ $dataset['target'] ?? 'result' }}</p>
                    </div>
                </div>
            @endif
        </div>

        @php
            $tableRows = $dataset['rows'] ?? $dataset['sample_rows'] ?? [];
        @endphp
        @if (!empty($tableRows))
            <p class="text-sm text-slate-500 mb-2">All {{ count($tableRows) }} rows</p>
            <div class="table-scroll rounded-xl border border-slate-200">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left sticky top-0">
                    <tr>
                        <th class="px-3 py-2">#</th>
                        @foreach ($dataset['columns'] ?? [] as $col)
                            <th class="px-3 py-2">{{ $col }}</th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($tableRows as $i => $row)
                        <tr class="border-t border-slate-100">
                            <td class="px-3 py-2 font-mono text-xs text-slate-400">{{ $i + 1 }}</td>
                            @foreach ($dataset['columns'] ?? [] as $col)
                                <td class="px-3 py-2 font-mono text-xs">{{ $row[$col] ?? '' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="mb-8 rounded-3xl bg-white/90 border border-slate-200 shadow-sm p-6 sm:p-8">
        <h2 class="text-xl font-bold mb-4">Build tree</h2>
        <form method="POST" action="{{ route('tree.run') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            <div class="grid sm:grid-cols-3 gap-4">
                <label class="block text-sm">
                    <span class="text-slate-600">Dataset</span>
                    <select name="source" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                        <option value="student_result" @selected(old('source', 'student_result') === 'student_result')>Student Result — 100 rows (default)</option>
                        <option value="play_tennis" @selected(old('source') === 'play_tennis')>Play Tennis — 14 rows</option>
                        <option value="custom" @selected(old('source') === 'custom')>Custom CSV</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-slate-600">Target column</span>
                    <input type="text" name="target" value="{{ old('target') }}"
                           placeholder="result / last column"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                    <span class="text-xs text-slate-400 mt-1 block">Empty: built-in datasets use their class column; custom CSV uses the last column</span>
                </label>
                <label class="block text-sm">
                    <span class="text-slate-600">Max depth</span>
                    <input type="number" name="max_depth" min="1" max="16"
                           value="{{ old('max_depth', 4) }}"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                </label>
            </div>

            <div class="grid lg:grid-cols-2 gap-4">
                <label class="block text-sm">
                    <span class="text-slate-600">Custom CSV (header required)</span>
                    <textarea name="csv_text" rows="6"
                              placeholder="study,attendance,result&#10;high,good,pass&#10;low,poor,fail"
                              class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white font-mono text-xs">{{ old('csv_text') }}</textarea>
                </label>
                <label class="block text-sm">
                    <span class="text-slate-600">Or upload CSV file</span>
                    <input type="file" name="csv_file" accept=".csv,text/csv"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 bg-white">
                    <p class="text-xs text-slate-500 mt-3 leading-6">
                        Allowed: categorical labels, binary flags, or discrete numbers with few unique values.
                        Rejected: continuous measurements such as 21.5, 33.2, 41.8.
                    </p>
                </label>
            </div>

            <button type="submit"
                    class="inline-flex items-center justify-center rounded-2xl bg-amber-700 text-white px-6 py-2.5 font-semibold hover:bg-amber-800 transition"
                    @disabled(! $apiOnline)>
                Build Gain Ratio tree
            </button>
        </form>
    </section>

    @if ($result)
        @php
            $summary = $result['summary'] ?? [];
            $pipeline = $result['pipeline'] ?? [];
            $scores = $result['root_scores'] ?? [];
            $tree = $result['tree'] ?? [];
            $rules = $result['rules'] ?? [];
        @endphp

        <section class="space-y-6 mb-10">
            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <h2 class="text-xl font-bold mb-4">Results overview</h2>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-xs text-slate-500 mb-1">Root attribute</p>
                        <p class="text-2xl font-bold">{{ $summary['root_attribute'] ?? '—' }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-xs text-slate-500 mb-1">Tree depth</p>
                        <p class="text-2xl font-bold text-amber-800">{{ $summary['tree_depth'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-xs text-slate-500 mb-1">Leaves</p>
                        <p class="text-2xl font-bold">{{ $summary['leaf_count'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 p-4">
                        <p class="text-xs text-slate-500 mb-1">Train accuracy</p>
                        <p class="text-2xl font-bold text-moss">{{ number_format(($summary['train_accuracy'] ?? 0) * 100, 1) }}%</p>
                    </div>
                </div>

                <div class="rounded-2xl bg-slate-50 border border-slate-200 p-5">
                    <p class="font-semibold mb-3">Pipeline</p>
                    <ol class="space-y-2 text-sm text-slate-700">
                        @foreach ($pipeline as $i => $step)
                            <li class="flex gap-3">
                                <span class="font-mono text-amber-700 shrink-0">{{ $i + 1 }}.</span>
                                <span>{{ $step }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>

            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <h2 class="text-xl font-bold mb-2">Gain Ratio at the root</h2>
                <p class="text-sm text-slate-600 mb-5 leading-6">
                    Entropy, Information Gain, Split Info, and Gain Ratio for every attribute before the first split.
                    The highest Gain Ratio becomes the root.
                </p>
                <div class="table-scroll rounded-xl border border-slate-200">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left sticky top-0">
                        <tr>
                            <th class="px-3 py-2">Attribute</th>
                            <th class="px-3 py-2">Info Gain</th>
                            <th class="px-3 py-2">Split Info</th>
                            <th class="px-3 py-2">Gain Ratio</th>
                            <th class="px-3 py-2 w-40"></th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($scores as $row)
                            <tr class="border-t border-slate-100 {{ ($row['attribute'] ?? '') === ($summary['root_attribute'] ?? '') ? 'bg-amber-50' : '' }}">
                                <td class="px-3 py-2 font-medium">{{ $row['attribute'] }}</td>
                                <td class="px-3 py-2 font-mono">{{ number_format($row['info_gain'] ?? 0, 4) }}</td>
                                <td class="px-3 py-2 font-mono">{{ number_format($row['split_info'] ?? 0, 4) }}</td>
                                <td class="px-3 py-2 font-mono">{{ number_format($row['gain_ratio'] ?? 0, 4) }}</td>
                                <td class="px-3 py-2">
                                    <div class="metric-bar"><span style="width: {{ min(100, ($row['gain_ratio'] ?? 0) * 250) }}%"></span></div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <h2 class="text-xl font-bold mb-2">Visual tree</h2>
                <p class="text-sm text-slate-600 mb-6 leading-6">
                    Orange nodes are splits. Green nodes are class leaves. Edge labels are attribute values.
                    Scroll inside the box to see the whole tree.
                </p>
                <div class="dtree-wrap" tabindex="0">
                    <div class="dtree" id="decision-tree">
                        @include('partials.tree-node', ['node' => $tree])
                    </div>
                </div>
            </div>

            <div class="rounded-3xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8">
                <h2 class="text-xl font-bold mb-4">If-then rules</h2>
                <ul class="space-y-2 text-sm font-mono text-slate-700">
                    @foreach ($rules as $rule)
                        <li class="rounded-xl bg-slate-50 border border-slate-200 px-3 py-2">{{ $rule }}</li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
</div>
</body>
</html>
