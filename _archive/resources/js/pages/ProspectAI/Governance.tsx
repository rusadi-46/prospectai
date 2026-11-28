import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { prospectApi } from '../../lib/prospectai-api';
import ProspectAiLayout from '../../layouts/prospectai-layout';
import PageHeading from '../../components/prospectai/page-heading';
import { showError } from '@/lib/dialogs';

type Event = {
    id: number;
    skill_key: string;
    decision: string;
    finding_codes: string | null;
    provider_model: string | null;
    created_at: string;
};
type Budget = {
    monthly_limit: number;
    currency: string;
    enabled: boolean;
} | null;
export default function Governance({
    events,
    budget,
    spent,
    canManageBudget,
}: {
    events: Event[];
    budget: Budget;
    spent: number;
    canManageBudget: boolean;
}) {
    const form = useForm({
        monthly_limit: String(budget?.monthly_limit ?? 0),
        currency: 'USD',
        enabled: !!budget?.enabled,
    });
    const [editing, setEditing] = useState(false);
    const save = async () => {
        try {
            await prospectApi('/governance/budget', 'PUT', {
                ...form.data,
                monthly_limit: Number(form.data.monthly_limit),
            });
            setEditing(false);
            router.reload();
        } catch (e) {
            void showError((e as Error).message);
        }
    };
    return (
        <ProspectAiLayout title="AI Governance">
            <Head title="AI Governance" />
            <PageHeading
                title="AI Governance"
                description="Monitor safety decisions, AI usage and workspace budget controls."
            />
            <div className="grid gap-4 sm:grid-cols-3">
                <div className="rounded-2xl border bg-card p-5">
                    <div className="text-sm text-muted-foreground">
                        Month-to-date estimated cost
                    </div>
                    <div className="mt-2 text-3xl font-bold">
                        ${spent.toFixed(4)}
                    </div>
                </div>
                <div className="rounded-2xl border bg-card p-5">
                    <div className="text-sm text-muted-foreground">
                        Monthly budget
                    </div>
                    <div className="mt-2 text-3xl font-bold">
                        {budget?.enabled
                            ? `$${Number(budget.monthly_limit).toFixed(2)}`
                            : 'Disabled'}
                    </div>
                </div>
                <div className="rounded-2xl border bg-card p-5">
                    <div className="text-sm text-muted-foreground">
                        Recent guardrail events
                    </div>
                    <div className="mt-2 text-3xl font-bold">
                        {events.length}
                    </div>
                </div>
            </div>
            {canManageBudget && (
                <section className="mt-5 rounded-2xl border bg-card p-5">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold">Workspace budget</h2>
                        <button
                            onClick={() => setEditing(!editing)}
                            className="text-sm font-medium text-foreground"
                        >
                            {editing ? 'Close' : 'Configure'}
                        </button>
                    </div>
                    {editing && (
                        <div className="mt-4 flex flex-wrap items-end gap-3">
                            <label className="text-sm">
                                Monthly limit (USD)
                                <input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={form.data.monthly_limit}
                                    onChange={(e) =>
                                        form.setData(
                                            'monthly_limit',
                                            e.target.value,
                                        )
                                    }
                                    className="mt-1 block w-44 rounded-lg border px-3 py-2"
                                />
                            </label>
                            <label className="flex items-center gap-2 pb-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.enabled}
                                    onChange={(e) =>
                                        form.setData(
                                            'enabled',
                                            e.target.checked,
                                        )
                                    }
                                />{' '}
                                Enable budget check
                            </label>
                            <button
                                onClick={save}
                                className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2 text-sm font-semibold text-primary-foreground"
                            >
                                Save budget
                            </button>
                        </div>
                    )}
                </section>
            )}
            <section className="mt-5 rounded-2xl border bg-card p-5">
                <h2 className="font-semibold">Recent guardrail events</h2>
                <div className="mt-4 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="text-xs text-muted-foreground uppercase">
                            <tr>
                                <th className="py-2">Skill</th>
                                <th>Decision</th>
                                <th>Findings</th>
                                <th>Model</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {events.map((e) => (
                                <tr key={e.id}>
                                    <td className="py-3 font-medium">
                                        {e.skill_key}
                                    </td>
                                    <td>
                                        <span
                                            className={`rounded-full px-2 py-1 text-xs ${e.decision === 'blocked' ? 'bg-rose-50 text-rose-700' : 'bg-teal-50 text-teal-800'}`}
                                        >
                                            {e.decision}
                                        </span>
                                    </td>
                                    <td className="max-w-xs truncate text-xs text-muted-foreground">
                                        {e.finding_codes || '—'}
                                    </td>
                                    <td className="text-xs text-muted-foreground">
                                        {e.provider_model || '—'}
                                    </td>
                                    <td className="text-xs text-muted-foreground">
                                        {new Date(
                                            e.created_at,
                                        ).toLocaleString()}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
        </ProspectAiLayout>
    );
}
