import type { RequestPayload, VisitOptions } from '@inertiajs/core';
import {
    ArrowDown,
    ArrowUp,
    Merge,
    Plus,
    Scissors,
    Trash2,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { EsvNotice } from '@/components/esv-notice';
import InputError from '@/components/input-error';
import { errorProps } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useLeaveWarning } from '@/hooks/use-leave-warning';

export type DraftUnit = {
    key: number;
    id?: number;
    prompt: string;
    recitation_text: string;
    // What's saved now. Only an item with history can be reset.
    saved_text?: string;
    scheduled: boolean;
    reset_schedule: boolean;
};

export type DraftSection = {
    key: number;
    id?: number;
    title: string;
    units: DraftUnit[];
};

let lastKey = 0;
const nextKey = () => ++lastKey;

export function draftUnit(unit: {
    id?: number;
    prompt?: string | null;
    recitation_text: string;
    scheduled?: boolean;
}): DraftUnit {
    return {
        key: nextKey(),
        id: unit.id,
        prompt: unit.prompt ?? '',
        recitation_text: unit.recitation_text,
        saved_text: unit.id === undefined ? undefined : unit.recitation_text,
        scheduled: unit.scheduled ?? false,
        reset_schedule: false,
    };
}

export function draftSection(section: {
    id?: number;
    title: string | null;
    units: Parameters<typeof draftUnit>[0][];
}): DraftSection {
    return {
        key: nextKey(),
        id: section.id,
        title: section.title ?? '',
        units: section.units.map(draftUnit),
    };
}

function textChanged(unit: DraftUnit) {
    return (
        unit.saved_text !== undefined &&
        unit.saved_text !== unit.recitation_text
    );
}

// What would be saved, to tell whether anything has changed.
function snapshot(title: string, sections: DraftSection[]) {
    return JSON.stringify([
        title,
        sections.map((section) => [
            section.title,
            section.units.map((unit) => [
                unit.id,
                unit.prompt,
                unit.recitation_text,
                unit.reset_schedule,
            ]),
        ]),
    ]);
}

