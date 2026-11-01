import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';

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
                        <h1 className="text-2xl font-semibold">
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
                            <div className="mt-2 text-xl font-semibold">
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
                        <select
                            required
                            value={form.data.lead_id}
                            onChange={(e) =>
                                form.setData('lead_id', e.target.value)
                            }
                            className="rounded-lg border p-2"
                        >
                            <option value="">Select lead</option>
                            {availableLeads.map((lead) => (
                                <option key={lead.id} value={lead.id}>
                                    {lead.business_name}
                                </option>
                            ))}
                        </select>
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
                                        <div className="mt-3 flex items-center gap-2">
                                            <select
                                                value={deal.stage}
                                                onChange={(e) =>
                                                    move(deal, e.target.value)
                                                }
                                                className="w-full rounded-md border p-1.5 text-xs"
                                            >
                                                {stages.map((s) => (
                                                    <option
                                                        key={s.key}
                                                        value={s.key}
                                                    >
                                                        {s.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <a
                                            href={`/sales/proposals/create?lead_id=${deal.lead.id}`}
                                            className="mt-2 inline-block text-xs font-medium text-primary"
                                        >
                                            Create proposal →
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
        </>
    );
}
