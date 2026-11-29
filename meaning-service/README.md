# Meaning service

The meaning check for Meaning mode (spec §5.3). A small local service that
scores, 0–1, how well a recited clause keeps the meaning of its target, using
[sentence-transformers](https://www.sbert.net/). It's free, runs on CPU, and
makes no network calls after the model has downloaded.

By default it checks **entailment**: a natural language inference (NLI) model
reads both texts together and judges whether either implies the other, and
whether they contradict. The score is the chance that one implies the other,
times the chance that neither contradicts. Paraphrases ("the previous essay I
made" for "the former treatise have I made") score near 1, and swapped
opposites ("the wages of sin is life") near 0.

The app does the rest before calling it: it modernizes archaic English
(`resources/data/archaic.php`), and runs the guard checks for negation, names
and word overlap.

The score says whether the meaning _changed_, but not how much of it was
_said_: "they shall mount up" scores 0.997 against "they shall mount up with
wings as eagles", as the longer one implies it. So entailment also returns
`covered`, the chance that the attempt implies all of its target: 0.001 here,
and 0.997 for "they will soar on wings like eagles". The app uses it to set the
grade, and so the next review. The embedding method can't tell the direction,
so `covered` is null and a pass is graded Good.

**After updating `app.py`, restart the service** (or `composer dev`). Until then
`covered` is missing, and passes are graded Good.

## Run it

```sh
cd meaning-service
python -m venv .venv
.venv/Scripts/activate        # Windows; use `source .venv/bin/activate` elsewhere
pip install -r requirements.txt
uvicorn app:app --host 127.0.0.1 --port 8765
```

The first start downloads the model (about 700 MB for the default) from Hugging
Face. Then point the app at the service in `.env`:

```
MEANING_BASE_URL=http://127.0.0.1:8765
```

With that set and `.venv` in place, `composer dev` starts the service alongside
the app (the `meaning` process), on the port in `MEANING_BASE_URL`.

Without `MEANING_BASE_URL`, development uses a fake check that passes every
clause. In production the fake check refuses to run. If the service is down
when a Meaning-mode recitation is graded, the app falls back to the word
result and says so on the results screen.

## Choosing a method and model

Set `MEANING_METHOD` and, optionally, `MEANING_MODEL` in this service's
environment before starting it:

```sh
MEANING_METHOD=embedding MEANING_MODEL=sentence-transformers/all-mpnet-base-v2 uvicorn app:app --host 127.0.0.1 --port 8765
```

| Method                 | Default model                            | Size    | Notes                                                                                 |
| ---------------------- | ---------------------------------------- | ------- | ------------------------------------------------------------------------------------- |
| `entailment` (default) | `cross-encoder/nli-deberta-v3-base`      | ~700 MB | Judges meaning; catches swapped opposites. About 0.3 s for a few clauses on CPU.      |
| `embedding`            | `sentence-transformers/all-MiniLM-L6-v2` | ~90 MB  | Cosine similarity of sentence embeddings. Faster, but mostly measures shared wording. |

Any NLI cross-encoder with `entailment` and `contradiction` labels works for
`entailment`, and any sentence-transformers model for `embedding`
(`sentence-transformers/all-mpnet-base-v2` is a larger one).

On the seed calibration sets (24 KJV and 22 ESV recitations), entailment got
every one right at any threshold from 0.60 to 0.90. all-MiniLM-L6-v2 got 96%
(KJV) and 100% (ESV) at 0.70, but passed "the wages of sin is life", and fell
to 75% and 82% at 0.85.

Scores differ between methods and models, so re-run `php artisan meaning:calibrate`
after switching and adjust the thresholds (`MEANING_THRESHOLD`, `MEANING_THRESHOLD_KJV`, …).

## API

`GET /health` returns `{ "status": "ok", "method": "…", "model": "…" }`.

`POST /similarity`

```json
{
    "reference": "for god so loved the world",
    "attempt": "god loved the world so much"
}
```

returns

```json
{ "score": 0.98, "model": "cross-encoder/nli-deberta-v3-base" }
```

`POST /similarity/batch` takes `{ "pairs": [{ "reference": "…", "attempt": "…" }] }`
(up to 200 pairs) and returns `{ "scores": [0.93, …], "covered": [0.91, …], "model": "…" }`, in order.
The app sends a recitation's clauses in batches of up to 50.

Scores are 0–1: entailment probabilities, or cosine similarity clamped to 0–1.
