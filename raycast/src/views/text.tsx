import { Icon, List, showToast, Toast } from "@raycast/api";
import { useCachedPromise } from "@raycast/utils";
import { useState } from "react";
import { formatDate } from "../../../resources/js/lib/dates";
import { load, webUrl } from "../lib/api";
import { dueLabel, firstLetters, progressText } from "../lib/labels";
import { ESV_NOTICE, md } from "../lib/markdown";
import type { Text } from "../lib/types";
import { ReciteActions } from "./recite-actions";

type Props = { id: number; title: string; onChange: () => void };

const STATUS = { new: "New", learning: "Practicing", memorized: "Memorized" };

/** The cards of one of your texts, by section. */
export function TextView({ id, title, onChange }: Props) {
    const path = `library/texts/${id}`;
    const { data, isLoading, revalidate } = useCachedPromise((p: string) => load<Text>(p), [path], {
        failureToastOptions: { title: "This text couldn’t be loaded" },
    });
    const [picked, setPicked] = useState<number[]>([]);
    const [hidden, setHidden] = useState(false);

    const refresh = () => {
        revalidate();
        onChange();
    };

    return (
        <List
            isLoading={isLoading}
            isShowingDetail
            navigationTitle={title}
            searchBarPlaceholder={data ? `${title} · ${progressText(data.progress)}` : title}
        >
            {data?.sections.map((section) => {
                const all = section.units.map((unit) => unit.id);
                const due = section.units.filter((unit) => unit.is_due).map((unit) => unit.id);
                // A recitation covers one section, so picking here starts again.
                const pick = (unitId: number) => {
                    const inSection = picked.filter((other) => all.includes(other));

                    if (inSection.length < picked.length) {
                        void showToast({
                            style: Toast.Style.Success,
                            title: "Picked cards are from one section at a time",
                        });
                    }

                    setPicked(
                        inSection.includes(unitId)
                            ? inSection.filter((other) => other !== unitId)
                            : all.filter((other) => other === unitId || inSection.includes(other)),
                    );
                };

                return (
                    <List.Section
                        key={section.id}
                        title={section.title ?? undefined}
                        subtitle={progressText(section.progress)}
                    >
                        {section.units.map((unit, index) => {
                            const name = `Card ${unit.number}`;
                            const text = md(hidden ? firstLetters(unit.text) : unit.text);

                            return (
                                <List.Item
                                    key={unit.id}
                                    icon={picked.includes(unit.id) ? Icon.CheckCircle : Icon.Circle}
                                    title={unit.prompt ?? name}
                                    keywords={[unit.text, String(unit.number)]}
                                    accessories={[dueLabel(unit.due_on, unit.is_due)]}
                                    detail={
                                        <List.Item.Detail
                                            markdown={[
                                                unit.prompt ? `## ${md(unit.prompt)}` : `## ${name}`,
                                                text,
                                                data.is_esv ? `---\n\n${ESV_NOTICE}` : "",
                                            ].join("\n\n")}
                                            metadata={
                                                <List.Item.Detail.Metadata>
                                                    <List.Item.Detail.Metadata.Label
                                                        title="Card"
                                                        text={String(unit.number)}
                                                    />
                                                    <List.Item.Detail.Metadata.Label
                                                        title="Status"
                                                        text={STATUS[unit.status]}
                                                    />
                                                    <List.Item.Detail.Metadata.Label
                                                        title="Next review"
                                                        text={
                                                            unit.due_on
                                                                ? unit.is_due
                                                                    ? "Due today"
                                                                    : formatDate(unit.due_on)
                                                                : "Not yet recited"
                                                        }
                                                    />
                                                    {unit.last_score !== null && (
                                                        <List.Item.Detail.Metadata.Label
                                                            title="Last score"
                                                            text={`${unit.last_score}%`}
                                                        />
                                                    )}
                                                </List.Item.Detail.Metadata>
                                            }
                                        />
                                    }
                                    actions={
                                        <ReciteActions
                                            name={name}
                                            id={unit.id}
                                            all={all}
                                            allName="Section"
                                            due={due}
                                            rest={all.slice(index)}
                                            picked={picked.filter((other) => all.includes(other))}
                                            onPick={() => pick(unit.id)}
                                            hidden={hidden}
                                            onToggleHidden={() => setHidden(!hidden)}
                                            webUrl={webUrl(path)}
                                            onRefresh={refresh}
                                        />
                                    }
                                />
                            );
                        })}
                    </List.Section>
                );
            })}
        </List>
    );
}
