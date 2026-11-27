"""FastAPI application entrypoint."""

from __future__ import annotations

from fastapi import FastAPI, HTTPException, Query
from fastapi.middleware.cors import CORSMiddleware

from app.compare import compare_articles
from app.demo_articles import list_demos
from app.extraction import ExtractionError
from app.jobs import JobRunner
from app.models import (
    CompareRequest,
    CrawlRequest,
    HealthResponse,
    MatchRequest,
)
from app.storage import ArticleStore

app = FastAPI(
    title="Persian News Similarity API",
    description=(
        "Bag-of-Words comparison of Persian technology news using "
        "cosine similarity/distance and Euclidean distance. "
        "Crawl/match run as background jobs; poll GET /jobs/{id}."
    ),
    version="1.2.0",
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
