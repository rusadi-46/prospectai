import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { btn, field } from '@/components/prospectai/ui';
import { Select2 } from '@/components/select2';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

export type EditableLead = {
    id: number;
    business_name: string;
    website_url: string | null;
    category: string | null;
    email: string | null;
    phone: string | null;
    city: string | null;
    country?: string | null;
    address?: string | null;
    source_metadata?: { crawl_engine?: string; [key: string]: unknown } | null;
};

type Field = 'business_name' | 'website_url' | 'category' | 'city' | 'phone' | 'email';

/** Create (no `lead`) or edit (with `lead`) in one dialog, so both flows validate and look the same. */
export function LeadFormDialog({
    open,
    onOpenChange,
    lead,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    lead?: EditableLead | null;
}) {
    const editing = !!lead;
    const initial = {
        business_name: lead?.business_name ?? '',
        website_url: lead?.website_url ?? '',
        category: lead?.category ?? '',
        email: lead?.email ?? '',
        phone: lead?.phone ?? '',
        city: lead?.city ?? '',
        country: lead?.country ?? 'Indonesia',
        crawl_engine: lead?.source_metadata?.crawl_engine ?? '',
    };
    const form = useForm(initial);
    const [dialogEl, setDialogEl] = useState<HTMLElement | null>(null);

    // Re-seed whenever the dialog opens for a (different) lead.
    useEffect(() => {
        if (open) {
            form.setData(initial);
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, lead?.id]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const payload = (d: typeof initial) => ({
            ...d,
            website_url: d.website_url || null,
            category: d.category || null,
            email: d.email || null,
            phone: d.phone || null,
            city: d.city || null,
            crawl_engine: d.crawl_engine || null,
        });
        form.transform(payload);
        const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
        if (editing) form.put(`/leads/${lead!.id}`, done);
        else form.post('/leads', { ...done, onSuccess: () => { form.reset(); onOpenChange(false); } });
    };

    const input = (name: Field, label: string, required = false) => (
        <div>
            <label className="mb-1 block text-xs font-medium text-muted-foreground">{label}</label>
            <input
                className={field}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                required={required}
            />
            {form.errors[name] && <p className="mt-1 text-xs text-destructive">{form.errors[name]}</p>}
        </div>
    );

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent ref={setDialogEl}>
                <DialogHeader>
                    <DialogTitle>{editing ? 'Edit lead' : 'Tambah lead'}</DialogTitle>
                    <DialogDescription>
                        {editing
                            ? 'Perubahan website mengosongkan status audit; jalankan audit ulang setelahnya.'
                            : 'Isi yang Anda tahu. Skor dihitung otomatis.'}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
                    <div className="sm:col-span-2">{input('business_name', 'Nama bisnis *', true)}</div>
                    <div className="sm:col-span-2">{input('website_url', 'Website (https://…)')}</div>
                    {input('category', 'Kategori')}
                    {input('city', 'Kota')}
                    {input('phone', 'Telepon / WhatsApp')}
                    {input('email', 'Email')}
                    {editing && (
                        <div className="sm:col-span-2">
                            <label className="mb-1 block text-xs font-medium text-muted-foreground">Mesin crawl</label>
                            <Select2
                                value={form.data.crawl_engine}
                                onChange={(v) => form.setData('crawl_engine', v)}
                                placeholder="Ikuti bawaan sistem"
                                clearable
                                searchable={false}
                                dropdownParent={dialogEl}
                                options={[
                                    { value: 'builtin', label: 'Bawaan (ringan, berurutan)' },
                                    { value: 'spatie', label: 'Spatie Crawler (paralel)' },
                                ]}
                            />
                        </div>
                    )}
                    <button className={btn('primary') + ' sm:col-span-2'} disabled={form.processing}>
                        Simpan
                    </button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
