// Changes to how a custom text's items are grouped. An item keeps its identity
// when it changes sections, so it keeps its schedule and history. Sections
// can't be empty.

type Section<Unit> = { title: string; units: Unit[] };

/** Where an item lands when moved by one, or null if it can't be moved. */
function destination<Unit>(
    sections: Section<Unit>[],
    s: number,
    u: number,
    by: 1 | -1,
): { section: number; index: number } | null {
    const { units } = sections[s];

    if (u + by >= 0 && u + by < units.length) {
        return { section: s, index: u + by };
    }

    const neighbor = sections[s + by];

    // Moving a section's only item would remove the section and its title.
    if (neighbor === undefined || units.length === 1) {
        return null;
    }

    return { section: s + by, index: by === 1 ? 0 : neighbor.units.length };
}

export function canMoveItem<Unit>(
    sections: Section<Unit>[],
    s: number,
    u: number,
    by: 1 | -1,
): boolean {
    return destination(sections, s, u, by) !== null;
}

/** Move an item past the one next to it, or into the section next to it. */
export function moveItem<Unit, S extends Section<Unit>>(
    sections: S[],
    s: number,
    u: number,
    by: 1 | -1,
): S[] {
    const to = destination(sections, s, u, by);

    if (to === null) {
        return sections;
    }

    const moved = sections[s].units[u];
    const without = sections.with(s, {
        ...sections[s],
        units: sections[s].units.toSpliced(u, 1),
    });

    return without.with(to.section, {
        ...without[to.section],
        units: without[to.section].units.toSpliced(to.index, 0, moved),
    });
}

/** Put an item, and those after it in its section, in a section of their own. */
export function startSection<Unit, S extends Section<Unit>>(
    sections: S[],
    s: number,
    u: number,
    create: (units: Unit[]) => S,
): S[] {
    const section = sections[s];

    if (u === 0) {
        return sections;
    }

    return sections.toSpliced(
        s,
        1,
        { ...section, units: section.units.slice(0, u) },
        create(section.units.slice(u)),
    );
}

/** Add a section's items to the end of the section above it, which keeps its title. */
export function combineWithAbove<Unit, S extends Section<Unit>>(
    sections: S[],
    s: number,
): S[] {
    if (s === 0) {
        return sections;
    }

    const above = sections[s - 1];

    return sections.toSpliced(s - 1, 2, {
        ...above,
        units: [...above.units, ...sections[s].units],
    });
}
