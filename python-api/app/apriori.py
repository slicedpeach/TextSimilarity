"""Apriori frequent itemset mining and association rule generation."""

from __future__ import annotations

from collections import defaultdict
from itertools import combinations
from typing import Any, Iterable

from app.dataset_loader import dataset_preview, load_transactions


PIPELINE_STEPS = [
    "Load categorical market-basket transactions",
    "Scan database and build candidate 1-itemsets (C1)",
    "Prune by minimum support to obtain frequent 1-itemsets (L1)",
    "Iteratively join L(k−1) → candidates Ck (Apriori join + subset prune)",
    "Count support of each candidate and keep Lk",
    "Stop when no more frequent itemsets are found",
    "Generate association rules and filter by minimum confidence",
    "Rank rules by confidence / lift for presentation",
]


def _fmt_itemset(items: Iterable[str]) -> list[str]:
    return sorted(items)


def _support_count(itemset: frozenset[str], transactions: list[frozenset[str]]) -> int:
    return sum(1 for basket in transactions if itemset.issubset(basket))


def _apriori_gen(prev_frequent: list[frozenset[str]]) -> list[frozenset[str]]:
    """Join step: create k-itemset candidates from frequent (k-1)-itemsets."""
    frequent_set = set(prev_frequent)
    candidates: set[frozenset[str]] = set()
    n = len(prev_frequent)
    for i in range(n):
        for j in range(i + 1, n):
            a = prev_frequent[i]
            b = prev_frequent[j]
            union = a | b
            if len(union) != len(a) + 1:
                continue
            # Subset prune: every (k-1)-subset must be frequent.
            if all(frozenset(subset) in frequent_set for subset in combinations(union, len(a))):
                candidates.add(union)
    return sorted(candidates, key=lambda s: sorted(s))


def run_apriori(
    transactions: list[frozenset[str]],
    *,
    min_support: float,
    min_confidence: float,
    max_length: int | None = None,
) -> dict[str, Any]:
    if not 0 < min_support <= 1:
        raise ValueError("min_support must be in (0, 1].")
    if not 0 < min_confidence <= 1:
        raise ValueError("min_confidence must be in (0, 1].")
    if not transactions:
        raise ValueError("No transactions provided.")

    n_transactions = len(transactions)
    min_count = max(1, int(min_support * n_transactions + 1e-12))

    # --- Level 1 ---
    item_counts: dict[str, int] = defaultdict(int)
    for basket in transactions:
        for item in basket:
            item_counts[item] += 1

    c1 = [
        {
            "itemset": [item],
            "support_count": count,
            "support": round(count / n_transactions, 6),
            "frequent": count >= min_count,
        }
        for item, count in sorted(item_counts.items(), key=lambda kv: (-kv[1], kv[0]))
    ]
    l1_sets = [
        frozenset([row["itemset"][0]])
        for row in c1
        if row["frequent"]
    ]
    levels: list[dict[str, Any]] = [
        {
            "k": 1,
            "explanation": (
                f"Counted every unique item across {n_transactions} baskets. "
                f"Items with support_count ≥ {min_count} "
                f"(min_support={min_support:.4f}) become L1."
            ),
            "candidate_count": len(c1),
            "frequent_count": len(l1_sets),
            "candidates": c1,
            "frequent": [row for row in c1 if row["frequent"]],
            "pruned_examples": [row for row in c1 if not row["frequent"]][:15],
        }
    ]

    support_map: dict[frozenset[str], int] = {
        frozenset(row["itemset"]): row["support_count"] for row in c1
    }
    all_frequent: list[dict[str, Any]] = [
        {
            "itemset": row["itemset"],
            "size": 1,
            "support_count": row["support_count"],
            "support": row["support"],
        }
        for row in c1
        if row["frequent"]
    ]

    prev = l1_sets
    k = 2
    while prev and (max_length is None or k <= max_length):
        candidates = _apriori_gen(prev)
        candidate_rows: list[dict[str, Any]] = []
        frequent_sets: list[frozenset[str]] = []

        for cand in candidates:
            count = _support_count(cand, transactions)
            support = count / n_transactions
            frequent = count >= min_count
            row = {
                "itemset": _fmt_itemset(cand),
                "support_count": count,
                "support": round(support, 6),
                "frequent": frequent,
            }
            candidate_rows.append(row)
            support_map[cand] = count
            if frequent:
                frequent_sets.append(cand)
                all_frequent.append(
                    {
                        "itemset": row["itemset"],
                        "size": k,
                        "support_count": count,
                        "support": row["support"],
                    }
                )

        candidate_rows.sort(key=lambda r: (-r["support_count"], r["itemset"]))
        levels.append(
            {
                "k": k,
                "explanation": (
                    f"Joined frequent {k - 1}-itemsets into {len(candidates)} "
                    f"candidate {k}-itemsets (Ck), applied subset pruning, then "
                    f"counted support. Kept {len(frequent_sets)} itemsets in L{k}."
                ),
                "candidate_count": len(candidate_rows),
                "frequent_count": len(frequent_sets),
                "candidates": candidate_rows,
                "frequent": [row for row in candidate_rows if row["frequent"]],
                "pruned_examples": [row for row in candidate_rows if not row["frequent"]][:15],
            }
        )
        prev = sorted(frequent_sets, key=lambda s: sorted(s))
        k += 1

    rules = _generate_rules(
        all_frequent=all_frequent,
        support_map=support_map,
        n_transactions=n_transactions,
        min_confidence=min_confidence,
    )

    return {
        "params": {
            "min_support": min_support,
            "min_confidence": min_confidence,
            "min_support_count": min_count,
            "max_length": max_length,
            "transaction_count": n_transactions,
        },
        "levels": levels,
        "frequent_itemsets": sorted(
            all_frequent, key=lambda r: (-r["support"], r["size"], r["itemset"])
        ),
        "frequent_itemset_count": len(all_frequent),
        "rules": rules,
        "rule_count": len(rules),
        "summary": {
            "levels_computed": len(levels),
            "max_frequent_size": max((r["size"] for r in all_frequent), default=0),
            "frequent_itemset_count": len(all_frequent),
            "rule_count": len(rules),
        },
    }


