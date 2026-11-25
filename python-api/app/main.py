"""FastAPI application entrypoint."""

from __future__ import annotations

from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware

from app.compare import compare_articles
from app.demo_articles import list_demos
from app.extraction import ExtractionError
from app.models import CompareRequest, HealthResponse

app = FastAPI(
    title="Persian News Similarity API",
    description=(
        "Bag-of-Words comparison of Persian technology news using "
        "cosine similarity/distance and Euclidean distance."
    ),
    version="1.0.0",
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


@app.get("/health", response_model=HealthResponse)
def health() -> HealthResponse:
    return HealthResponse(status="ok", service="persian-news-similarity")


@app.get("/demos")
def demos() -> dict:
    return {"demos": list_demos()}


@app.post("/compare")
def compare(request: CompareRequest) -> dict:
    try:
        return compare_articles(request)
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
