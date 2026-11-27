"""Cross-site matching: best Digiato article for each Zoomit article via BoW metrics."""

from __future__ import annotations

from typing import Any

from app.models import CompareOptions
from app.preprocessing import PersianPreprocessor
from app.similarity import compute_similarity
from app.storage import ArticleStore, StoredArticle
from app.vectorization import build_bow_vectors


def _pair_metrics(
    article_a: StoredArticle,
    article_b: StoredArticle,
    preprocessor: PersianPreprocessor,
) -> dict[str, float] | None:
    prep_a = preprocessor.process(article_a.text)
    prep_b = preprocessor.process(article_b.text)
    if prep_a.processed_word_count == 0 or prep_b.processed_word_count == 0:
        return None
    bow = build_bow_vectors(prep_a.tokens, prep_b.tokens)
    metrics = compute_similarity(bow.vector_a, bow.vector_b)
    return {
        "cosine_similarity": metrics.cosine_similarity,
        "cosine_distance": metrics.cosine_distance,
        "euclidean_distance": metrics.euclidean_distance,
        "euclidean_similarity": metrics.euclidean_similarity,
        "relative_euclidean_distance": metrics.relative_euclidean_distance,
    }


def find_cross_site_matches(
    store: ArticleStore,
    *,
    top_k: int = 1,
    min_cosine: float = 0.0,
    options: CompareOptions | None = None,
) -> dict[str, Any]:
    """
    For each Zoomit article, rank Digiato candidates by cosine similarity
    and keep the top_k matches above min_cosine.
    """
    options = options or CompareOptions()
    top_k = max(1, min(int(top_k), 5))
    min_cosine = max(0.0, min(float(min_cosine), 1.0))

    zoomit_articles = store.list_articles(source="zoomit", limit=200)
    digiato_articles = store.list_articles(source="digiato", limit=200)

    if not zoomit_articles or not digiato_articles:
        return {
            "matches": [],
            "pairs_evaluated": 0,
            "zoomit_count": len(zoomit_articles),
            "digiato_count": len(digiato_articles),
            "message": (
                "Need at least one Zoomit and one Digiato article in storage. "
                "Run a crawl first."
            ),
            "options": {
                "remove_stopwords": options.remove_stopwords,
                "stemming": options.stemming,
                "top_k": top_k,
                "min_cosine": min_cosine,
            },
        }

    preprocessor = PersianPreprocessor(
        remove_stopwords=options.remove_stopwords,
        stemming=options.stemming,
    )

    match_rows: list[dict[str, Any]] = []
    pairs_evaluated = 0
    detailed: list[dict[str, Any]] = []

    for zoomit in zoomit_articles:
        scored: list[dict[str, Any]] = []
        for digiato in digiato_articles:
            metrics = _pair_metrics(zoomit, digiato, preprocessor)
            pairs_evaluated += 1
            if metrics is None:
                continue
            if metrics["cosine_similarity"] < min_cosine:
                continue
            scored.append(
                {
                    "zoomit_id": zoomit.id,
                    "digiato_id": digiato.id,
                    **metrics,
                    "zoomit_title": zoomit.title,
                    "zoomit_url": zoomit.url,
                    "digiato_title": digiato.title,
                    "digiato_url": digiato.url,
                }
            )

        scored.sort(
            key=lambda row: (
                row["cosine_similarity"],
                -row["euclidean_distance"],
            ),
            reverse=True,
        )
        for rank, row in enumerate(scored[:top_k], start=1):
            row["rank_for_zoomit"] = rank
            match_rows.append(
                {
                    "zoomit_id": row["zoomit_id"],
                    "digiato_id": row["digiato_id"],
                    "cosine_similarity": row["cosine_similarity"],
                    "cosine_distance": row["cosine_distance"],
                    "euclidean_distance": row["euclidean_distance"],
                    "euclidean_similarity": row["euclidean_similarity"],
                    "relative_euclidean_distance": row["relative_euclidean_distance"],
                    "rank_for_zoomit": rank,
                }
            )
            detailed.append(row)

    store.replace_matches(match_rows)
    detailed.sort(key=lambda row: row["cosine_similarity"], reverse=True)

    return {
        "matches": detailed,
        "pairs_evaluated": pairs_evaluated,
        "zoomit_count": len(zoomit_articles),
        "digiato_count": len(digiato_articles),
        "stored_match_count": len(match_rows),
        "options": {
            "remove_stopwords": options.remove_stopwords,
            "stemming": options.stemming,
            "top_k": top_k,
            "min_cosine": min_cosine,
        },
        "message": (
            f"Matched {len(zoomit_articles)} Zoomit articles against "
            f"{len(digiato_articles)} Digiato articles "
            f"({pairs_evaluated} BoW comparisons)."
        ),
    }
