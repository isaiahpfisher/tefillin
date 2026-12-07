// Raycast shows markdown, not the web app's cards, so the marks become text.
// The rules are the same (DESIGN.md, "Recitation marks"): the line reads as
// the text, what was said instead is crossed out next to it, nothing relies
// on color, and every note is listed.

import { daysBetween, practiceToday, spanOfDays } from "../../../resources/js/lib/dates";
import { type Mark, type Note, tally, toList, toMarks, whatWasSaid } from "../../../resources/js/lib/marks";
import type { Grade, Results, UnitResult } from "./types";

const LONGEST_ADDITION = 40;

export const ESV_NOTICE =
    "Scripture quotations marked “ESV” are from the ESV® Bible (The Holy Bible, English Standard Version®), © 2001 by Crossway, a publishing ministry of Good News Publishers. Used by permission. All rights reserved. [www.esv.org](https://www.esv.org)";

export const GRADE_NAMES: Record<Grade, string> = { again: "Again", hard: "Hard", good: "Good", easy: "Easy" };

/** Escapes text so markdown shows it as written. */
export function md(text: string): string {
    return text.replace(/([\\`*_{}[\]()#+\-.!|~>])/g, "\\$1");
}

/** "▰▰▰▱▱▱▱▱▱▱" for 0.3. */
export function bar(fraction: number, width = 20): string {
    const filled = Math.round(Math.max(0, Math.min(1, fraction)) * width);

    return "▰".repeat(filled) + "▱".repeat(width - filled);
}

/** "1:05". */
export function clock(seconds: number): string {
    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, "0")}`;
}

function headline(grade: Grade, mode: Results["grading"]["mode"]): string {
    const perfect = mode === "meaning" ? "All of it, in your words." : "Word for word.";

    return { easy: perfect, good: perfect, hard: "Passed, with a few slips.", again: "Not there yet." }[grade];
}

function shorten(text: string): string {
    return text.length > LONGEST_ADDITION ? `${text.slice(0, LONGEST_ADDITION - 1).trimEnd()}…` : text;
}

function mark(item: Mark): string {
    const said = item.said ? md(item.said) : "";

    switch (item.kind) {
        case "text":
            return md(item.text);
        case "changed":
            return item.text === ""
                ? ` ~~${md(shorten(item.said ?? ""))}~~`
                : said
                  ? `~~${said}~~ **${md(item.text)}**`
                  : `‸**${md(item.text)}**`;
        case "missed":
            return `‸**${md(item.text)}**`;
        case "added":
            return ` ~~${md(shorten(item.said ?? ""))}~~`;
        case "hinted":
            return `\`${item.text}\``;
        case "allowed":
            if (!item.said) {
                return md(item.text);
            }

            return item.text === "" ? ` ${said}` : `${said} _(“${md(item.text)}”)_`;
    }
}

/**
 * What was said, marked up: a word said instead is crossed out with the right
 * one after it in bold, and missed words follow a caret. A note that can't be
 * placed is in the notes list.
 */
function markedText(unit: UnitResult): string {
    if (unit.text === null) {
        return "_The text couldn’t be loaded, but the notes below show what was different._";
    }

    return toMarks(unit.text, unit.notes, unit.hinted).marks.map(mark).join("").replace(/ {2,}/g, " ").trim();
}

/** What each mark means, and how many there are. Only marks that were used. */
function markKey(unit: UnitResult): string | null {
    const counts = tally(unit.notes, unit.hinted);
    const keys = [
        { count: counts.missed, sample: "‸**word**", label: "missed" },
        { count: counts.changed, sample: "~~said~~ **word**", label: "changed" },
        { count: counts.added, sample: "~~said~~", label: "added" },
        { count: counts.hinted, sample: "`word`", label: "hinted" },
        { count: counts.allowed, sample: "said _(“word”)_", label: "fine as said" },
        { count: counts.moved, sample: "", label: "out of order" },
    ].filter(({ count }) => count > 0);

    return keys.length === 0
        ? null
        : keys.map(({ count, sample, label }) => `${sample ? `${sample} ` : ""}${count} ${label}`).join(" · ");
}

/** Everything that was heard, with the parts that cost points crossed out. */
function heard(unit: UnitResult): string {
    if (unit.said.trim() === "") {
        return "_Nothing was heard here._";
    }

    return whatWasSaid(unit.said, unit.notes)
        .map((part) =>
            part.different ? `~~${md(part.text.trim())}~~` + (part.text.endsWith(" ") ? " " : "") : md(part.text),
        )
        .join("");
}

const KIND_LABELS: Record<Note["kind"], string> = {
    changed: "Changed",
    missed: "Missed",
    added: "Added",
    moved: "Moved",
};

function where(note: Note): string {
    if (note.kind === "added" && note.reference === "") {
        return "At the start";
    }

    const at = note.context.indexOf(note.reference);

    if (at < 0) {
        return `**${md(note.reference)}**`;
    }

    const before = md(note.context.slice(0, at));
    const after = md(note.context.slice(at + note.reference.length));

    return note.kind === "added"
        ? `${before}${md(note.reference)} ‸${after}`
        : `${before}**${md(note.reference)}**${after}`;
}

/** The notes the marked text can't show, those that cost points first. */
function notes(unit: UnitResult): string | null {
    const shown = toList(unit.text, unit.notes, unit.hinted);

    if (shown.length === 0) {
        return null;
    }

    return shown
        .map((note) => {
            const label =
                note.counts || note.kind === "moved"
                    ? KIND_LABELS[note.kind]
                    : `${KIND_LABELS[note.kind]}, not counted`;
            const said =
                note.said && note.kind !== "missed"
                    ? ` — you said ${note.counts ? `~~${md(note.said)}~~` : `“${md(note.said)}”`}`
                    : "";
            const why = note.note ? `\n  ${md(note.note)}` : "";

            return `- **${label}:** ${where(note)}${said}${why}`;
        })
        .join("\n");
}

function backIn(days: number): string {
    if (days <= 0) {
        return "Back today";
    }

    return days === 1 ? "Back tomorrow" : `Back in ${spanOfDays(days)}`;
}

/** "Back in 19 days · was 8 days", as on the results page. */
export function scheduleLine(unit: UnitResult): string | null {
    const due = unit.next_due_on === null ? null : daysBetween(practiceToday(), unit.next_due_on);

    if (!unit.counted) {
        const days = due ?? unit.interval_after;

        if (days === null) {
            return "Practice only: the schedule didn’t change";
        }

        return days <= 0 ? "Practice only: still due today" : `Practice only: still ${backIn(days).toLowerCase()}`;
    }

    const after = unit.interval_after ?? due;

    if (after === null) {
        return null;
    }

    if (unit.grade === "again") {
        return `${backIn(after)}, so it sticks`;
    }

    return unit.interval_before === null ? backIn(after) : `${backIn(after)} · was ${spanOfDays(unit.interval_before)}`;
}

function unitSection(unit: UnitResult, several: boolean): string {
    const lines: string[] = [];
    const passed = unit.grade !== "again";

    if (several) {
        lines.push(`## ${md(unit.label)} · ${Math.round(unit.score)}% ${GRADE_NAMES[unit.grade]}`);
    }

    if (unit.prompt) {
        lines.push(`> ${md(unit.prompt)}`);
    }

    if (unit.skipped) {
        lines.push("_You didn’t know this one, so it counts as missed._");
    }

    if (unit.summary) {
        lines.push(`_${passed ? "✓" : "✗"} ${md(unit.summary)}_`);
    }

    if (unit.heresy) {
        lines.push(`**HERESY!** ${md(unit.heresy)}`);
    }

    lines.push(markedText(unit));

    const key = markKey(unit);

    if (key) {
        lines.push(key);
    }

    // The marked text is what was said, so the transcript is only needed
    // without it.
    if (unit.text === null) {
        lines.push(`**What you said**\n\n${heard(unit)}`);
    }

    const list = notes(unit);

    if (list) {
        lines.push(`**Notes**\n\n${list}`);
    } else if (unit.notes.length === 0 && !unit.skipped && passed) {
        const hints = unit.hinted.length;
        lines.push(
            hints === 0
                ? "**Every word right.**"
                : `**Every word right, with ${hints} ${hints === 1 ? "hint" : "hints"}.**`,
        );
    }

    const schedule = scheduleLine(unit);

    if (several && schedule) {
        lines.push(`_${schedule}_`);
    }

    return lines.join("\n\n");
}

export function resultsMarkdown(results: Results): string {
    const several = results.units.length > 1;
    const passed = results.grade !== "again";
    const lines = [
        `# ${Math.round(results.score)}% · ${GRADE_NAMES[results.grade]}`,
        `**${md(results.title)}** — ${headline(results.grade, results.grading.mode)} ${passed ? "Passed" : "Didn’t pass"}: ${results.threshold}% needed.`,
    ];

    if (!several && results.units[0]) {
        const schedule = scheduleLine(results.units[0]);

        if (schedule) {
            lines.push(`_${schedule}_`);
        }
    }

    if (results.unanswered > 0) {
        lines.push(
            `_${results.unanswered} ${results.unanswered === 1 ? "card wasn’t" : "cards weren’t"} answered, so ${results.unanswered === 1 ? "it wasn’t" : "they weren’t"} graded._`,
        );
    }

    lines.push("---");
    lines.push(results.units.map((unit) => unitSection(unit, several)).join("\n\n---\n\n"));

    if (results.is_esv) {
        lines.push("---", ESV_NOTICE);
    }

    return lines.join("\n\n");
}
