import { useEffect, useRef, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

/**
 * A dialog that holds one small form. The confirm button names the action;
 * the dialog stays open on a refusal so the reason can be read and fixed.
 */
export function ActionDialog({
    open,
    onOpenChange,
    title,
    description,
    confirm,
    onConfirm,
    processing,
    destructive,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: ReactNode;
    confirm: string;
    onConfirm: () => void;
    processing?: boolean;
    destructive?: boolean;
    children?: ReactNode;
}) {
    // Remember what had focus before the dialog opened, and put focus back
    // there when it closes, even when the caller unmounts the dialog.
    const returnTo = useRef<HTMLElement | null>(null);
    if (open && returnTo.current === null && typeof document !== 'undefined') {
        returnTo.current = document.activeElement as HTMLElement | null;
    }
    const restore = () => {
        const target = returnTo.current;
        returnTo.current = null;
        if (target?.isConnected) {
            requestAnimationFrame(() => target.focus());
        }
    };
    useEffect(() => restore, []);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) restore();
                onOpenChange(next);
            }}
        >
            <DialogContent
                className="sm:max-w-md"
                onCloseAutoFocus={(event) => event.preventDefault()}
            >
                <form
                    className="grid gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        onConfirm();
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        {description && (
                            <DialogDescription>{description}</DialogDescription>
                        )}
                    </DialogHeader>
                    {children}
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Keep as it is
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            variant={destructive ? 'destructive' : 'default'}
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            {confirm}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
