# Semantic Verse Checking – Claude Code Brief

## Context

I have an existing PHP / Laravel app for memorizing Bible verses. The user recites a verse aloud, an existing speech-to-text API transcribes it, and the app currently compares the transcript against the verse text **word for word**. Keep that comparison as the default mode. This task adds an optional **meaning-based check** so that a recitation with different wording but the same meaning can count as correct.

## Goal

When a recitation fails the strict word-for-word check, also score it on semantic similarity. Mark it correct if the meaning matches closely enough, while still catching meaning-changing mistakes (dropped "not", swapped names, etc.).

## Modes (user can turn semantic checking on and off)

Semantic checking is a mode the user can switch on or off. Anyone who wants strict memorization can stay word for word.

- **Word-for-word mode:** only the existing exact comparison is used. The embedding service, the normaliser and the guard checks are skipped completely.
- **Meaning mode:** the existing check runs first, then the semantic check runs if the exact check fails, as described below.
- Store the setting per user (e.g. a `semantic_checking` boolean on the user or their settings, with a migration). Optionally allow a per-practice-session override.
- Add a toggle in the UI (settings page, and ideally on the practice screen).
- Show which mode was used in the result feedback.
- Pick a sensible default (suggest word-for-word) and make it configurable in config/.env.
- Tests for both modes.

## Architecture decisions

- **Sentence embeddings, running locally on my own computer.** No paid APIs.
- Use the open-source Python library **sentence-transformers**. Start with **all-MiniLM-L6-v2** (small, fast). Make the model name configurable so I can switch to **all-mpnet-base-v2** for better accuracy.
- Because Laravel is PHP and sentence-transformers is Python, build a **small local Python microservice** (e.g. FastAPI + Uvicorn) that Laravel calls over HTTP on localhost.
- Compare the embeddings with **cosine similarity**.
- **Older translations (e.g. KJV): modernise the text first.** Normalise archaic English in both the reference verse and the transcript before embedding.

## Part 1: Python embedding service

- Endpoint, for example `POST /similarity`, taking `{ "reference": "...", "attempt": "..." }` and returning `{ "score": 0.0-1.0 }`.
- Load the model once at startup, not per request.
- Add a health-check endpoint (`GET /health`).
- Include a requirements.txt and short run instructions (venv, install, start command).
- Bind to 127.0.0.1 only.

## Part 2: Archaic-English normaliser

Runs before text is sent to the embedding service. It could live in Laravel (a PHP service class) or in the Python service. Pick one place and keep it consistent.

- Lowercase and strip punctuation.
- Replace words from a configurable mapping list, for example: thou/thee → you, thy/thine → your, ye → you, hath → has, doth → does, art → are, shalt → shall, wilt → will, unto → to, saith → says, spake → spoke.
- Handle common -eth / -est verb endings (giveth → gives, loveth → loves, knowest → know) with rules plus an exceptions list.
- Keep the mapping in a config or data file so I can add words easily.
- Unit-test it with real KJV verses.

## Part 3: Laravel integration

- Create a service class (e.g. `SemanticVerseChecker`) that calls the Python service with Laravel's HTTP client, with a timeout and graceful fallback. If the service is down, fall back to the existing word-for-word result.
- Put the service URL, the model name and the thresholds in config/.env.
- Decision flow:
    1. Run the existing word-for-word check. If it passes, the recitation is correct. If the user is in word-for-word mode, stop here and use that result.
    2. Otherwise, normalise both texts and get the semantic score.
    3. Combine it with the word-match score: count the recitation correct only if the semantic score is at or above the threshold **and** the guard checks pass.
- Return or store the scores so the UI can show feedback (e.g. "Correct meaning, slightly different wording").

## Guard checks (known weakness of embeddings)

Embeddings can score high even when one key word flips the meaning. Add simple checks:

- **Negation:** if the reference contains not / no / never / nor / neither and the attempt doesn't (or vice versa), the attempt fails.
- **Names and key nouns:** proper nouns in the reference (e.g. Peter, Paul, Israel) must appear in the attempt.
- Keep a minimum word-overlap score as a floor, so a vaguely related sentence can't pass.

## Thresholds and calibration

- Starting threshold around **0.85** cosine similarity, configurable.
- Allow separate thresholds per translation, since KJV scores may run lower even after normalisation.
- Build a small calibration script or test set: about 20+ real recitations per translation, labelled correct or incorrect. Report scores so I can tune the threshold.

## Deliverables

1. Python microservice with run instructions.
2. Normaliser with mapping file and tests.
3. Laravel service class, config and integration into the existing recitation check.
4. Guard checks with tests.
5. Calibration script or test set.

## Constraints

- Everything free and running locally.
- Word-for-word mode must behave exactly as the app does today.
- Look through the existing codebase first and follow its conventions.
