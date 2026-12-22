"""FastAPI application entrypoint."""

from __future__ import annotations

from fastapi import FastAPI, HTTPException, Query
from fastapi.middleware.cors import CORSMiddleware

from app.apriori import run_apriori_on_dataset
from app.compare import compare_articles
from app.dataset_loader import dataset_preview, list_datasets
from app.decision_tree import run_decision_tree_on_input
from app.demo_articles import list_demos
from app.extraction import ExtractionError
from app.jobs import JobRunner
from app.models import (
    AprioriRequest,
    CompareRequest,
    CrawlRequest,
    DecisionTreeRequest,
    HealthResponse,
    MatchRequest,
)
from app.tree_dataset import dataset_preview as tree_dataset_preview
from app.tree_dataset import list_tree_datasets
from app.storage import ArticleStore

app = FastAPI(
    title="Data Mining Lab API",
    description=(
        "Document similarity (Bag-of-Words, cosine/Euclidean), "
        "Apriori frequent itemsets / association rule mining, and "
        "Gain Ratio decision trees on categorical data. "
        "Crawl/match run as background jobs; poll GET /jobs/{id}."
    ),
    version="1.4.0",
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

_runner: JobRunner | None = None


def get_store() -> ArticleStore:
    return ArticleStore()


def get_runner() -> JobRunner:
    global _runner
    if _runner is None:
        _runner = JobRunner(get_store())
    return _runner


@app.get("/health", response_model=HealthResponse)
def health() -> HealthResponse:
    return HealthResponse(status="ok", service="persian-news-similarity")


@app.get("/demos")
def demos() -> dict:
    return {"demos": list_demos()}


@app.post("/compare")
def compare(request: CompareRequest) -> dict:
    try:
        return compare_articles(request, store=get_store())
    except KeyError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc
    except ExtractionError as exc:
        raise HTTPException(
            status_code=422,
            detail={
                "message": str(exc),
                "fallback": "manual_text",
            },
        ) from exc
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc


@app.post("/crawl")
def crawl(request: CrawlRequest) -> dict:
    """Start a crawl job and return immediately with a pollable job_id."""
    return get_runner().start_crawl(request)


@app.post("/match")
def match(request: MatchRequest) -> dict:
    """Start a match job and return immediately with a pollable job_id."""
    return get_runner().start_match(request)


@app.get("/jobs/{job_id}")
def job_status(job_id: str) -> dict:
    job = get_runner().get_job(job_id)
    if job is None:
        raise HTTPException(status_code=404, detail=f"Job {job_id} not found.")
    return job


@app.get("/articles")
def articles(
    source: str | None = Query(default=None, pattern="^(zoomit|digiato)$"),
    limit: int = Query(default=50, ge=1, le=200),
) -> dict:
    store = get_store()
    rows = store.list_articles(source=source, limit=limit)
    return {
        "counts": store.counts(),
        "latest_crawl": store.latest_crawl_run(),
        "articles": [row.to_summary() for row in rows],
    }


@app.get("/matches")
def matches(limit: int = Query(default=50, ge=1, le=200)) -> dict:
    store = get_store()
    return {
        "counts": store.counts(),
        "matches": store.list_matches(limit=limit),
    }


@app.get("/apriori/datasets")
def apriori_datasets() -> dict:
    return {"datasets": list_datasets()}


@app.get("/apriori/dataset")
def apriori_dataset(
    dataset_id: str = Query(default="groceries"),
    max_transactions: int | None = Query(default=None, ge=50, le=20000),
) -> dict:
    try:
        return dataset_preview(dataset_id, max_transactions=max_transactions)
    except KeyError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc
    except FileNotFoundError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc


@app.post("/apriori/run")
def apriori_run(request: AprioriRequest) -> dict:
    try:
        return run_apriori_on_dataset(
            dataset_id=request.dataset_id,
            min_support=request.min_support,
            min_confidence=request.min_confidence,
            max_length=request.max_length,
            max_transactions=request.max_transactions,
        )
    except KeyError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc
    except FileNotFoundError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc


@app.get("/tree/datasets")
def tree_datasets() -> dict:
    return {"datasets": list_tree_datasets()}


@app.get("/tree/dataset")
def tree_dataset(dataset_id: str = Query(default="student_result")) -> dict:
    try:
        return tree_dataset_preview(dataset_id)
    except KeyError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc
    except FileNotFoundError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc


@app.post("/tree/run")
def tree_run(request: DecisionTreeRequest) -> dict:
    try:
        return run_decision_tree_on_input(
            dataset_id=request.dataset_id,
            csv_text=request.csv_text,
            target=request.target,
            max_depth=request.max_depth,
        )
    except KeyError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc
    except FileNotFoundError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc
