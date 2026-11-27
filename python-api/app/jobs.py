"""Background job runner for crawl/match with SQLite-backed status polling."""

from __future__ import annotations

import json
import threading
import traceback
import uuid
from typing import Any, Callable

from app.crawler import crawl_listings
from app.matching import find_cross_site_matches
from app.models import CompareOptions, CrawlRequest, MatchRequest
from app.storage import ArticleStore, utc_now


class JobStore:
    def __init__(self, store: ArticleStore | None = None) -> None:
        self.store = store or ArticleStore()
        self._ensure_schema()

    def _ensure_schema(self) -> None:
        with self.store._connect() as conn:
            conn.execute(
                """
                CREATE TABLE IF NOT EXISTS jobs (
                    id TEXT PRIMARY KEY,
                    kind TEXT NOT NULL,
                    status TEXT NOT NULL,
                    message TEXT,
                    progress REAL NOT NULL DEFAULT 0,
                    params_json TEXT,
                    result_json TEXT,
                    error TEXT,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL,
                    finished_at TEXT
                )
                """
            )

    def create(self, kind: str, params: dict[str, Any]) -> str:
        job_id = uuid.uuid4().hex
        now = utc_now()
        with self.store._connect() as conn:
            conn.execute(
                """
                INSERT INTO jobs
                (id, kind, status, message, progress, params_json, created_at, updated_at)
                VALUES (?, ?, 'queued', ?, 0, ?, ?, ?)
                """,
                (
                    job_id,
                    kind,
                    f"{kind} queued",
                    json.dumps(params, ensure_ascii=False),
                    now,
                    now,
                ),
            )
        return job_id

    def update(
        self,
        job_id: str,
        *,
        status: str | None = None,
        message: str | None = None,
        progress: float | None = None,
        result: dict[str, Any] | None = None,
        error: str | None = None,
        finished: bool = False,
    ) -> None:
        fields: list[str] = ["updated_at = ?"]
        values: list[Any] = [utc_now()]
        if status is not None:
            fields.append("status = ?")
            values.append(status)
        if message is not None:
            fields.append("message = ?")
            values.append(message)
        if progress is not None:
            fields.append("progress = ?")
            values.append(max(0.0, min(1.0, float(progress))))
        if result is not None:
            fields.append("result_json = ?")
            values.append(json.dumps(result, ensure_ascii=False))
        if error is not None:
            fields.append("error = ?")
            values.append(error)
        if finished:
            fields.append("finished_at = ?")
            values.append(utc_now())
        values.append(job_id)
        with self.store._connect() as conn:
            conn.execute(
                f"UPDATE jobs SET {', '.join(fields)} WHERE id = ?",
                values,
            )

    def get(self, job_id: str) -> dict[str, Any] | None:
        with self.store._connect() as conn:
            row = conn.execute(
                "SELECT * FROM jobs WHERE id = ?", (job_id,)
            ).fetchone()
        if not row:
            return None
        data = dict(row)
        for key in ("params_json", "result_json"):
            raw = data.pop(key)
            name = key.replace("_json", "")
            if raw:
                try:
                    data[name] = json.loads(raw)
                except json.JSONDecodeError:
                    data[name] = None
            else:
                data[name] = None
        data["done"] = data["status"] in {"completed", "failed"}
        return data


class JobRunner:
    """Fire-and-forget crawl/match workers."""

    def __init__(self, store: ArticleStore | None = None) -> None:
        self.store = store or ArticleStore()
        self.jobs = JobStore(self.store)
        self._lock = threading.Lock()

    def start_crawl(self, request: CrawlRequest) -> dict[str, Any]:
        params = request.model_dump()
        job_id = self.jobs.create("crawl", params)

        def work() -> None:
            self.jobs.update(
                job_id,
                status="running",
                message="Discovering article listings…",
                progress=0.02,
            )
            notes: list[str] = []

            def progress(message: str) -> None:
                notes.append(message)
                # Rough progress from note count; capped until completion.
                approx = min(0.95, 0.05 + 0.04 * len(notes))
                self.jobs.update(job_id, message=message, progress=approx)

            try:
                result = crawl_listings(
                    self.store,
                    limit_per_source=request.limit_per_source,
                    delay_seconds=request.delay_seconds,
                    skip_existing=request.skip_existing,
                    progress=progress,
                )
                self.jobs.update(
                    job_id,
                    status="completed",
                    message="Crawl finished",
                    progress=1.0,
                    result=result,
                    finished=True,
                )
            except Exception as exc:  # noqa: BLE001
                self.jobs.update(
                    job_id,
                    status="failed",
                    message="Crawl failed",
                    error=str(exc),
                    result={"traceback": traceback.format_exc()},
                    finished=True,
                )

        self._spawn(work)
        return {
            "job_id": job_id,
            "status": "queued",
            "kind": "crawl",
            "poll_url": f"/jobs/{job_id}",
        }

    def start_match(self, request: MatchRequest) -> dict[str, Any]:
        params = request.model_dump()
        job_id = self.jobs.create("match", params)

        def work() -> None:
            self.jobs.update(
                job_id,
                status="running",
                message="Comparing Zoomit ↔ Digiato articles…",
                progress=0.1,
            )
            try:
                result = find_cross_site_matches(
                    self.store,
                    top_k=request.top_k,
                    min_cosine=request.min_cosine,
                    options=request.options or CompareOptions(),
                )
                self.jobs.update(
                    job_id,
                    status="completed",
                    message=result.get("message", "Matching finished"),
                    progress=1.0,
                    result=result,
                    finished=True,
                )
            except Exception as exc:  # noqa: BLE001
                self.jobs.update(
                    job_id,
                    status="failed",
                    message="Matching failed",
                    error=str(exc),
                    result={"traceback": traceback.format_exc()},
                    finished=True,
                )

        self._spawn(work)
        return {
            "job_id": job_id,
            "status": "queued",
            "kind": "match",
            "poll_url": f"/jobs/{job_id}",
        }

    def get_job(self, job_id: str) -> dict[str, Any] | None:
        return self.jobs.get(job_id)

    def _spawn(self, target: Callable[[], None]) -> None:
        thread = threading.Thread(target=target, daemon=True)
        thread.start()
