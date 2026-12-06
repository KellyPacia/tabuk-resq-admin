import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export type TemporaryPassword = {
    name: string;
    password: string;
};

export default function TemporaryPasswordDialog({
    value,
    onClose,
}: {
    value: TemporaryPassword | null;
    onClose: () => void;
}) {
    const [copied, setCopied] = useState(false);
    const copiedTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        setCopied(false);
    }, [value]);

    useEffect(() => {
        return () => {
            if (copiedTimer.current) {
                clearTimeout(copiedTimer.current);
            }
        };
    }, []);

    const copy = async () => {
        if (!value) {
            return;
        }

        try {
            await navigator.clipboard.writeText(value.password);
            setCopied(true);

            if (copiedTimer.current) {
                clearTimeout(copiedTimer.current);
            }

            copiedTimer.current = setTimeout(() => setCopied(false), 2000);
        } catch {
            // Clipboard access can be blocked (for example on plain http);
            // the password is still readable and selectable in the dialog.
            setCopied(false);
        }
    };

    return (
        <Dialog open={value !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Temporary password</DialogTitle>
                    <DialogDescription>
                        Give this to {value?.name}. It is shown only once, and
                        they must choose a new password after signing in.
                    </DialogDescription>
                </DialogHeader>

                <div className="rounded-md border bg-muted px-4 py-4 text-center font-mono text-2xl font-semibold tracking-[0.35em] tabular-nums select-all">
                    {value?.password}
                </div>

                <p className="text-xs text-muted-foreground">
                    Ten digits, no letters — easy to read out or type on a
                    phone.
                </p>

                <DialogFooter className="gap-2">
                    <Button variant="secondary" onClick={onClose}>
                        Done
                    </Button>
                    <Button onClick={copy}>{copied ? 'Copied' : 'Copy'}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
