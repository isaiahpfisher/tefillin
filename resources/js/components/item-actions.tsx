import { router } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';
import { useState } from 'react';
import LibraryItemController from '@/actions/App/Http/Controllers/LibraryItemController';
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

export type ItemType = 'unit' | 'passage' | 'document';

const includes: Record<ItemType, string> = {
    unit: '',
    passage: ' and its verses',
    document: ' and all of its items',
};

export function ItemActions({
    type,
    id,
    label,
}: {
    type: ItemType;
    id: number;
    label: string;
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
                        aria-label={`More actions for ${label}`}
                        className="size-8 text-muted-foreground"
                    >
                        <MoreHorizontal className="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        onSelect={() =>
                            router.post(
                                LibraryItemController.archive.url([type, id]),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Archive
                    </DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => setConfirming(true)}>
                        Delete…
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <DeleteItemDialog
                type={type}
                id={id}
                label={label}
                open={confirming}
                onOpenChange={setConfirming}
            />
        </>
    );
}

export function DeleteItemDialog({
    type,
    id,
    label,
    open,
    onOpenChange,
}: {
    type: ItemType;
    id: number;
    label: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>Delete {label}?</DialogTitle>
                <DialogDescription>
                    This permanently deletes {label}
                    {includes[type]}, with its schedule and every past
                    recitation. It can’t be undone. To keep the history, archive
                    it instead.
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        onClick={() =>
                            router.delete(
                                LibraryItemController.destroy.url([type, id]),
                                { preserveScroll: true },
                            )
                        }
                    >
                        Delete
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
