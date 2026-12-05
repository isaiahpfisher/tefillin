import { router } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

// A "…" menu with a few links, and removing the thing from the library when
// it can be removed from here.
export function ItemActions({
    label,
    removeUrl,
    removeWhat,
    children,
}: {
    label: string;
    /** Where to send DELETE, if it can be removed from here. */
    removeUrl?: string;
    /** What goes with it, such as "its 6 verses". */
    removeWhat?: string;
    /** Menu items shown before Remove. */
    children?: ReactNode;
}) {
    const [confirming, setConfirming] = useState(false);

    return (
        <>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`More for ${label}`}
                        className="size-8 text-muted-foreground"
                    >
                        <MoreHorizontal className="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {children}
                    {removeUrl && (
                        <DropdownMenuItem onSelect={() => setConfirming(true)}>
                            Remove from library…
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            {removeUrl && (
                <RemoveDialog
                    label={label}
                    url={removeUrl}
                    what={removeWhat}
                    open={confirming}
                    onOpenChange={setConfirming}
                />
            )}
        </>
    );
}

export function RemoveDialog({
    label,
    url,
    what,
    open,
    onOpenChange,
}: {
    label: string;
    url: string;
    what?: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>Remove {label}?</DialogTitle>
                <DialogDescription>
                    This removes {label}
                    {what ? ` and ${what}` : ''} from your library, with the
                    schedule and every past recitation. It can’t be undone.
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        onClick={() =>
                            router.delete(url, { preserveScroll: true })
                        }
                    >
                        Remove
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