export function DocumentEditor({
    title,
    onTitleChange,
    sections,
    onSectionsChange,
    submit,
    onBack,
    backLabel,
    isNew = false,
}: {
    title: string;
    onTitleChange: (title: string) => void;
    sections: DraftSection[];
    onSectionsChange: (sections: DraftSection[]) => void;
    submit: (data: RequestPayload, options: VisitOptions) => void;
    onBack: () => void;
    backLabel: string;
    /** Nothing has been saved yet, so leaving always loses something. */
    isNew?: boolean;
}) {
    const [original] = useState(() => snapshot(title, sections));
    const changed = snapshot(title, sections) !== original;
    useLeaveWarning(
        isNew || changed,
        'Leave without saving? Your changes will be lost.',
    );

    // For undoing a delete after other edits.
    const latest = useRef(sections);

    useEffect(() => {
        latest.current = sections;
    }, [sections]);

    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const updateUnits = (sectionKey: number, units: DraftUnit[]) => {
        onSectionsChange(
            sections
                .map((section) =>
                    section.key === sectionKey
                        ? { ...section, units }
                        : section,
                )
                .filter((section) => section.units.length > 0),
        );
        setErrors({});
    };

    const move = (section: DraftSection, from: number, to: number) => {
        const units = [...section.units];
        const [unit] = units.splice(from, 1);

        units.splice(to, 0, unit);
        updateUnits(section.key, units);
    };

    const remove = (section: DraftSection, sectionIndex: number, u: number) => {
        const unit = section.units[u];

        updateUnits(
            section.key,
            section.units.filter((other) => other.key !== unit.key),
        );

        toast('Item deleted.', {
            action: {
                label: 'Undo',
                onClick: () => {
                    const current = latest.current;
                    const exists = current.some(
                        (other) => other.key === section.key,
                    );

                    onSectionsChange(
                        exists
                            ? current.map((other) =>
                                  other.key === section.key
                                      ? {
                                            ...other,
                                            units: other.units.toSpliced(
                                                u,
                                                0,
                                                unit,
                                            ),
                                        }
                                      : other,
                              )
                            : // It was the section's last item.
                              current.toSpliced(sectionIndex, 0, {
                                  ...section,
                                  units: [unit],
                              }),
                    );
                    setErrors({});
                },
            },
        });
    };

    const goBack = () => {
        if (
            !isNew ||
            !changed ||
            window.confirm('Go back? Your changes to these items will be lost.')
        ) {
            onBack();
        }
    };

    // Errors with a place of their own are shown there.
    const otherErrors = Object.entries(errors)
        .filter(
            ([key]) =>
                key !== 'title' &&
                !/^sections\.\d+\.(title|units\.\d+\.(prompt|recitation_text))$/.test(
                    key,
                ),
        )
        .map(([, message]) => message);

    const save = () => {
        submit(
            {
                title,
                sections: sections.map((section) => ({
                    id: section.id ?? null,
                    title: section.title || null,
                    units: section.units.map((unit) => ({
                        id: unit.id ?? null,
                        prompt: unit.prompt || null,
                        recitation_text: unit.recitation_text,
                        reset_schedule:
                            textChanged(unit) && unit.reset_schedule,
                    })),
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (formErrors) => setErrors(formErrors),
            },
        );
    };

    const total = sections.reduce(
        (count, section) => count + section.units.length,
        0,
    );

    return (
        <div className="space-y-6">
            <div className="grid gap-2">
                <Label htmlFor="title">Title</Label>
                <Input
                    id="title"
                    {...errorProps('title', errors.title)}
                    value={title}
                    onChange={(event) => onTitleChange(event.target.value)}
                    placeholder="Westminster Shorter Catechism"
                />
                <InputError id="title-error" message={errors.title} />
                <p className="text-sm text-muted-foreground">
                    If it’s ESV text, put “ESV” in the title to show its
                    copyright notice.
                </p>
            </div>

            {sections.length === 0 && (
                <div className="rounded-lg border border-dashed p-6 text-center text-muted-foreground">
                    Nothing to save yet. Go back and add some text.
                </div>
            )}

            {sections.map((section, s) => (
                <section key={section.key} className="space-y-3">
                    {(sections.length > 1 || section.title) && (
                        <Input
                            aria-label="Section title"
                            value={section.title}
                            onChange={(event) =>
                                onSectionsChange(
                                    sections.map((other) =>
                                        other.key === section.key
                                            ? {
                                                  ...other,
                                                  title: event.target.value,
                                              }
                                            : other,
                                    ),
                                )
                            }
                            placeholder="Section title"
                            className="font-semibold"
                        />
                    )}
                    <InputError message={errors[`sections.${s}.title`]} />

                    {section.units.map((unit, u) => (
                        <UnitEditor
                            key={unit.key}
                            unit={unit}
                            number={u + 1}
                            error={
                                errors[
                                    `sections.${s}.units.${u}.recitation_text`
                                ]
                            }
                            promptError={
                                errors[`sections.${s}.units.${u}.prompt`]
                            }
                            canMoveUp={u > 0}
                            onMove={(by) => move(section, u, u + by)}
                            canMerge={u < section.units.length - 1}
                            onChange={(changed) =>
                                updateUnits(
                                    section.key,
                                    section.units.map((other) =>
                                        other.key === unit.key
                                            ? changed
                                            : other,
                                    ),
                                )
                            }
                            onDelete={() => remove(section, s, u)}
                            onSplit={(before, after) =>
                                updateUnits(
                                    section.key,
                                    section.units.flatMap((other) =>
                                        other.key === unit.key
                                            ? [
                                                  draftUnit({
                                                      prompt: unit.prompt,
                                                      recitation_text: before,
                                                  }),
                                                  draftUnit({
                                                      recitation_text: after,
                                                  }),
                                              ]
                                            : [other],
                                    ),
                                )
                            }
                            onMerge={() => {
                                const next = section.units[u + 1];

                                updateUnits(
                                    section.key,
                                    section.units
                                        .filter(
                                            (other) => other.key !== next.key,
                                        )
                                        .map((other) =>
                                            other.key === unit.key
                                                ? draftUnit({
                                                      prompt:
                                                          unit.prompt ||
                                                          next.prompt,
                                                      recitation_text:
                                                          `${unit.recitation_text} ${next.recitation_text}`.trim(),
                                                  })
                                                : other,
                                        ),
                                );
                            }}
                        />
                    ))}

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            updateUnits(section.key, [
                                ...section.units,
                                draftUnit({ recitation_text: '' }),
                            ])
                        }
                    >
                        <Plus />
                        Add item
                    </Button>
                </section>
            ))}

            {[...new Set(otherErrors)].map((message) => (
                <InputError key={message} message={message} />
            ))}

            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="button"
                    disabled={processing || total === 0}
                    onClick={save}
                >
                    Save {total} {total === 1 ? 'item' : 'items'}
                </Button>
                <Button type="button" variant="outline" onClick={goBack}>
                    {backLabel}
                </Button>
            </div>

            {/* Matches Document::isEsv(). */}
            {/\bESV\b/i.test(title) && <EsvNotice />}
        </div>
    );
}

function UnitEditor({
    unit,
    number,
    error,
    promptError,
    canMoveUp,
    canMerge,
    onChange,
    onDelete,
    onMove,
    onSplit,
    onMerge,
}: {
    unit: DraftUnit;
    number: number;
    error?: string;
    promptError?: string;
    canMoveUp: boolean;
    canMerge: boolean;
    onChange: (unit: DraftUnit) => void;
    onDelete: () => void;
    onMove: (by: 1 | -1) => void;
    onSplit: (before: string, after: string) => void;
    onMerge: () => void;
}) {
    const textarea = useRef<HTMLTextAreaElement>(null);
    const [splitError, setSplitError] = useState(false);

    const split = () => {
        const position = textarea.current?.selectionStart ?? 0;
        const before = unit.recitation_text.slice(0, position).trim();
        const after = unit.recitation_text.slice(position).trim();

        if (before === '' || after === '') {
            setSplitError(true);

            return;
        }

        setSplitError(false);
        onSplit(before, after);
    };

    return (
        <div className="grid gap-2 rounded-lg border bg-card p-4">
            <Input
                aria-label={`Prompt for item ${number}`}
                {...errorProps(`prompt-${unit.key}`, promptError)}
                value={unit.prompt}
                onChange={(event) =>
                    onChange({ ...unit, prompt: event.target.value })
                }
                placeholder="Prompt (optional), shown before you recite"
            />
            <InputError id={`prompt-${unit.key}-error`} message={promptError} />
            <Textarea
                ref={textarea}
                aria-label={`Text to recite for item ${number}`}
                {...errorProps(`text-${unit.key}`, error)}
                value={unit.recitation_text}
                onChange={(event) =>
                    onChange({ ...unit, recitation_text: event.target.value })
                }
                rows={3}
                className="font-scripture text-base md:text-base"
            />
            <InputError id={`text-${unit.key}-error`} message={error} />
            {unit.scheduled && textChanged(unit) && (
                <div className="flex items-start gap-3 rounded-md bg-muted p-3">
                    <Checkbox
                        id={`reset-${unit.key}`}
                        checked={unit.reset_schedule}
                        onCheckedChange={(checked) =>
                            onChange({
                                ...unit,
                                reset_schedule: checked === true,
                            })
                        }
                        className="mt-0.5"
                    />
                    <div className="grid gap-1">
                        <Label htmlFor={`reset-${unit.key}`}>
                            Reset schedule
                        </Label>
                        <p className="text-sm text-muted-foreground">
                            For a big change. This item starts fresh on its next
                            recitation. Past recitations are kept.
                        </p>
                    </div>
                </div>
            )}
            {splitError && (
                <p className="text-sm text-muted-foreground">
                    Click in the text where the new item should start, then
                    press Split.
                </p>
            )}
            <div className="flex flex-wrap gap-1">
                {/* Keep the textarea's cursor when pressing Split. */}
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={split}
                >
                    <Scissors />
                    Split
                </Button>
                {canMerge && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={onMerge}
                    >
                        <Merge />
                        Merge with next
                    </Button>
                )}
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    aria-label={`Move item ${number} up`}
                    disabled={!canMoveUp}
                    onClick={() => onMove(-1)}
                >
                    <ArrowUp />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    aria-label={`Move item ${number} down`}
                    // There's a next item to merge with, or to move past.
                    disabled={!canMerge}
                    onClick={() => onMove(1)}
                >
                    <ArrowDown />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="ml-auto"
                    onClick={onDelete}
                >
                    <Trash2 />
                    Delete
                </Button>
            </div>
        </div>
    );
}
