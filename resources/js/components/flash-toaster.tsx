import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';

type Shared = {
    notice?: { success?: string | null; error?: string | null };
    errors?: Record<string, string>;
};

/** Surfaces ->with('success'|'error') flashes and server-side validation errors as toasts. */
export function FlashToaster() {
    const { notice, errors } = usePage<Shared>().props;
    const firstError = errors ? Object.values(errors)[0] : undefined;

    useEffect(() => {
        if (notice?.success) toast.success(notice.success);
    }, [notice?.success]);
    useEffect(() => {
        if (notice?.error) toast.error(notice.error);
    }, [notice?.error]);
    useEffect(() => {
        if (firstError) toast.error(firstError);
    }, [firstError]);

    return null;
}
