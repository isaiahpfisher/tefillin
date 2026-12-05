import { Icon, List } from "@raycast/api";
import { useCachedPromise } from "@raycast/utils";
import { useState } from "react";
import { formatDate } from "../../../resources/js/lib/dates";
import { load, webUrl } from "../lib/api";
import { dueLabel, firstLetters, progressText } from "../lib/labels";
import { ESV_NOTICE, md } from "../lib/markdown";
import type { Chapter } from "../lib/types";
import { ReciteActions } from "./recite-actions";

type Props = { translation: string; book: number; chapter: number; title: string; onChange: () => void };

const STATUS = { new: "New", learning: "Practicing", memorized: "Memorized" };

/** The verses of a chapter in your library, each with its text beside it. */
export function ChapterView({ translation, book, chapter, title, onChange }: Props) {
    const path = `library/${translation}/${book}/${chapter}`;
    const { data, isLoading, revalidate } = useCachedPromise((p: string) => load<Chapter>(p), [path], {
        failureToastOptions: { title: "This chapter couldn’t be loaded" },
    });
    const [picked, setPicked] = useState<number[]>([]);
    const [hidden, setHidden] = useState(false);

    const verses = data?.verses ?? [];
    const all = verses.map((verse) => verse.id);
    const due = verses.filter((verse) => verse.is_due).map((verse) => verse.id);
    const refresh = () => {
        revalidate();
        onChange();
    };
    // Picked verses are recited in Bible order.
    const pick = (id: number) =>
        setPicked((current) =>
            current.includes(id)
                ? current.filter((other) => other !== id)
                : all.filter((other) => other === id || current.includes(other)),
        );

    return (
        <List
            isLoading={isLoading}
            isShowingDetail
            navigationTitle={title}
            searchBarPlaceholder={data ? `${data.chapter_label} · ${progressText(data.progress)}` : title}
        >
            {verses.map((verse, index) => {
                const name = `Verse ${verse.verse}`;
                const text =
                    verse.text === null
                        ? "_The text couldn’t be loaded just now._"
                        : md(hidden ? firstLetters(verse.text) : verse.text);

                return (
                    <List.Item
                        key={verse.id}
                        icon={picked.includes(verse.id) ? Icon.CheckCircle : Icon.Circle}
                        title={name}
                        keywords={verse.text ? [verse.text] : []}
                        accessories={[dueLabel(verse.due_on, verse.is_due)]}
                        detail={
                            <List.Item.Detail
                                markdown={[
                                    `## ${md(data?.chapter_label ?? title)}:${verse.verse}`,
                                    text,
                                    data?.translation.is_esv ? `---\n\n${ESV_NOTICE}` : "",
                                ].join("\n\n")}
                                metadata={
                                    <List.Item.Detail.Metadata>
                                        <List.Item.Detail.Metadata.Label title="Status" text={STATUS[verse.status]} />
                                        <List.Item.Detail.Metadata.Label
                                            title="Next review"
                                            text={
                                                verse.due_on
                                                    ? verse.is_due
                                                        ? "Due today"
                                                        : formatDate(verse.due_on)
                                                    : "Not yet recited"
                                            }
                                        />
                                        {verse.last_score !== null && (
                                            <List.Item.Detail.Metadata.Label
                                                title="Last score"
                                                text={`${verse.last_score}%`}
                                            />
                                        )}
                                    </List.Item.Detail.Metadata>
                                }
                            />
                        }
                        actions={
                            <ReciteActions
                                name={name}
                                id={verse.id}
                                all={all}
                                allName="Chapter"
                                due={due}
                                rest={all.slice(index)}
                                picked={picked}
                                onPick={() => pick(verse.id)}
                                hidden={hidden}
                                onToggleHidden={() => setHidden(!hidden)}
                                webUrl={webUrl(path)}
                                onRefresh={refresh}
                            />
                        }
                    />
                );
            })}
        </List>
    );
}
