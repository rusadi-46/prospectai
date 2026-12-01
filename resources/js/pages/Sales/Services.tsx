import { Head, router, useForm } from '@inertiajs/react';
import { Archive, ArchiveRestore, Pencil, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '@/components/prospectai/confirm-dialog';
import {
    Card,
    EmptyState,
    Page,
    PageHeader,
    btn,
    field,
    rupiah,
} from '@/components/prospectai/ui';
import { Select2 } from '@/components/select2';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Service = {
    id: number;
    code: string;
    name: string;
    category: string | null;
    description: string | null;
    billing_type: string;
    default_price: string | number;
    currency: string;
    is_active: boolean;
};

const BILLING = [
    { value: 'fixed', label: 'Fixed' },
    { value: 'hourly', label: 'Hourly' },
    { value: 'monthly', label: 'Monthly' },
    { value: 'custom', label: 'Custom' },
];

/** Create (no `service`) or edit one catalog item. The code is set once and then stays fixed. */
function ServiceDialog({
    open,
    onOpenChange,
    service,
    currency,
}: {
    open: boolean;
    onOpenChange: (o: boolean) => void;
    service: Service | null;
    currency: string;
}) {
    const editing = !!service;
    const [dialogEl, setDialogEl] = useState<HTMLElement | null>(null);
    const seed = {
        code: service?.code ?? '',
        name: service?.name ?? '',
        category: service?.category ?? '',
        description: service?.description ?? '',
        billing_type: service?.billing_type ?? 'fixed',
        default_price: String(service?.default_price ?? '0'),
        currency: service?.currency ?? currency,
    };
    const form = useForm(seed);
    useEffect(() => {
        if (open) {
            form.setData(seed);
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, service?.id]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
        if (editing) {
            form.transform(({ code: _code, ...rest }) => rest);
            form.patch(`/sales/services/${service!.id}`, done);
        } else {
            form.transform((d) => d);
            form.post('/sales/services', done);
        }
    };
    const err = (k: keyof typeof seed) =>
        form.errors[k] && <p className="mt-1 text-xs text-destructive">{form.errors[k]}</p>;
    const label = (t: string) => <label className="mb-1 block text-xs font-medium text-muted-foreground">{t}</label>;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent ref={setDialogEl}>
                <DialogHeader>
                    <DialogTitle>{editing ? 'Edit layanan' : 'Tambah layanan'}</DialogTitle>
                    <DialogDescription>
                        Perubahan harga hanya berlaku untuk proposal baru; proposal yang sudah dibuat tidak berubah.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
                    <div>
                        {label('Kode *')}
                        <input className={field} required disabled={editing} placeholder="mis. SEO-MONTHLY" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} />
                        {err('code')}
                    </div>
                    <div>
                        {label('Nama layanan *')}
                        <input className={field} required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        {err('name')}
                    </div>
                    <div>
                        {label('Kategori')}
                        <input className={field} value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} />
                    </div>
                    <div>
                        {label('Penagihan')}
                        <Select2
                            value={form.data.billing_type}
                            onChange={(v) => form.setData('billing_type', v || 'fixed')}
                            searchable={false}
                            dropdownParent={dialogEl}
                            options={BILLING}
                        />
                    </div>
                    <div className="sm:col-span-2">
                        {label('Harga default')}
                        <input className={field} type="number" min={0} step="1000" required value={form.data.default_price} onChange={(e) => form.setData('default_price', e.target.value)} />
                        {err('default_price')}
                    </div>
                    <div className="sm:col-span-2">
                        {label('Deskripsi')}
                        <textarea className={field.replace('h-9', 'h-24 py-2')} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </div>
                    <button className={btn('primary') + ' sm:col-span-2'} disabled={form.processing}>
                        {editing ? 'Simpan perubahan' : 'Simpan layanan'}
                    </button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Services({ services, currency }: { services: Service[]; currency: string }) {
    const [dialog, setDialog] = useState<{ open: boolean; service: Service | null }>({ open: false, service: null });
    const [archiving, setArchiving] = useState<Service | null>(null);

    return (
        <>
            <Head title="Service Catalog" />
            <Page>
                <PageHeader
                    eyebrow="Closing"
                    title="Service Catalog"
                    description="Reusable services and pricing for proposals."
                    actions={
                        <button className={btn('primary')} onClick={() => setDialog({ open: true, service: null })}>
                            <Plus className="size-4" /> Add service
                        </button>
                    }
                />
                {services.length === 0 ? (
                    <EmptyState title="Belum ada layanan" description="Tambahkan layanan dan harga agar proposal bisa terisi rincian harga." />
                ) : (
                    <Card className="[&>div]:p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-[0.9rem]">
                                <thead className="eyebrow border-b bg-muted/40">
                                    <tr>
                                        <th className="px-3 py-3 font-semibold sm:px-5">Service</th>
                                        <th className="hidden px-5 py-3 font-semibold sm:table-cell">Category</th>
                                        <th className="hidden px-5 py-3 font-semibold sm:table-cell">Billing</th>
                                        <th className="px-2 py-3 text-right font-semibold sm:px-5">Default price</th>
                                        <th className="hidden px-5 py-3 font-semibold sm:table-cell">Status</th>
                                        <th className="px-2 py-3 text-right font-semibold sm:w-28 sm:px-3">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {services.map((s) => (
                                        <tr key={s.id} className={s.is_active ? 'hover:bg-muted/30' : 'bg-muted/20 text-muted-foreground'}>
                                            <td className="px-3 py-4 sm:px-5">
                                                <div className="font-medium">{s.name}</div>
                                                <div className="text-xs break-all text-muted-foreground">{s.code}</div>
                                                {/* Layar kecil: kolom yang disembunyikan diringkas di bawah nama. */}
                                                <div className="mt-1 flex flex-wrap gap-x-2 text-xs text-muted-foreground sm:hidden">
                                                    {s.category && <span>{s.category}</span>}
                                                    <span className="capitalize">{s.billing_type}</span>
                                                    <span>{s.is_active ? 'Active' : 'Archived'}</span>
                                                </div>
                                            </td>
                                            <td className="hidden px-5 py-4 sm:table-cell">{s.category || '—'}</td>
                                            <td className="hidden px-5 py-4 capitalize sm:table-cell">{s.billing_type}</td>
                                            <td className="px-2 py-4 text-right whitespace-nowrap tabular-nums sm:px-5">{rupiah(s.default_price)}</td>
                                            <td className="hidden px-5 py-4 sm:table-cell">{s.is_active ? 'Active' : 'Archived'}</td>
                                            <td className="px-2 py-4 sm:px-3">
                                                <div className="flex flex-col items-end gap-1 sm:flex-row sm:justify-end">
                                                    <button type="button" title="Edit layanan" aria-label={`Edit ${s.name}`} className="rounded-md p-2 text-muted-foreground hover:bg-accent hover:text-foreground" onClick={() => setDialog({ open: true, service: s })}>
                                                        <Pencil className="size-4" />
                                                    </button>
                                                    {s.is_active ? (
                                                        <button type="button" title="Arsipkan" aria-label={`Arsipkan ${s.name}`} className="rounded-md p-2 text-muted-foreground hover:bg-destructive/10 hover:text-destructive" onClick={() => setArchiving(s)}>
                                                            <Archive className="size-4" />
                                                        </button>
                                                    ) : (
                                                        <button type="button" title="Aktifkan kembali" aria-label={`Aktifkan ${s.name}`} className="rounded-md p-2 text-muted-foreground hover:bg-accent hover:text-foreground" onClick={() => router.patch(`/sales/services/${s.id}`, { is_active: true }, { preserveScroll: true })}>
                                                            <ArchiveRestore className="size-4" />
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}
                <ServiceDialog open={dialog.open} onOpenChange={(o) => setDialog((d) => ({ ...d, open: o }))} service={dialog.service} currency={currency} />
                <ConfirmDialog
                    open={!!archiving}
                    onOpenChange={(o) => !o && setArchiving(null)}
                    title={`Arsipkan “${archiving?.name ?? ''}”?`}
                    description="Layanan tidak muncul lagi saat menyusun proposal baru. Proposal lama yang memakainya tidak berubah, dan layanan bisa diaktifkan kembali."
                    confirmLabel="Arsipkan"
                    onConfirm={() => {
                        if (archiving) router.delete(`/sales/services/${archiving.id}`, { preserveScroll: true, onFinish: () => setArchiving(null) });
                    }}
                />
            </Page>
        </>
    );
}

Services.layout = { breadcrumbs: [{ title: 'Services', href: '/sales/services' }] };
