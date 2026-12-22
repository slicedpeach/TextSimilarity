@php
    $node = $node ?? [];
    $edge = $edge ?? null;
    $asItem = $asItem ?? false;
    $isLeaf = ($node['type'] ?? '') === 'leaf';
@endphp

@unless ($asItem)
<ul>
@endunless
    <li>
        @if (!empty($edge))
            <span class="dtree-edge">{{ $edge }}</span>
        @endif

        @if ($isLeaf)
            <div class="dtree-leaf">
                <p class="text-[10px] uppercase tracking-wide text-slate-500 mb-1">Leaf</p>
                <p class="font-bold text-lg leading-none">{{ $node['prediction'] ?? '—' }}</p>
                <p class="text-xs text-slate-500 mt-2">{{ $node['samples'] ?? 0 }} samples</p>
                <p class="text-[11px] text-slate-400 mt-1">
                    @foreach (($node['class_counts'] ?? []) as $label => $count)
                        {{ $label }}:{{ $count }}@if (! $loop->last) · @endif
                    @endforeach
                </p>
            </div>
        @else
            <div class="dtree-split">
                <p class="text-[10px] uppercase tracking-wide text-amber-700 mb-1">Split</p>
                <p class="font-bold">{{ $node['attribute'] ?? 'attribute' }}</p>
                <p class="text-xs text-slate-600 mt-1">
                    GR {{ number_format($node['gain_ratio'] ?? 0, 4) }}
                </p>
                <p class="text-[11px] text-slate-400 mt-1">{{ $node['samples'] ?? 0 }} samples</p>
            </div>
            <ul>
                @foreach (($node['children'] ?? []) as $value => $child)
                    @include('partials.tree-node', [
                        'node' => $child,
                        'edge' => $value,
                        'asItem' => true,
                    ])
                @endforeach
            </ul>
        @endif
    </li>
@unless ($asItem)
</ul>
@endunless
