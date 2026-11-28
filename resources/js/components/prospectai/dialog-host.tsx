import { CircleAlert, Info } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { btn, field } from '@/components/prospectai/ui';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { subscribeDialogs } from '@/lib/dialogs';
import type { DialogRequest } from '@/lib/dialogs';

/** Renders requests from lib/dialogs one at a time, in the app's own dialog style. */
export function DialogHost() {
    const [queue, setQueue] = useState<DialogRequest[]>([]);
    const [text, setText] = useState('');
    const current = queue[0];
    const settled = useRef(false);

    useEffect(() => {
        subscribeDialogs((req) => setQueue((q) => [...q, req]));
        return () => subscribeDialogs(null);
    }, []);
    useEffect(() => {
        settled.current = false;
        setText('');
    }, [current]);

    if (!current) return null;

    // Resolve exactly once (closing via Esc/overlay counts as cancel), then show the next request.
    const finish = (value?: boolean | string | null) => {
        if (settled.current) return;
        settled.current = true;
        if (current.kind === 'notice') current.resolve();
        else if (current.kind === 'confirm') current.resolve(value === true);
        else current.resolve(typeof value === 'string' ? value : null);
        setQueue((q) => q.slice(1));
    };

    const isError = current.kind === 'notice' && current.tone === 'error';

    return (
        <Dialog open onOpenChange={(o) => !o && finish(current.kind === 'prompt' ? null : false)}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        {current.kind === 'notice' && (isError ? <CircleAlert className="size-5 text-destructive" /> : <Info className="size-5 text-muted-foreground" />)}
                        {current.title}
                    </DialogTitle>
                    {current.message && <DialogDescription className="whitespace-pre-line">{current.message}</DialogDescription>}
                </DialogHeader>

                {current.kind === 'prompt' && (
                    <textarea
                        autoFocus
                        rows={3}
                        className={field.replace('h-9', 'py-2') + ' w-full'}
                        placeholder={current.placeholder}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                    />
                )}

                <div className="flex justify-end gap-2 pt-2">
                    {current.kind === 'notice' ? (
                        <button type="button" autoFocus className={btn('primary')} onClick={() => finish()}>
                            Mengerti
                        </button>
                    ) : (
                        <>
                            <button type="button" className={btn('ghost')} onClick={() => finish(current.kind === 'prompt' ? null : false)}>
                                Batal
                            </button>
                            <button
                                type="button"
                                autoFocus={current.kind === 'confirm'}
                                className={btn(current.kind === 'confirm' && current.danger ? 'danger' : 'primary')}
                                onClick={() => finish(current.kind === 'prompt' ? text : true)}
                            >
                                {current.confirmLabel}
                            </button>
                        </>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
