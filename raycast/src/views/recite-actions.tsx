import { Action, ActionPanel, Icon, Keyboard } from "@raycast/api";
import { plural } from "../lib/labels";
import { ReciteView } from "./recite";

type Props = {
    /** "Verse 16" or "Card 3". */
    name: string;
    id: number;
    /** Every verse of the chapter, or every card of the section. */
    all: number[];
    /** "Chapter" or "Section". */
    allName: string;
    due: number[];
    /** This one to the end of the chapter or section. */
    rest: number[];
    picked: number[];
    onPick: () => void;
    hidden: boolean;
    onToggleHidden: () => void;
    webUrl: string;
    onRefresh: () => void;
};

/**
 * What can be recited from a row: this one, all, what's due, from here on,
 * or the ones picked. A recitation covers one chapter or one section.
 */
export function ReciteActions(props: Props) {
    const { name, id, all, allName, due, rest, picked, onRefresh } = props;
    const isPicked = picked.includes(id);
    const recite = (ids: number[]) => <ReciteView unitIds={ids} onFinished={onRefresh} />;
    const unit = name.split(" ")[0].toLowerCase();

    return (
        <ActionPanel>
            <ActionPanel.Section>
                <Action.Push title={`Recite ${name}`} icon={Icon.Microphone} target={recite([id])} />
                {picked.length > 0 && (
                    <Action.Push
                        title={`Recite ${plural(picked.length, `Picked ${capital(unit)}`)}`}
                        icon={Icon.CheckCircle}
                        shortcut={{ modifiers: ["cmd", "shift"], key: "return" }}
                        target={recite(picked)}
                    />
                )}
                {due.length > 0 && (
                    <Action.Push
                        title={`Review ${plural(due.length, "Due " + capital(unit))}`}
                        icon={Icon.Clock}
                        shortcut={{ modifiers: ["cmd"], key: "d" }}
                        target={recite(due)}
                    />
                )}
                {all.length > 1 && (
                    <Action.Push
                        title={`Recite the Whole ${allName}`}
                        icon={Icon.List}
                        shortcut={{ modifiers: ["cmd", "shift"], key: "a" }}
                        target={recite(all)}
                    />
                )}
                {rest.length > 1 && rest.length < all.length && (
                    <Action.Push
                        title={`Recite from ${name} to the End`}
                        icon={Icon.ArrowDown}
                        shortcut={{ modifiers: ["cmd", "shift"], key: "e" }}
                        target={recite(rest)}
                    />
                )}
            </ActionPanel.Section>
            <ActionPanel.Section>
                <Action
                    title={isPicked ? `Unpick ${name}` : `Pick ${name}`}
                    icon={isPicked ? Icon.Circle : Icon.CheckCircle}
                    shortcut={{ modifiers: ["cmd", "shift"], key: "p" }}
                    onAction={props.onPick}
                />
                <Action
                    title={props.hidden ? "Show the Text" : "Show First Letters Only"}
                    icon={props.hidden ? Icon.Eye : Icon.EyeDisabled}
                    shortcut={{ modifiers: ["cmd", "shift"], key: "f" }}
                    onAction={props.onToggleHidden}
                />
                <Action.OpenInBrowser
                    title="Open in Tefillin"
                    url={props.webUrl}
                    shortcut={Keyboard.Shortcut.Common.Open}
                />
                <Action
                    title="Refresh"
                    icon={Icon.ArrowClockwise}
                    shortcut={Keyboard.Shortcut.Common.Refresh}
                    onAction={onRefresh}
                />
            </ActionPanel.Section>
        </ActionPanel>
    );
}

function capital(word: string): string {
    return word.charAt(0).toUpperCase() + word.slice(1);
}
