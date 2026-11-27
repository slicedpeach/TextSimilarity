"""SQLite persistence for crawled articles and cross-site matches."""

from __future__ import annotations

import json
import sqlite3
from contextlib import contextmanager
from dataclasses import dataclass
from datetime import datetime, timezone
from pathlib import Path
from typing import Any, Iterator


DEFAULT_DB_PATH = Path(__file__).resolve().parent.parent / "data" / "articles.db"


def utc_now() -> str:
    return datetime.now(timezone.utc).replace(microsecond=0).isoformat()


@dataclass
class StoredArticle:
    id: int
    source: str
    url: str
    title: str
    text: str
    extraction_method: str
    published_at: str | None
    crawled_at: str
    char_count: int

    def to_summary(self) -> dict[str, Any]:
        return {
            "id": self.id,
            "source": self.source,
            "url": self.url,
            "title": self.title,
            "published_at": self.published_at,
            "crawled_at": self.crawled_at,
            "char_count": self.char_count,
            "extraction_method": self.extraction_method,
            "preview": self.text[:220].strip(),
        }

    def to_dict(self) -> dict[str, Any]:
        return {
            **self.to_summary(),
            "text": self.text,
        }


class ArticleStore:
    def __init__(self, db_path: Path | str | None = None) -> None:
        self.db_path = Path(db_path) if db_path else DEFAULT_DB_PATH
        self.db_path.parent.mkdir(parents=True, exist_ok=True)
        self._init_schema()

    @contextmanager
    def _connect(self) -> Iterator[sqlite3.Connection]:
        conn = sqlite3.connect(self.db_path)
        conn.row_factory = sqlite3.Row
        try:
            yield conn
            conn.commit()
        except Exception:
            conn.rollback()
            raise
        finally:
            conn.close()

    def _init_schema(self) -> None:
        with self._connect() as conn:
            conn.executescript(
                """
                CREATE TABLE IF NOT EXISTS articles (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    source TEXT NOT NULL,
                    url TEXT NOT NULL UNIQUE,
                    title TEXT NOT NULL,
                    text TEXT NOT NULL,
                    extraction_method TEXT NOT NULL,
                    published_at TEXT,
                    crawled_at TEXT NOT NULL,
                    char_count INTEGER NOT NULL
                );

                CREATE TABLE IF NOT EXISTS matches (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    zoomit_id INTEGER NOT NULL,
                    digiato_id INTEGER NOT NULL,
                    cosine_similarity REAL NOT NULL,
                    cosine_distance REAL NOT NULL,
                    euclidean_distance REAL NOT NULL,
                    euclidean_similarity REAL NOT NULL,
                    relative_euclidean_distance REAL NOT NULL,
                    rank_for_zoomit INTEGER NOT NULL,
                    computed_at TEXT NOT NULL,
                    FOREIGN KEY(zoomit_id) REFERENCES articles(id),
                    FOREIGN KEY(digiato_id) REFERENCES articles(id)
                );

                CREATE TABLE IF NOT EXISTS crawl_runs (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    started_at TEXT NOT NULL,
                    finished_at TEXT,
                    limit_per_source INTEGER,
                    discovered_zoomit INTEGER DEFAULT 0,
                    discovered_digiato INTEGER DEFAULT 0,
                    fetched_ok INTEGER DEFAULT 0,
                    fetched_failed INTEGER DEFAULT 0,
                    skipped_existing INTEGER DEFAULT 0,
                    notes TEXT
                );
                """
            )

    def upsert_article(
        self,
        *,
        source: str,
        url: str,
        title: str,
        text: str,
        extraction_method: str,
        published_at: str | None = None,
    ) -> tuple[StoredArticle, bool]:
        """Insert or update by URL. Returns (article, created)."""
        now = utc_now()
        char_count = len(text)
        with self._connect() as conn:
            existing = conn.execute(
                "SELECT id FROM articles WHERE url = ?", (url,)
            ).fetchone()
            if existing:
                conn.execute(
                    """
                    UPDATE articles
                    SET source = ?, title = ?, text = ?, extraction_method = ?,
                        published_at = COALESCE(?, published_at),
                        crawled_at = ?, char_count = ?
                    WHERE id = ?
                    """,
                    (
                        source,
                        title,
                        text,
                        extraction_method,
                        published_at,
                        now,
                        char_count,
                        existing["id"],
                    ),
                )
                article_id = int(existing["id"])
                created = False
            else:
                cur = conn.execute(
                    """
                    INSERT INTO articles
                    (source, url, title, text, extraction_method, published_at, crawled_at, char_count)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    """,
                    (
                        source,
                        url,
                        title,
                        text,
                        extraction_method,
                        published_at,
                        now,
                        char_count,
                    ),
                )
                article_id = int(cur.lastrowid)
                created = True

        article = self.get_article(article_id)
        assert article is not None
        return article, created

    def get_article(self, article_id: int) -> StoredArticle | None:
        with self._connect() as conn:
            row = conn.execute(
                "SELECT * FROM articles WHERE id = ?", (article_id,)
            ).fetchone()
        return self._row_to_article(row) if row else None

    def has_url(self, url: str) -> bool:
        with self._connect() as conn:
            row = conn.execute(
                "SELECT 1 FROM articles WHERE url = ?", (url,)
            ).fetchone()
        return row is not None

    def list_articles(
        self,
        source: str | None = None,
        limit: int = 100,
    ) -> list[StoredArticle]:
        query = "SELECT * FROM articles"
        params: list[Any] = []
        if source:
            query += " WHERE source = ?"
            params.append(source)
        query += " ORDER BY crawled_at DESC, id DESC LIMIT ?"
        params.append(limit)
        with self._connect() as conn:
            rows = conn.execute(query, params).fetchall()
        return [self._row_to_article(row) for row in rows]

    def counts(self) -> dict[str, int]:
        with self._connect() as conn:
            total = conn.execute("SELECT COUNT(*) AS c FROM articles").fetchone()["c"]
            zoomit = conn.execute(
                "SELECT COUNT(*) AS c FROM articles WHERE source = 'zoomit'"
            ).fetchone()["c"]
            digiato = conn.execute(
                "SELECT COUNT(*) AS c FROM articles WHERE source = 'digiato'"
            ).fetchone()["c"]
            matches = conn.execute("SELECT COUNT(*) AS c FROM matches").fetchone()["c"]
        return {
            "total": int(total),
            "zoomit": int(zoomit),
            "digiato": int(digiato),
            "matches": int(matches),
        }

    def replace_matches(self, rows: list[dict[str, Any]]) -> None:
        now = utc_now()
        with self._connect() as conn:
            conn.execute("DELETE FROM matches")
            for row in rows:
                conn.execute(
                    """
                    INSERT INTO matches (
                        zoomit_id, digiato_id, cosine_similarity, cosine_distance,
                        euclidean_distance, euclidean_similarity,
                        relative_euclidean_distance, rank_for_zoomit, computed_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    """,
                    (
                        row["zoomit_id"],
                        row["digiato_id"],
                        row["cosine_similarity"],
                        row["cosine_distance"],
                        row["euclidean_distance"],
                        row["euclidean_similarity"],
                        row["relative_euclidean_distance"],
                        row["rank_for_zoomit"],
                        now,
                    ),
                )

    def list_matches(self, limit: int = 50) -> list[dict[str, Any]]:
        with self._connect() as conn:
            rows = conn.execute(
                """
                SELECT
                    m.*,
                    z.title AS zoomit_title,
                    z.url AS zoomit_url,
                    d.title AS digiato_title,
                    d.url AS digiato_url
                FROM matches m
                JOIN articles z ON z.id = m.zoomit_id
                JOIN articles d ON d.id = m.digiato_id
                ORDER BY m.cosine_similarity DESC, m.id ASC
                LIMIT ?
                """,
                (limit,),
            ).fetchall()
        return [dict(row) for row in rows]

    def start_crawl_run(self, limit_per_source: int) -> int:
        with self._connect() as conn:
            cur = conn.execute(
                """
                INSERT INTO crawl_runs (started_at, limit_per_source)
                VALUES (?, ?)
                """,
                (utc_now(), limit_per_source),
            )
            return int(cur.lastrowid)

    def finish_crawl_run(self, run_id: int, stats: dict[str, Any]) -> None:
        with self._connect() as conn:
            conn.execute(
                """
                UPDATE crawl_runs
                SET finished_at = ?,
                    discovered_zoomit = ?,
                    discovered_digiato = ?,
                    fetched_ok = ?,
                    fetched_failed = ?,
                    skipped_existing = ?,
                    notes = ?
                WHERE id = ?
                """,
                (
                    utc_now(),
                    stats.get("discovered_zoomit", 0),
                    stats.get("discovered_digiato", 0),
                    stats.get("fetched_ok", 0),
                    stats.get("fetched_failed", 0),
                    stats.get("skipped_existing", 0),
                    json.dumps(stats.get("notes", []), ensure_ascii=False),
                    run_id,
                ),
            )

    def latest_crawl_run(self) -> dict[str, Any] | None:
        with self._connect() as conn:
            row = conn.execute(
                "SELECT * FROM crawl_runs ORDER BY id DESC LIMIT 1"
            ).fetchone()
        if not row:
            return None
        data = dict(row)
        if data.get("notes"):
            try:
                data["notes"] = json.loads(data["notes"])
            except json.JSONDecodeError:
                data["notes"] = [data["notes"]]
        return data

    @staticmethod
    def _row_to_article(row: sqlite3.Row) -> StoredArticle:
        return StoredArticle(
            id=int(row["id"]),
            source=row["source"],
            url=row["url"],
            title=row["title"],
            text=row["text"],
            extraction_method=row["extraction_method"],
            published_at=row["published_at"],
            crawled_at=row["crawled_at"],
            char_count=int(row["char_count"]),
        )
