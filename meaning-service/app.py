"""Meaning check for Tefillin's Meaning mode (spec §5.3).

Scores how well a recited clause keeps the meaning of its target, 0–1. The app
normalizes archaic English and runs its guard checks (negation, names, word
overlap) before calling this, so this service only scores meaning.

Two methods, chosen with MEANING_METHOD:

- entailment (default): a natural language inference (NLI) cross-encoder reads
  both texts together. The score is the chance that either text implies the
  other, discounted by the chance that they contradict in either direction.
  Swapped opposites ("the wages of sin is life") score near 0.
- embedding: the cosine similarity of the two texts' sentence embeddings.
  Faster and smaller, but it mostly measures shared wording.

Entailment also returns how well the attempt covers its target: the chance that
the attempt implies all of it, discounted the same way. The score can't tell
"they shall mount up" from "they shall mount up with wings as eagles", as the
longer one implies the shorter. Coverage can, so it decides the grade.

Run it on 127.0.0.1 only; it has no authentication.
"""

import os

from fastapi import FastAPI
from pydantic import BaseModel, Field

METHOD = os.environ.get("MEANING_METHOD", "entailment")
DEFAULT_MODELS = {
    "entailment": "cross-encoder/nli-deberta-v3-base",
    "embedding": "sentence-transformers/all-MiniLM-L6-v2",
}

if METHOD not in DEFAULT_MODELS:
    raise SystemExit(f"MEANING_METHOD must be one of {', '.join(DEFAULT_MODELS)}, not {METHOD!r}.")

MODEL_NAME = os.environ.get("MEANING_MODEL") or DEFAULT_MODELS[METHOD]
MAX_PAIRS = 200
MAX_CHARS = 2000

# Loaded once at startup, not per request.
if METHOD == "entailment":
    from sentence_transformers import CrossEncoder

    model = CrossEncoder(MODEL_NAME)
    _labels = {label.lower(): int(index) for index, label in model.model.config.id2label.items()}
    ENTAILMENT, CONTRADICTION = _labels["entailment"], _labels["contradiction"]
else:
    from sentence_transformers import SentenceTransformer

    model = SentenceTransformer(MODEL_NAME)

app = FastAPI(title="Tefillin meaning service")


class Pair(BaseModel):
    reference: str = Field(max_length=MAX_CHARS)
    attempt: str = Field(max_length=MAX_CHARS)


class BatchRequest(BaseModel):
    pairs: list[Pair] = Field(max_length=MAX_PAIRS)


class Score(BaseModel):
    score: float
    model: str


class BatchScores(BaseModel):
    scores: list[float]
    # None for the embedding method, which can't tell the direction.
    covered: list[float] | None
    model: str


def entailment(pairs: list[Pair]) -> tuple[list[float], list[float]]:
    # Both directions in one predict call.
    inputs = [(p.reference, p.attempt) for p in pairs] + [(p.attempt, p.reference) for p in pairs]
    probabilities = model.predict(inputs, apply_softmax=True, convert_to_numpy=True)
    forward, backward = probabilities[: len(pairs)], probabilities[len(pairs):]

    # Either direction will do: a paraphrase is often a little broader or
    # narrower than its target ("book" for "treatise"). Requiring both fails
    # those, and a contradiction either way is already caught.
    scores, covered = [], []

    for f, b in zip(forward, backward):
        agrees = 1 - max(f[CONTRADICTION], b[CONTRADICTION])
        scores.append(float(max(f[ENTAILMENT], b[ENTAILMENT]) * agrees))
        covered.append(float(b[ENTAILMENT] * agrees))

    return scores, covered


def embedding(pairs: list[Pair]) -> list[float]:
    # One encode call for every text in the batch.
    texts = [p.reference for p in pairs] + [p.attempt for p in pairs]
    embeddings = model.encode(texts, convert_to_tensor=True, normalize_embeddings=True)
    references, attempts = embeddings[: len(pairs)], embeddings[len(pairs):]

    # Normalized embeddings, so the row-wise dot product is the cosine similarity.
    return (references * attempts).sum(dim=1).tolist()


def similarities(pairs: list[Pair]) -> tuple[list[float], list[float] | None]:
    if not pairs:
        return [], []

    scores, covered = entailment(pairs) if METHOD == "entailment" else (embedding(pairs), None)

    # Cosine similarity can be negative; the app works with 0–1.
    return [min(1.0, max(0.0, float(s))) for s in scores], covered


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok", "method": METHOD, "model": MODEL_NAME}


@app.post("/similarity")
def similarity(pair: Pair) -> Score:
    return Score(score=similarities([pair])[0][0], model=MODEL_NAME)


@app.post("/similarity/batch")
def similarity_batch(request: BatchRequest) -> BatchScores:
    scores, covered = similarities(request.pairs)

    return BatchScores(scores=scores, covered=covered, model=MODEL_NAME)
