/**
 * Promise-based replacements for window.alert / confirm / prompt. Call from anywhere (event handlers, async code);
 * <DialogHost /> (mounted once in app.tsx) renders them with the app's own dialog design.
 */
export type DialogRequest =
    | { kind: 'notice'; title: string; message: string; tone: 'error' | 'info'; resolve: () => void }
    | { kind: 'confirm'; title: string; message?: string; confirmLabel: string; danger: boolean; resolve: (ok: boolean) => void }
    | { kind: 'prompt'; title: string; message?: string; placeholder?: string; confirmLabel: string; resolve: (value: string | null) => void };

let listener: ((req: DialogRequest) => void) | null = null;

export function subscribeDialogs(fn: ((req: DialogRequest) => void) | null) {
    listener = fn;
}

function open<T>(build: (resolve: (v: T) => void) => DialogRequest, fallback: T): Promise<T> {
    return new Promise<T>((resolve) => {
        if (!listener) return resolve(fallback); // host not mounted: fail safe (never confirm by default)
        listener(build(resolve));
    });
}

export const showError = (message: string, title = 'Terjadi kesalahan') =>
    open<void>((resolve) => ({ kind: 'notice', title, message, tone: 'error', resolve }), undefined);

export const showInfo = (message: string, title = 'Informasi') =>
    open<void>((resolve) => ({ kind: 'notice', title, message, tone: 'info', resolve }), undefined);

export const confirmAction = (o: { title: string; message?: string; confirmLabel?: string; danger?: boolean }) =>
    open<boolean>((resolve) => ({ kind: 'confirm', title: o.title, message: o.message, confirmLabel: o.confirmLabel ?? 'Lanjutkan', danger: o.danger ?? false, resolve }), false);

/** Resolves to the entered text (possibly empty), or null if cancelled. */
export const promptText = (o: { title: string; message?: string; placeholder?: string; confirmLabel?: string }) =>
    open<string | null>((resolve) => ({ kind: 'prompt', title: o.title, message: o.message, placeholder: o.placeholder, confirmLabel: o.confirmLabel ?? 'Simpan', resolve }), null);
