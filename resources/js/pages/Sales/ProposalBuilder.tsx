import React, { useMemo } from 'react';
import { Head, useForm } from '@inertiajs/react';

type Service = {
    id: number;
    name: string;
    description: string | null;
    default_price: string | number;
    currency: string;
};
type Item = {
    service_catalog_id: string;
    service_name: string;
    description: string;
    quantity: number;
    unit_price: string | number;
};
export default function ProposalBuilder({
    lead,
    services,
    currency,
    defaultTaxRate,
}: {
    lead: { id: number; business_name: string; email: string | null };
    services: Service[];
    currency: string;
    defaultTaxRate: number;
}) {
    const form = useForm({
        lead_id: lead.id,
        title: `Proposal for ${lead.business_name}`,
        currency,
        valid_until: '',
        scope_of_work: '',
        timeline: '',
        notes: '',
        discount_amount: '0',
        tax_rate: String(defaultTaxRate),
        items: [
            {
                service_catalog_id: '',
                service_name: '',
                description: '',
                quantity: 1,
                unit_price: 0,
            },
        ] as Item[],
    });
    const subtotal = useMemo(
        () =>
            form.data.items.reduce(
                (sum, item) =>
                    sum +
                    Number(item.quantity || 0) * Number(item.unit_price || 0),
                0,
            ),
        [form.data.items],
    );
    const total =
        Math.max(0, subtotal - Number(form.data.discount_amount || 0)) *
        (1 + Number(form.data.tax_rate || 0) / 100);
    function updateItem(
        index: number,
        key: keyof Item,
        value: string | number,
    ) {
        form.setData(
            'items',
            form.data.items.map((item, i) =>
                i === index ? { ...item, [key]: value } : item,
            ),
        );
    }
    function chooseService(index: number, id: string) {
        const service = services.find((s) => String(s.id) === id);
        form.setData(
            'items',
            form.data.items.map((item, i) =>
                i === index
                    ? {
                          ...item,
                          service_catalog_id: id,
                          service_name: service?.name ?? item.service_name,
                          description: service?.description ?? '',
                          unit_price: service?.default_price ?? item.unit_price,
                      }
                    : item,
            ),
        );
    }
    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.post('/sales/proposals');
    }
    const money = (n: number) =>
        new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency,
            maximumFractionDigits: 0,
        }).format(n || 0);
    return (
        <>
            <Head title="Proposal Builder" />
            <form onSubmit={submit} className="mx-auto max-w-5xl space-y-6 p-6">
                <div>
                    <h1 className="text-2xl font-semibold">Proposal Builder</h1>
                    <p className="text-sm text-muted-foreground">
                        Draft a proposal for {lead.business_name}. Nothing is
                        emailed automatically.
                    </p>
                </div>
                <section className="grid gap-3 rounded-2xl border bg-card p-4 md:grid-cols-2">
                    <label className="text-sm">
                        Proposal title
                        <input
                            required
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                            className="mt-1 w-full rounded border p-2"
                        />
                    </label>
                    <label className="text-sm">
                        Valid until
                        <input
                            type="date"
                            value={form.data.valid_until}
                            onChange={(e) =>
                                form.setData('valid_until', e.target.value)
                            }
                            className="mt-1 w-full rounded border p-2"
                        />
                    </label>
                    <label className="text-sm md:col-span-2">
                        Scope of work
                        <textarea
                            value={form.data.scope_of_work}
                            onChange={(e) =>
                                form.setData('scope_of_work', e.target.value)
                            }
                            rows={3}
                            className="mt-1 w-full rounded border p-2"
                        />
                    </label>
                    <label className="text-sm">
                        Timeline
                        <input
                            value={form.data.timeline}
                            onChange={(e) =>
                                form.setData('timeline', e.target.value)
                            }
                            placeholder="e.g. 4–6 weeks"
                            className="mt-1 w-full rounded border p-2"
                        />
                    </label>
                    <label className="text-sm">
                        Internal/client notes
                        <textarea
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            className="mt-1 w-full rounded border p-2"
                        />
                    </label>
                </section>
                <section className="space-y-3 rounded-2xl border bg-card p-4">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold">Line items</h2>
                        <button
                            type="button"
                            onClick={() =>
                                form.setData('items', [
                                    ...form.data.items,
                                    {
                                        service_catalog_id: '',
                                        service_name: '',
                                        description: '',
                                        quantity: 1,
                                        unit_price: 0,
                                    },
                                ])
                            }
                            className="text-sm text-primary"
                        >
                            + Add item
                        </button>
                    </div>
                    {form.data.items.map((item, i) => (
                        <div
                            key={i}
                            className="grid gap-2 border-b pb-3 md:grid-cols-12"
                        >
                            <select
                                value={item.service_catalog_id}
                                onChange={(e) =>
                                    chooseService(i, e.target.value)
                                }
                                className="rounded border p-2 md:col-span-3"
                            >
                                <option value="">Custom service</option>
                                {services.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                            <input
                                required
                                placeholder="Service name"
                                value={item.service_name}
                                onChange={(e) =>
                                    updateItem(
                                        i,
                                        'service_name',
                                        e.target.value,
                                    )
                                }
                                className="rounded border p-2 md:col-span-3"
                            />
                            <input
                                type="number"
                                min="1"
                                value={item.quantity}
                                onChange={(e) =>
                                    updateItem(
                                        i,
                                        'quantity',
                                        Number(e.target.value),
                                    )
                                }
                                className="rounded border p-2 md:col-span-1"
                            />
                            <input
                                type="number"
                                min="0"
                                value={item.unit_price}
                                onChange={(e) =>
                                    updateItem(i, 'unit_price', e.target.value)
                                }
                                className="rounded border p-2 md:col-span-2"
                            />
                            <div className="flex items-center text-sm md:col-span-2">
                                {money(
                                    Number(item.quantity) *
                                        Number(item.unit_price),
                                )}
                            </div>
                            <button
                                type="button"
                                disabled={form.data.items.length === 1}
                                onClick={() =>
                                    form.setData(
                                        'items',
                                        form.data.items.filter(
                                            (_, index) => index !== i,
                                        ),
                                    )
                                }
                                className="text-sm text-destructive"
                            >
                                Remove
                            </button>
                            <input
                                placeholder="Description"
                                value={item.description}
                                onChange={(e) =>
                                    updateItem(i, 'description', e.target.value)
                                }
                                className="rounded border p-2 md:col-span-12"
                            />
                        </div>
                    ))}
                    <div className="ml-auto grid max-w-sm grid-cols-2 gap-2 text-sm">
                        <span>Subtotal</span>
                        <strong className="text-right">
                            {money(subtotal)}
                        </strong>
                        <label>
                            Discount
                            <input
                                type="number"
                                min="0"
                                value={form.data.discount_amount}
                                onChange={(e) =>
                                    form.setData(
                                        'discount_amount',
                                        e.target.value,
                                    )
                                }
                                className="mt-1 w-full rounded border p-2"
                            />
                        </label>
                        <label>
                            Tax %
                            <input
                                type="number"
                                min="0"
                                max="100"
                                step="0.001"
                                value={form.data.tax_rate}
                                onChange={(e) =>
                                    form.setData('tax_rate', e.target.value)
                                }
                                className="mt-1 w-full rounded border p-2"
                            />
                        </label>
                        <span className="font-semibold">Total</span>
                        <strong className="text-right text-lg">
                            {money(total)}
                        </strong>
                    </div>
                </section>
                <div className="flex justify-end">
                    <button
                        disabled={form.processing}
                        className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-5 py-3 font-medium text-primary-foreground"
                    >
                        Save proposal draft
                    </button>
                </div>
                {Object.keys(form.errors).length > 0 && (
                    <div className="text-sm text-destructive">
                        {Object.values(form.errors).join(' ')}
                    </div>
                )}
            </form>
        </>
    );
}
