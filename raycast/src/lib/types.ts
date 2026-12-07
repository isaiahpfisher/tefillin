// What the API returns. The shapes match the web app's pages, since the same
// controllers serve both (app/Http/Controllers/Controller::page).

import type { Note } from "../../../resources/js/lib/marks";

export type Progress = { items: number; new: number; learning: number; memorized: number; due: number };

export type Library = {
    bible: Array<{
        code: string;
        name: string;
        books: Array<{
            number: number;
            label: string;
            chapters: Array<Progress & { chapter: number; label: string; total: number }>;
        }>;
    }>;
    texts: Array<Progress & { id: number; title: string; sections: number }>;
};

export type Status = "new" | "learning" | "memorized";

type Item = {
    id: number;
    status: Status;
    due_on: string | null;
    is_due: boolean;
    last_score: number | null;
};

export type Chapter = {
    translation: { code: string; name: string; is_esv: boolean };
    book: number;
    chapter: number;
    label: string;
    chapter_label: string;
    text_available: boolean;
    progress: Progress;
    verses: Array<Item & { verse: number; text: string | null }>;
};

export type Text = {
    id: number;
    is_esv: boolean;
    title: string;
    progress: Progress;
    sections: Array<{
        id: number;
        title: string | null;
        progress: Progress;
        units: Array<Item & { number: number; prompt: string | null; text: string }>;
    }>;
};

/** What a recitation will cover. Never the text (§1.4). */
export type RecitePlan = {
    title: string;
    /** A question per card when they're answered one at a time, else empty. */
    cards: Array<string | null>;
    source: string;
    count: number;
    is_scripture: boolean;
    unit_ids: number[];
    is_esv: boolean;
    translation: string | null;
    threshold: number;
    grading: string;
    usage: Usage;
    preferences: Preferences;
};

export type Usage = { used_seconds: number; allowance_seconds: number; exhausted: boolean };

export type Preferences = { live_feedback: boolean; auto_end_seconds: number; stall_seconds: number };

export type Grade = "again" | "hard" | "good" | "easy";

export type UnitResult = {
    attempt_id: number;
    unit_id: number | null;
    label: string;
    prompt: string | null;
    text: string | null;
    said: string;
    score: number;
    grade: Grade;
    threshold: number;
    summary: string | null;
    heresy?: string | null;
    notes: Note[];
    hinted: string[];
    practiced_on: string;
    next_due_on: string | null;
    counted: boolean;
    interval_before: number | null;
    interval_after: number | null;
    skipped: boolean;
};

export type Results = {
    id: string;
    title: string;
    is_esv: boolean;
    translation: string | null;
    source: string | null;
    threshold: number;
    grading: { mode: "verbatim" | "meaning"; label: string };
    score: number;
    grade: Grade;
    units: UnitResult[];
    unanswered: number;
    usage: Usage;
};
