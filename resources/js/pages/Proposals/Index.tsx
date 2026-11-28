import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileUp, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '@/components/prospectai/confirm-dialog';
import {
    Card,
    EmptyState,
    Page,
    PageHeader,
    StatusPill,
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

type P = {
    id: number;
    proposal_number: string;
    title: string;
    status: string;
    total_amount: string;
    currency: string;
    created_at: string;
    has_attachment?: boolean;
    lead?: { id: number; business_name: string };
};

function UploadDialog({
    open,
    onOpenChange,
    leads,
    limitMb,
}: {
    open: boolean;
    onOpenChange: (o: boolean) => void;
    leads: { id: number; business_name: string }[];
    limitMb: number;
}) {
    const [dialogEl, setDialogEl] = useState<HTMLElement | null>(null);
    const form = useForm<{ lead_id: string; title: string; file: File | null }>({
        lead_id: '',
        title: '',
        file: null,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/proposals/upload', {
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent ref={setDialogEl}>
                <DialogHeader>
                    <DialogTitle>Unggah proposal</DialogTitle>
                    <DialogDescription>
                        Simpan proposal buatan sendiri sebagai draf untuk sebuah lead. Anda tetap perlu menyetujuinya sebelum dikirim.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-3">
                    <div>
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Lead *</label>
                        <Select2
                            value={form.data.lead_id}
                            onChange={(v) => form.setData('lead_id', v)}
                            placeholder="Pilih lead"
                            dropdownParent={dialogEl}
                            options={leads.map((l) => ({ value: l.id, label: l.business_name }))}
                        />
                        {form.errors.lead_id && <p className="mt-1 text-xs text-destructive">{form.errors.lead_id}</p>}
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Judul *</label>
                        <input className={field} required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                        {form.errors.title && <p className="mt-1 text-xs text-destructive">{form.errors.title}</p>}
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">
                            {`File (PDF, DOC(X), PPT(X), ODT · maks. ${limitMb} MB) *`}
                        </label>
                        <input
                            type="file"
                            required
                            accept=".pdf,.doc,.docx,.ppt,.pptx,.odt"
                            className="block w-full text-sm file:mr-3 file:rounded-md file:border file:bg-card file:px-3 file:py-1.5 file:text-sm"
                            onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                        />
                        {form.errors.file && <p className="mt-1 text-xs text-destructive">{form.errors.file}</p>}
                    </div>
                    <button className={btn('primary') + ' w-full'} disabled={form.processing || !form.data.lead_id}>
                        {form.processing ? 'Mengunggah…' : 'Unggah'}
                    </button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Index({
    proposals,
    leads,
    uploadLimitMb,
}: {
    proposals: {
        data: P[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    leads: { id: number; business_name: string }[];
    uploadLimitMb: number;
}) {
    const [uploadOpen, setUploadOpen] = useState(false);
    const [deleting, setDeleting] = useState<P | null>(null);

    return (
        <>
            <Head title="Proposals" />
            <Page>
                <PageHeader
                    eyebrow="Closing"
                    title="Proposals"
                    description="Draft penawaran. Tinjau dan setujui sebelum dikirim ke calon klien."
                    actions={
                        <button className={btn('ghost')} onClick={() => setUploadOpen(true)}>
                            <FileUp className="size-4" /> Unggah proposal
                        </button>
                    }
                />
                {proposals.data.length === 0 ? (
                    <EmptyState
                        title="Belum ada proposal"
                        description="Buka detail lead lalu pilih “Buat proposal”, atau unggah proposal buatan Anda."
                    />
                ) : (
                    <Card className="[&>div]:p-0">
                        <ul className="divide-y">
                            {proposals.data.map((p) => (
                                <li key={p.id} className="flex items-center hover:bg-muted/30">
                                    <Link
                                        href={`/proposals/${p.id}`}
                                        className="flex min-w-0 flex-1 flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <span className="min-w-0">
                                            <span className="block truncate text-sm font-medium">
                                                {p.lead?.business_name ?? p.title}
                                            </span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {p.proposal_number}
                                                {p.has_attachment ? ' · ada file' : ''}
                                            </span>
                                        </span>
                                        <span className="flex items-center gap-3 text-sm">
                                            <span className="text-muted-foreground tabular-nums">
                                                {Number(p.total_amount) > 0 ? rupiah(p.total_amount) : 'Harga belum diatur'}
                                            </span>
                                            <StatusPill status={p.status} />
                                        </span>
                                    </Link>
                                    <div className="flex items-center gap-1 pr-3">
                                        {p.status === 'draft' && (
                                            <Link
                                                href={`/proposals/${p.id}/edit`}
                                                title="Edit proposal"
                                                aria-label={`Edit ${p.proposal_number}`}
                                                className="rounded-md p-1.5 text-muted-foreground hover:bg-accent hover:text-foreground"
                                            >
                                                <Pencil className="size-4" />
                                            </Link>
                                        )}
                                        {!['sent', 'accepted'].includes(p.status) && (
                                            <button
                                                type="button"
                                                title="Hapus proposal"
                                                aria-label={`Hapus ${p.proposal_number}`}
                                                className="rounded-md p-1.5 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                onClick={() => setDeleting(p)}
                                            >
                                                <Trash2 className="size-4" />
                                            </button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
                <UploadDialog open={uploadOpen} onOpenChange={setUploadOpen} leads={leads} limitMb={uploadLimitMb} />
                <ConfirmDialog
                    open={!!deleting}
                    onOpenChange={(o) => !o && setDeleting(null)}
                    title={`Hapus ${deleting?.proposal_number ?? 'proposal'}?`}
                    description="Draf email yang menunggu untuk proposal ini ikut dihapus."
                    onConfirm={() => {
                        if (deleting)
                            router.delete(`/proposals/${deleting.id}`, { preserveScroll: true, onFinish: () => setDeleting(null) });
                    }}
                />
            </Page>
        </>
    );
}

Index.layout = { breadcrumbs: [{ title: 'Proposals', href: '/proposals' }] };
