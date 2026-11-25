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
    options: CompareOptions = Field(default_factory=CompareOptions)
    demo_id: str | None = None

    @model_validator(mode="after")
    def require_articles_or_demo(self) -> "CompareRequest":
        if self.demo_id:
            return self
        if self.article_a is None or self.article_b is None:
            raise ValueError("article_a and article_b are required unless demo_id is provided.")
        return self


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
    educational_note: str
