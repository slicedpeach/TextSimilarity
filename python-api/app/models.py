"""Pydantic request/response models for the comparison API."""

from __future__ import annotations

from typing import Any, Literal

from pydantic import BaseModel, Field, model_validator


class ArticleInput(BaseModel):
    url: str | None = None
    text: str | None = None
    title: str | None = None
    source: Literal["zoomit", "digiato", "manual"] | None = None

    @model_validator(mode="after")
    def require_url_or_text(self) -> "ArticleInput":
        has_url = bool(self.url and self.url.strip())
        has_text = bool(self.text and self.text.strip())
        if not has_url and not has_text:
            raise ValueError("Each article must include either url or text.")
        return self


class CompareOptions(BaseModel):
    remove_stopwords: bool = True
    stemming: bool = False


class CompareRequest(BaseModel):
    article_a: ArticleInput | None = None
    article_b: ArticleInput | None = None
    stored_a_id: int | None = None
    stored_b_id: int | None = None
    options: CompareOptions = Field(default_factory=CompareOptions)
    demo_id: str | None = None

    @model_validator(mode="after")
    def require_articles_or_demo(self) -> "CompareRequest":
        if self.demo_id:
            return self
        if self.stored_a_id is not None and self.stored_b_id is not None:
            return self
        if self.article_a is None or self.article_b is None:
            raise ValueError(
                "Provide demo_id, stored article ids, or article_a and article_b."
            )
        return self


class CrawlRequest(BaseModel):
    limit_per_source: int = Field(default=8, ge=1, le=20)
    delay_seconds: float = Field(default=0.75, ge=0.0, le=5.0)
    skip_existing: bool = True


class MatchRequest(BaseModel):
    top_k: int = Field(default=1, ge=1, le=5)
    min_cosine: float = Field(default=0.0, ge=0.0, le=1.0)
    options: CompareOptions = Field(default_factory=CompareOptions)


class AprioriRequest(BaseModel):
    dataset_id: str = "groceries"
    min_support: float = Field(default=0.02, gt=0.0, le=1.0)
    min_confidence: float = Field(default=0.3, gt=0.0, le=1.0)
    max_length: int | None = Field(default=4, ge=1, le=10)
    max_transactions: int | None = Field(default=None, ge=50, le=20000)


class DecisionTreeRequest(BaseModel):
    dataset_id: str | None = "student_result"
    csv_text: str | None = None
    target: str | None = None
    max_depth: int = Field(default=4, ge=1, le=16)


class HealthResponse(BaseModel):
    status: str
    service: str


class CompareResponse(BaseModel):
    articles: dict[str, Any]
    preprocessing: dict[str, Any]
    bag_of_words: dict[str, Any]
    metrics: dict[str, Any]
    pipeline: list[str]
    options: dict[str, Any]
