import { Color, type List } from "@raycast/api";
import { formatDate, whenDue } from "../../../resources/js/lib/dates";
import type { Progress } from "./types";

/** "3 memorized · 2 practicing · 4 new", as under the memory bar. */
export function progressText({ new: fresh, learning, memorized }: Progress): string {
    return [
        memorized > 0 && `${memorized} memorized`,
        learning > 0 && `${learning} practicing`,
        fresh > 0 && `${fresh} new`,
    ]
        .filter(Boolean)
        .join(" · ");
}

/** "3 to review", in ballpoint blue: due is a task, not a warning. */
export function dueAccessory(due: number): List.Item.Accessory[] {
    return due > 0 ? [{ tag: { value: `${due} to review`, color: Color.Blue } }] : [];
}

/** When it comes back, in the same words as the web app (DueLabel). */
export function dueLabel(dueOn: string | null, isDue: boolean): List.Item.Accessory {
    if (dueOn === null) {
        return { tag: { value: "New", color: Color.SecondaryText } };
    }

    return isDue
        ? { tag: { value: "Due today", color: Color.Blue }, tooltip: formatDate(dueOn) }
        : { text: whenDue(dueOn), tooltip: formatDate(dueOn) };
}

/** "F G s l t w", for testing yourself. */
export function firstLetters(text: string): string {
    return text.replace(/(\p{L})[\p{L}'’]*/gu, "$1");
}

/** The query that says which verses or cards to recite. */
export function unitsQuery(ids: number[]): string {
    return ids.map((id) => `units[]=${id}`).join("&");
}

export function plural(count: number, one: string, many = `${one}s`): string {
    return `${count} ${count === 1 ? one : many}`;
}