def _generate_rules(
    *,
    all_frequent: list[dict[str, Any]],
    support_map: dict[frozenset[str], int],
    n_transactions: int,
    min_confidence: float,
) -> list[dict[str, Any]]:
    rules: list[dict[str, Any]] = []
    frequent_lookup = {
        frozenset(row["itemset"]): row for row in all_frequent if row["size"] >= 2
    }

    for itemset_fs, row in frequent_lookup.items():
        items = list(itemset_fs)
        support_xy = row["support"]
        count_xy = row["support_count"]

        for r in range(1, len(items)):
            for antecedent_t in combinations(items, r):
                antecedent = frozenset(antecedent_t)
                consequent = itemset_fs - antecedent
                if not consequent:
                    continue
                count_x = support_map.get(antecedent)
                if count_x is None:
                    continue
                support_x = count_x / n_transactions
                confidence = count_xy / count_x if count_x else 0.0
                if confidence < min_confidence:
                    continue
                count_y = support_map.get(consequent)
                if count_y is None:
                    # Consequent may be size>1 and not stored if we only map counted sets;
                    # fall back to scanning is unnecessary because all subsets of frequent
                    # itemsets are frequent under Apriori — they should be in support_map.
                    continue
                support_y = count_y / n_transactions
                lift = confidence / support_y if support_y else 0.0
                rules.append(
                    {
                        "antecedent": _fmt_itemset(antecedent),
                        "consequent": _fmt_itemset(consequent),
                        "support": round(support_xy, 6),
                        "support_count": count_xy,
                        "confidence": round(confidence, 6),
                        "lift": round(lift, 6),
                        "antecedent_support": round(support_x, 6),
                        "consequent_support": round(support_y, 6),
                        "rule": (
                            "{"
                            + ", ".join(_fmt_itemset(antecedent))
                            + "} ⇒ {"
                            + ", ".join(_fmt_itemset(consequent))
                            + "}"
                        ),
                    }
                )

    rules.sort(key=lambda r: (-r["confidence"], -r["lift"], -r["support"], r["rule"]))
    return rules


def run_apriori_on_dataset(
    *,
    dataset_id: str = "groceries",
    min_support: float = 0.02,
    min_confidence: float = 0.3,
    max_length: int | None = 4,
    max_transactions: int | None = None,
) -> dict[str, Any]:
    preview = dataset_preview(
        dataset_id,
        sample_size=12,
        max_transactions=max_transactions,
    )
    transactions = load_transactions(dataset_id, max_transactions=max_transactions)
    result = run_apriori(
        transactions,
        min_support=min_support,
        min_confidence=min_confidence,
        max_length=max_length,
    )
    return {
        "dataset": preview,
        "pipeline": PIPELINE_STEPS,
        **result,
    }
