import React, { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';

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
export default function Services({
    services,
    currency,
}: {
    services: Service[];
    currency: string;
}) {
    const [show, setShow] = useState(false);
    const form = useForm({
        code: '',
        name: '',
        category: '',
        description: '',
        billing_type: 'fixed',
        default_price: '0',
        currency,
    });
    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.post('/sales/services', {
            onSuccess: () => {
                form.reset();
                setShow(false);
            },
        });
    }
    return (
        <>
            <Head title="Service Catalog" />
            <div className="space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Service Catalog
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Reusable services and pricing for proposals.
                        </p>
                    </div>
                    <button
                        onClick={() => setShow(!show)}
                        className="rounded-lg bg-primary px-4 py-2 text-primary-foreground"
                    >
                        Add service
                    </button>
                </div>
                {show && (
                    <form
                        onSubmit={submit}
                        className="grid gap-3 rounded-2xl border bg-card p-4 md:grid-cols-3"
                    >
                        <input
                            required
                            placeholder="Code e.g. SEO-MONTHLY"
                            value={form.data.code}
                            onChange={(e) =>
                                form.setData('code', e.target.value)
                            }
                            className="rounded border p-2"
                        />
                        <input
                            required
                            placeholder="Service name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            className="rounded border p-2"
                        />
                        <input
                            placeholder="Category"
                            value={form.data.category}
                            onChange={(e) =>
                                form.setData('category', e.target.value)
                            }
                            className="rounded border p-2"
                        />
                        <input
                            type="number"
                            min="0"
                            placeholder="Default price"
                            value={form.data.default_price}
                            onChange={(e) =>
                                form.setData('default_price', e.target.value)
                            }
                            className="rounded border p-2"
                        />
                        <select
                            value={form.data.billing_type}
                            onChange={(e) =>
                                form.setData('billing_type', e.target.value)
                            }
                            className="rounded border p-2"
                        >
                            <option value="fixed">Fixed</option>
                            <option value="hourly">Hourly</option>
                            <option value="monthly">Monthly</option>
                            <option value="custom">Custom</option>
                        </select>
                        <button
                            disabled={form.processing}
                            className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2 text-primary-foreground"
                        >
                            Save service
                        </button>
                        <textarea
                            placeholder="Description"
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                            className="rounded border p-2 md:col-span-3"
                        />
                    </form>
                )}
                <div className="overflow-hidden rounded-2xl border bg-card">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/60">
                            <tr>
                                <th className="p-3">Service</th>
                                <th className="p-3">Category</th>
                                <th className="p-3">Billing</th>
                                <th className="p-3 text-right">
                                    Default price
                                </th>
                                <th className="p-3">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {services.map((s) => (
                                <tr
                                    key={s.id}
                                    className="border-t"
                                >
                                    <td className="p-3">
                                        <div className="font-medium">
                                            {s.name}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {s.code}
                                        </div>
                                    </td>
                                    <td className="p-3">{s.category || '—'}</td>
                                    <td className="p-3 capitalize">
                                        {s.billing_type}
                                    </td>
                                    <td className="p-3 text-right">
                                        {new Intl.NumberFormat('id-ID', {
                                            style: 'currency',
                                            currency: s.currency || currency,
                                            maximumFractionDigits: 0,
                                        }).format(Number(s.default_price))}
                                    </td>
                                    <td className="p-3">
                                        {s.is_active ? 'Active' : 'Archived'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
