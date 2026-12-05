import { Action, ActionPanel, Icon, Keyboard, List, openExtensionPreferences } from "@raycast/api";
import { useCachedPromise } from "@raycast/utils";
import { load, webUrl } from "./lib/api";
import { dueAccessory, plural, progressText } from "./lib/labels";
import type { Library } from "./lib/types";
import { ChapterView } from "./views/chapter";
import { TextView } from "./views/text";

/**
 * Your library, as on the web: the Bible by translation and chapter, then your
 * texts. Open one to pick what to recite.
 */
export default function Command() {
    const { data, isLoading, error, revalidate } = useCachedPromise(() => load<Library>("library"), [], {
        failureToastOptions: { title: "Your library couldn’t be loaded" },
    });

    const empty = data !== undefined && data.bible.length === 0 && data.texts.length === 0;

    return (
        <List isLoading={isLoading} searchBarPlaceholder="Search your library">
            {error ? (
                <List.EmptyView
                    icon={Icon.ExclamationMark}
                    title="Your library couldn’t be loaded"
                    description={error.message}
                    actions={
                        <ActionPanel>
                            <Action title="Try Again" icon={Icon.ArrowClockwise} onAction={revalidate} />
                            <Action
                                title="Open Extension Preferences"
                                icon={Icon.Gear}
                                onAction={openExtensionPreferences}
                            />
                        </ActionPanel>
                    }
                />
            ) : empty ? (
                <List.EmptyView
                    icon={Icon.Book}
                    title="Your library is empty"
                    description="Add a verse or a text in Tefillin, then recite it here."
                    actions={
                        <ActionPanel>
                            <Action.OpenInBrowser title="Add to Your Library" url={webUrl("library/add")} />
                        </ActionPanel>
                    }
                />
            ) : null}

            {data?.bible.map((translation) => (
                <List.Section key={translation.code} title={translation.name}>
                    {translation.books.flatMap((book) =>
                        book.chapters.map((chapter) => (
                            <List.Item
                                key={`${translation.code}-${book.number}-${chapter.chapter}`}
                                icon={Icon.Book}
                                title={chapter.label}
                                subtitle={progressText(chapter)}
                                keywords={[book.label, translation.code]}
                                accessories={dueAccessory(chapter.due)}
                                actions={
                                    <ActionPanel>
                                        <Action.Push
                                            title="Choose What to Recite"
                                            icon={Icon.ArrowRight}
                                            target={
                                                <ChapterView
                                                    translation={translation.code}
                                                    book={book.number}
                                                    chapter={chapter.chapter}
                                                    title={chapter.label}
                                                    onChange={revalidate}
                                                />
                                            }
                                        />
                                        <Action.OpenInBrowser
                                            title="Open in Tefillin"
                                            url={webUrl(
                                                `library/${translation.code}/${book.number}/${chapter.chapter}`,
                                            )}
                                            shortcut={Keyboard.Shortcut.Common.Open}
                                        />
                                        <Action
                                            title="Refresh"
                                            icon={Icon.ArrowClockwise}
                                            shortcut={Keyboard.Shortcut.Common.Refresh}
                                            onAction={revalidate}
                                        />
                                    </ActionPanel>
                                }
                            />
                        )),
                    )}
                </List.Section>
            ))}

            {data && data.texts.length > 0 && (
                <List.Section title="Texts">
                    {data.texts.map((text) => (
                        <List.Item
                            key={text.id}
                            icon={Icon.Document}
                            title={text.title}
                            subtitle={progressText(text)}
                            accessories={[...dueAccessory(text.due), { text: plural(text.items, "card") }]}
                            actions={
                                <ActionPanel>
                                    <Action.Push
                                        title="Choose What to Recite"
                                        icon={Icon.ArrowRight}
                                        target={<TextView id={text.id} title={text.title} onChange={revalidate} />}
                                    />
                                    <Action.OpenInBrowser
                                        title="Open in Tefillin"
                                        url={webUrl(`library/texts/${text.id}`)}
                                        shortcut={Keyboard.Shortcut.Common.Open}
                                    />
                                    <Action
                                        title="Refresh"
                                        icon={Icon.ArrowClockwise}
                                        shortcut={Keyboard.Shortcut.Common.Refresh}
                                        onAction={revalidate}
                                    />
                                </ActionPanel>
                            }
                        />
                    ))}
                </List.Section>
            )}
        </List>
    );
}
