import { Select2 } from '@/components/select2';
import React, { useState } from 'react';
import { ConfirmDialog } from '@/components/prospectai/confirm-dialog';
import { Head, router, useForm } from '@inertiajs/react';

type Lead = {
    id: number;
    business_name: string;
    email: string | null;
    website_url: string | null;
    city: string | null;
};
type Message = {
    id: number;
    recipient_email: string;
    subject: string;
    body: string;
    status: string;
    last_error: string | null;
    campaign_recipient_id: number;
    campaign_step_id: number;
};
type Recipient = {
    id: number;
    recipient_email: string;
    status: string;
    current_step: number;
    lead: Lead;
};
type Campaign = {
    id: number;
    name: string;
    status: string;
    steps: {
        id: number;
        step_number: number;
        delay_days: number;
        subject_template: string;
    }[];
    recipients: Recipient[];
};
export default function Show({
    campaign,
    messages,
    leads,
    replies,
}: {
    campaign: Campaign;
    messages: Message[];
    leads: Lead[];
    replies: any[];
}) {
    const [selected, setSelected] = useState<number[]>([]);
    const [replyOpen, setReplyOpen] = useState(false);
    const reply = useForm({
        recipient_id: '',
        from_email: '',
        subject: '',
        body: '',
        received_at: '',
    });
    const [confirmDelete, setConfirmDelete] = useState(false);
    function addRecipients(e: React.FormEvent) {
        e.preventDefault();
        router.post(
            `/campaigns/${campaign.id}/recipients`,
            { lead_ids: selected },
            { preserveScroll: true, onSuccess: () => setSelected([]) },
        );
    }
    function logReply(e: React.FormEvent) {
        e.preventDefault();
        reply.post(`/campaigns/${campaign.id}/replies`, {
            onSuccess: () => {
                reply.reset();
                setReplyOpen(false);
            },
        });
    }
    return (
        <>
            <Head title={campaign.name} />
            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <a href="/campaigns" className="text-sm text-primary">
                            ← Campaigns
                        </a>
                        <h1 className="mt-2 font-display text-[2rem] leading-[1.1] md:text-[2.4rem]">
                            {campaign.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Status:{' '}
                            <span className="capitalize">
                                {campaign.status}
                            </span>{' '}
                            · {campaign.recipients.length} recipients
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {(campaign.status === 'draft' || campaign.status === 'paused') && (
                            <button
                                onClick={() => setConfirmDelete(true)}
                                className="rounded-lg border border-destructive/30 px-3 py-2 font-medium text-destructive hover:bg-destructive/10"
                            >
                                Hapus kampanye
                            </button>
                        )}
                        {campaign.status === 'draft' ||
                        campaign.status === 'paused' ? (
                            <button
                                onClick={() =>
                                    router.post(
                                        `/campaigns/${campaign.id}/resume`,
                                    )
                                }
                                className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-3 py-2 text-primary-foreground"
                            >
                                Activate / Resume
                            </button>
                        ) : (
                            <button
                                onClick={() =>
                                    router.post(
                                        `/campaigns/${campaign.id}/pause`,
                                    )
                                }
                                className="rounded border px-3 py-2"
                            >
                                Pause
                            </button>
                        )}
                        <button
                            onClick={() => setReplyOpen(!replyOpen)}
                            className="rounded border px-3 py-2"
                        >
                            Log reply
                        </button>
                    </div>
                </div>
                <section className="rounded-2xl border bg-card p-4">
                    <h2 className="font-semibold">Sequence</h2>
                    <div className="mt-3 grid gap-2 md:grid-cols-5">
                        {campaign.steps.map((s) => (
                            <div
                                key={s.id}
                                className="rounded-lg bg-muted/60 p-3 text-sm"
                            >
                                <div className="font-medium">
                                    Step {s.step_number}
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    Wait {s.delay_days} days
                                </div>
                                <div className="mt-2">{s.subject_template}</div>
                            </div>
                        ))}
                    </div>
                </section>
                <form
                    onSubmit={addRecipients}
                    className="space-y-3 rounded-2xl border bg-card p-4"
                >
                    <div className="font-semibold">Add leads to campaign</div>
                    <div className="grid max-h-64 gap-2 overflow-auto md:grid-cols-2">
                        {leads.map((lead) => (
                            <label
                                key={lead.id}
                                className="flex items-center gap-2 rounded border p-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    checked={selected.includes(lead.id)}
                                    onChange={(e) =>
                                        setSelected((old) =>
                                            e.target.checked
                                                ? [...old, lead.id]
                                                : old.filter(
                                                      (id) => id !== lead.id,
                                                  ),
                                        )
                                    }
                                />
                                <span>
                                    {lead.business_name}
                                    <span className="block text-xs text-muted-foreground">
                                        {lead.email}
                                    </span>
                                </span>
                            </label>
                        ))}
                    </div>
                    <button
                        disabled={!selected.length}
                        className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2 text-primary-foreground"
                    >
                        Generate drafts for {selected.length} leads
                    </button>
                </form>
                {replyOpen && (
                    <form
                        onSubmit={logReply}
                        className="space-y-2 rounded-2xl border bg-card p-4"
                    >
                        <h2 className="font-semibold">Log inbound reply</h2>
                        <Select2
                            value={reply.data.recipient_id}
                            onChange={(v) => reply.setData('recipient_id', v)}
                            placeholder="Select recipient"
                            options={campaign.recipients.map((r) => ({
                                value: r.id,
                                label: `${r.lead.business_name} — ${r.recipient_email}`,
                            }))}
                        />
                        <input
                            required
                            type="email"
                            placeholder="From email"
                            value={reply.data.from_email}
                            onChange={(e) =>
                                reply.setData('from_email', e.target.value)
                            }
                            className="w-full rounded border p-2"
                        />
                        <input
                            placeholder="Subject"
                            value={reply.data.subject}
                            onChange={(e) =>
                                reply.setData('subject', e.target.value)
                            }
                            className="w-full rounded border p-2"
                        />
                        <textarea
                            required
                            rows={4}
                            placeholder="Reply body"
                            value={reply.data.body}
                            onChange={(e) =>
                                reply.setData('body', e.target.value)
                            }
                            className="w-full rounded border p-2"
                        />
                        <button className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2 text-primary-foreground">
                            Save and classify
                        </button>
                    </form>
                )}
                <section className="space-y-3">
                    <h2 className="font-semibold">Message approval queue</h2>
                    {messages.map((m) => (
                        <article
                            key={m.id}
                            className="rounded-2xl border bg-card p-4"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div className="font-medium">
                                        {m.recipient_email}
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        Message #{m.id} · {m.status}
                                    </div>
                                </div>
                                <span className="rounded bg-muted px-2 py-1 text-xs">
                                    {m.status}
                                </span>
                            </div>
                            <div className="mt-3 font-medium">{m.subject}</div>
                            <pre className="mt-2 text-sm whitespace-pre-wrap text-muted-foreground">
                                {m.body}
                            </pre>
                            {m.last_error && (
                                <p className="mt-2 text-sm text-destructive">
                                    Send error: {m.last_error}
                                </p>
                            )}
                            {m.status === 'draft' && (
                                <div className="mt-3 flex gap-2">
                                    <button
                                        onClick={() =>
                                            router.post(
                                                `/campaigns/${campaign.id}/messages/${m.id}/approve`,
                                            )
                                        }
                                        className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-3 py-2 text-sm text-primary-foreground"
                                    >
                                        Approve & Queue
                                    </button>
                                    <button
                                        onClick={() =>
                                            router.post(
                                                `/campaigns/${campaign.id}/messages/${m.id}/reject`,
                                            )
                                        }
                                        className="rounded border px-3 py-2 text-sm"
                                    >
                                        Reject
                                    </button>
                                </div>
                            )}
                        </article>
                    ))}
                    {!messages.length && (
                        <div className="rounded border border-dashed p-6 text-center text-sm text-muted-foreground">
                            No drafts yet. Add leads to generate reviewable
                            messages.
                        </div>
                    )}
                </section>
                <section className="rounded-2xl border bg-card p-4">
                    <h2 className="font-semibold">Replies</h2>
                    {replies.map((r: any) => (
                        <div
                            key={r.id}
                            className="border-t py-2 text-sm"
                        >
                            <div className="font-medium">
                                {r.from_email} ·{' '}
                                <span className="capitalize">
                                    {r.classification.replaceAll('_', ' ')}
                                </span>
                            </div>
                            <p className="text-muted-foreground">{r.subject}</p>
                        </div>
                    ))}
                    {!replies.length && (
                        <p className="mt-2 text-sm text-muted-foreground">
                            No replies logged.
                        </p>
                    )}
                </section>
            </div>
            <ConfirmDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                title="Hapus kampanye ini?"
                description="Draf pesan yang belum terkirim ikut dihapus. Kampanye yang sudah mengirim email tidak bisa dihapus."
                onConfirm={() => router.delete(`/campaigns/${campaign.id}`)}
            />
        </>
    );
}
