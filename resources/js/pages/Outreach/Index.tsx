import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Trash2, Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';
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
} from '@/components/prospectai/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type M = {
    id: number;
    subject: string;
    recipient_email: string;
    body: string;
    status: string;
    lead_id?: number;
};

function EditDialog({ message, onClose }: { message: M | null; onClose: () => void }) {
    const form = useForm({ recipient_email: '', subject: '', body: '' });
    useEffect(() => {
        if (message) {
            form.setData({ recipient_email: message.recipient_email, subject: message.subject, body: message.body });
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [message?.id]);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (message) form.put(`/outreach/${message.id}`, { preserveScroll: true, onSuccess: onClose });
    };
    const err = (k: 'recipient_email' | 'subject' | 'body') =>
        form.errors[k] && <p className="mt-1 text-xs text-destructive">{form.errors[k]}</p>;
    return (
        <Dialog open={!!message} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Edit draf email</DialogTitle>
                    <DialogDescription>Setelah disimpan, draf tetap perlu disetujui dan dikirim secara terpisah.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-3">
                    <div>
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Kepada *</label>
                        <input className={field} type="email" required value={form.data.recipient_email} onChange={(e) => form.setData('recipient_email', e.target.value)} />
                        {err('recipient_email')}
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Subjek *</label>
                        <input className={field} required value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} />
                        {err('subject')}
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">Isi email *</label>
                        <textarea className={field.replace('h-9', 'h-56 py-2 leading-relaxed')} required value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                        {err('body')}
                    </div>
                    <div className="flex justify-end gap-2">
                        <button type="button" className={btn('ghost')} onClick={onClose}>Batal</button>
                        <button className={btn('primary')} disabled={form.processing}>Simpan draf</button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Index({ messages }: { messages: { data: M[] } }) {
    const [editing, setEditing] = useState<M | null>(null);
    const [deleting, setDeleting] = useState<M | null>(null);
    const [sending, setSending] = useState<M | null>(null);

    return (
        <>
            <Head title="Outreach" />
            <Page>
                <PageHeader
                    eyebrow="Closing"
                    title="Outreach email"
                    description="Setiap email melewati dua langkah manusia: setujui draft, lalu kirim. Penerima yang berhenti berlangganan otomatis diblokir."
                    actions={
                        <Link href="/campaigns" className={btn('ghost')}>
                            Kampanye (banyak penerima)
                        </Link>
                    }
                />
                {messages.data.length === 0 ? (
                    <EmptyState
                        title="Belum ada draft email"
                        description="Buat draft dari halaman proposal yang sudah disetujui."
                        action={<Link href="/proposals" className={btn('primary')}>Buka proposal</Link>}
                    />
                ) : (
                    <div className="space-y-3">
                        {messages.data.map((m) => (
                            <Card key={m.id}>
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">{m.subject}</p>
                                        <p className="truncate text-xs text-muted-foreground">Kepada: {m.recipient_email}</p>
                                    </div>
                                    <StatusPill status={m.status} />
                                </div>
                                <p className="mt-3 line-clamp-6 text-sm whitespace-pre-wrap text-muted-foreground">{m.body}</p>
                                <div className="mt-4 flex flex-wrap items-center gap-2">
                                    {m.status === 'draft' && (
                                        <>
                                            <button className={btn('ghost')} onClick={() => setEditing(m)}>
                                                <Pencil className="size-4" /> Edit
                                            </button>
                                            <button className={btn('primary')} onClick={() => router.post(`/outreach/${m.id}/approve`, {}, { preserveScroll: true })}>
                                                Setujui draft
                                            </button>
                                        </>
                                    )}
                                    {m.status === 'approved' && (
                                        <>
                                            <button className={btn('ghost')} onClick={() => router.post(`/outreach/${m.id}/unapprove`, {}, { preserveScroll: true })}>
                                                <Undo2 className="size-4" /> Batalkan persetujuan
                                            </button>
                                            <button className={btn('primary')} onClick={() => setSending(m)}>
                                                Kirim email
                                            </button>
                                        </>
                                    )}
                                    {['draft', 'approved', 'failed'].includes(m.status) && (
                                        <button className={btn('danger') + ' ml-auto'} onClick={() => setDeleting(m)}>
                                            <Trash2 className="size-4" /> Hapus
                                        </button>
                                    )}
                                </div>
                            </Card>
                        ))}
                    </div>
                )}
                <EditDialog message={editing} onClose={() => setEditing(null)} />
                <ConfirmDialog
                    open={!!deleting}
                    onOpenChange={(o) => !o && setDeleting(null)}
                    title="Hapus draf email ini?"
                    description={deleting ? `Email ke ${deleting.recipient_email} tidak akan dikirim.` : undefined}
                    onConfirm={() => {
                        if (deleting) router.delete(`/outreach/${deleting.id}`, { preserveScroll: true, onFinish: () => setDeleting(null) });
                    }}
                />
                <ConfirmDialog
                    open={!!sending}
                    onOpenChange={(o) => !o && setSending(null)}
                    title="Kirim email sekarang?"
                    description={sending ? `Email akan dikirim ke ${sending.recipient_email}. Tindakan ini tidak bisa dibatalkan.` : undefined}
                    confirmLabel="Kirim"
                    danger={false}
                    onConfirm={() => {
                        if (sending) router.post(`/outreach/${sending.id}/send`, {}, { preserveScroll: true, onFinish: () => setSending(null) });
                    }}
                />
            </Page>
        </>
    );
}

Index.layout = { breadcrumbs: [{ title: 'Outreach', href: '/outreach' }] };
