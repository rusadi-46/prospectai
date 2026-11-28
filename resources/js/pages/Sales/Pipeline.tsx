import { Select2 } from '@/components/select2';
import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { ConfirmDialog } from '@/components/prospectai/confirm-dialog';
import { btn, field } from '@/components/prospectai/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Deal = {
    id: number;
    title: string;
    stage: string;
    deal_value: string | number;
    currency: string;
    probability: number;
    expected_close_date: string | null;
    lead: {
        id: number;
        business_name: string;
        website_url: string | null;
        city: string | null;
        lead_score: number;
    };
};
type Stage = { key: string; label: string; deals: Deal[] };
type Props = {
    stages: Stage[];
    forecast: {
        open_pipeline: number;
        weighted_forecast: number;
        won_revenue: number;
        open_deals: number;
        won_deals: number;
        lost_deals: number;
    };
    availableLeads: {
        id: number;
        business_name: string;
        website_url: string | null;
    }[];
    currency: string;
};

const money = (value: number, currency: string) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency,
        maximumFractionDigits: 0,
    }).format(value || 0);

export default function Pipeline({
    stages,
    forecast,
    availableLeads,
    currency,
}: Props) {
    const [showCreate, setShowCreate] = useState(false);
    const [editing, setEditing] = useState<Deal | null>(null);
    const [deleting, setDeleting] = useState<Deal | null>(null);
    const edit = useForm({ title: '', deal_value: '0', probability: '0' });
    function openEdit(deal: Deal) {
        edit.setData({
            title: deal.title ?? '',
            deal_value: String(deal.deal_value ?? 0),
            probability: String(deal.probability ?? 0),
        });
        edit.clearErrors();
        setEditing(deal);
    }
    function saveEdit(e: React.FormEvent) {
        e.preventDefault();
        if (!editing) return;
        edit.patch(`/sales/deals/${editing.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    }
    const form = useForm({
        lead_id: '',
        title: '',
        deal_value: '0',
        expected_close_date: '',
    });

    function createDeal(e: React.FormEvent) {
        e.preventDefault();
        form.post('/sales/deals', {
            onSuccess: () => {
                form.reset();
                setShowCreate(false);
            },
        });
    }

    function move(deal: Deal, stage: string) {
        router.patch(
            `/sales/deals/${deal.id}/stage`,
            { stage },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Sales Pipeline" />
            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="font-display text-[2rem] leading-[1.1] md:text-[2.4rem]">
                            Sales Pipeline
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Track opportunities from qualification to close.
                        </p>
                    </div>
                    <button
                        onClick={() => setShowCreate(!showCreate)}
                        className="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground"
                    >
                        Add deal
                    </button>
                </div>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Open pipeline', forecast.open_pipeline],
                        ['Weighted forecast', forecast.weighted_forecast],
                        ['Won revenue', forecast.won_revenue],
                        ['Open deals', forecast.open_deals],
                    ].map(([label, value]) => (
                        <div
                            key={label}
                            className="rounded-2xl border bg-card p-4"
                        >
                            <div className="text-sm text-muted-foreground">{label}</div>
                            <div className="mt-2 font-display text-[2rem] leading-none">
                                {typeof value === 'number' &&
                                label !== 'Open deals'
                                    ? money(value, currency)
                                    : value}
                            </div>
                        </div>
                    ))}
                </div>

                {showCreate && (
                    <form
                        onSubmit={createDeal}
                        className="grid gap-3 rounded-2xl border bg-card p-4 md:grid-cols-4"
                    >
                        <Select2
                            value={form.data.lead_id}
                            onChange={(v) => form.setData('lead_id', v)}
                            placeholder="Select lead"
                            options={availableLeads.map((lead) => ({ value: lead.id, label: lead.business_name }))}
                        />
                        <input
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                            placeholder="Deal title (optional)"
                            className="rounded-lg border p-2"
                        />
                        <input
                            type="number"
                            min="0"
                            value={form.data.deal_value}
                            onChange={(e) =>
                                form.setData('deal_value', e.target.value)
                            }
                            placeholder="Deal value"
                            className="rounded-lg border p-2"
                        />
                        <button
                            disabled={form.processing}
                            className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2 text-primary-foreground"
                        >
                            Create deal
                        </button>
                    </form>
                )}

                <div className="grid gap-4 xl:grid-cols-3 2xl:grid-cols-6">
                    {stages.map((stage) => (
                        <section
                            key={stage.key}
                            className="min-w-0 rounded-2xl bg-muted/60 p-3"
                        >
                            <div className="mb-3 flex items-center justify-between">
                                <h2 className="font-semibold">{stage.label}</h2>
                                <span className="rounded-full bg-card px-2 py-1 text-xs">
                                    {stage.deals.length}
                                </span>
                            </div>
                            <div className="space-y-3">
                                {stage.deals.map((deal) => (
                                    <article
                                        key={deal.id}
                                        className="rounded-lg border bg-card p-3 shadow-sm"
                                    >
                                        <div className="font-medium">
                                            {deal.lead?.business_name ??
                                                deal.title}
                                        </div>
                                        <div className="mt-1 text-xs text-muted-foreground">
                                            {deal.title}
                                        </div>
                                        <div className="mt-3 text-lg font-semibold">
                                            {money(
                                                Number(deal.deal_value),
                                                deal.currency || currency,
                                            )}
                                        </div>
                                        <div className="mt-1 text-xs text-muted-foreground">
                                            {deal.probability}% probability
                                        </div>
                                        <div className="mt-3 flex items-center gap-1">
                                            <div className="w-full">
                                                <Select2
                                                    value={deal.stage}
                                                    onChange={(v) => v && move(deal, v)}
                                                    searchable={false}
                                                    options={stages.map((s) => ({ value: s.key, label: s.label }))}
                                                />
                                            </div>
                                            <button type="button" title="Edit deal" aria-label="Edit deal" className="rounded-md p-1.5 text-muted-foreground hover:bg-accent hover:text-foreground" onClick={() => openEdit(deal)}>
                                                <Pencil className="size-4" />
                                            </button>
                                            <button type="button" title="Hapus deal" aria-label="Hapus deal" className="rounded-md p-1.5 text-muted-foreground hover:bg-destructive/10 hover:text-destructive" onClick={() => setDeleting(deal)}>
                                                <Trash2 className="size-4" />
                                            </button>
                                        </div>
                                        <a
                                            href={`/leads/${deal.lead.id}`}
                                            className="mt-2 inline-block text-xs font-medium text-primary"
                                        >
                                            Buat proposal →
                                        </a>
                                    </article>
                                ))}
                                {stage.deals.length === 0 && (
                                    <div className="rounded-lg border border-dashed p-4 text-center text-xs text-muted-foreground">
                                        No deals
                                    </div>
                                )}
                            </div>
                        </section>
                    ))}
                </div>
            </div>
            <Dialog open={!!editing} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Edit deal</DialogTitle>
                        <DialogDescription>{editing?.lead?.business_name}</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={saveEdit} className="space-y-3">
                        <div>
                            <label className="mb-1 block text-xs font-medium text-muted-foreground">Judul deal</label>
                            <input className={field} required value={edit.data.title} onChange={(e) => edit.setData('title', e.target.value)} />
                            {edit.errors.title && <p className="mt-1 text-xs text-destructive">{edit.errors.title}</p>}
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="mb-1 block text-xs font-medium text-muted-foreground">Nilai deal</label>
                                <input className={field} type="number" min={0} required value={edit.data.deal_value} onChange={(e) => edit.setData('deal_value', e.target.value)} />
                                {edit.errors.deal_value && <p className="mt-1 text-xs text-destructive">{edit.errors.deal_value}</p>}
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-medium text-muted-foreground">Probabilitas (%)</label>
                                <input className={field} type="number" min={0} max={100} required value={edit.data.probability} onChange={(e) => edit.setData('probability', e.target.value)} />
                                {edit.errors.probability && <p className="mt-1 text-xs text-destructive">{edit.errors.probability}</p>}
                            </div>
                        </div>
                        <button className={btn('primary') + ' w-full'} disabled={edit.processing}>Simpan</button>
                    </form>
                </DialogContent>
            </Dialog>
            <ConfirmDialog
                open={!!deleting}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="Hapus deal ini?"
                description="Lead-nya tidak ikut terhapus; hanya deal di pipeline."
                onConfirm={() => {
                    if (deleting) router.delete(`/sales/deals/${deleting.id}`, { preserveScroll: true, onFinish: () => setDeleting(null) });
                }}
            />
        </>
    );
}
