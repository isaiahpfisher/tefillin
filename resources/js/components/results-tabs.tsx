import { useId, useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode } from 'react';
import { cn } from '@/lib/utils';

// One tab for each verse or card of a result, and the part of the result it
// shows. Arrow keys, Home, and End move between tabs, as in any tab list.
export function ResultTabs<T>({
    label,
    items,
    tab,
    panel,
    className,
    panelClassName,
}: {
    label: string;
    items: T[];
    tab: (item: T, index: number) => ReactNode;
    panel: (item: T, index: number) => ReactNode;
    className?: string;
    panelClassName?: string;
}) {
    const id = useId();
    const [selected, setSelected] = useState(0);
    const tabs = useRef<Array<HTMLButtonElement | null>>([]);

    const select = (index: number) => {
        setSelected(index);
        tabs.current[index]?.focus();
    };

    const onKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
        const last = items.length - 1;
        const to = {
            ArrowRight: selected === last ? 0 : selected + 1,
            ArrowLeft: selected === 0 ? last : selected - 1,
            Home: 0,
            End: last,
        }[event.key];

        if (to !== undefined) {
            event.preventDefault();
            select(to);
        }
    };

    return (
        <div className={className}>
            <div
                role="tablist"
                aria-label={label}
                className="flex flex-wrap gap-1.5"
            >
                {items.map((item, index) => (
                    <button
                        key={index}
                        ref={(element) => {
                            tabs.current[index] = element;
                        }}
                        type="button"
                        role="tab"
                        id={`${id}-tab-${index}`}
                        aria-selected={index === selected}
                        aria-controls={`${id}-panel-${index}`}
                        tabIndex={index === selected ? 0 : -1}
                        onClick={() => setSelected(index)}
                        onKeyDown={onKeyDown}
                        className={cn(
                            'flex items-baseline gap-2 rounded-sm border px-3 py-1.5 text-sm transition-colors outline-none hover:bg-accent hover:text-accent-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                            index === selected
                                ? 'border-foreground bg-card font-semibold text-foreground'
                                : 'bg-transparent text-muted-foreground',
                        )}
                    >
                        {tab(item, index)}
                    </button>
                ))}
            </div>
            {items.map((item, index) => (
                <div
                    key={index}
                    role="tabpanel"
                    id={`${id}-panel-${index}`}
                    aria-labelledby={`${id}-tab-${index}`}
                    hidden={index !== selected}
                    tabIndex={0}
                    className={cn(
                        'rounded-lg outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                        panelClassName,
                    )}
                >
                    {panel(item, index)}
                </div>
            ))}
        </div>
    );
}
