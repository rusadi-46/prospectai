import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { prospectApi } from '../../lib/prospectai-api';
import ProspectAiLayout from '../../layouts/prospectai-layout';
import PageHeading from '../../components/prospectai/page-heading';

type Lead = {
    id: number;
    name: string;
    website_url: string | null;
    score: number;
    priority_band: string;
    recommended_action: string;
    evidence: string | null;
    scored_at: string | null;
};
export default function Intelligence({ leads }: { leads: Lead[] }) {
    const [query, setQuery] = useState('');
    const filtered = leads.filter((l) =>
        `${l.name} ${l.website_url ?? ''}`
            .toLowerCase()
            .includes(query.toLowerCase()),
    );
    const band = (value: string) =>
        value === 'hot'
            ? 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300'
            : value === 'warm'
              ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300'
              : 'bg-muted text-muted-foreground';
    return (
        <ProspectAiLayout title="Lead Intelligence">
            <Head title="Lead Intelligence" />
            <PageHeading
                title="Lead Intelligence"
                description="Prioritize prospects using explainable CRM signals and evidence."
            />
            <div className="mb-4 flex flex-col gap-3 sm:flex-row">
                <input
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder="Search business or website..."
                    className="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm sm:max-w-sm"
                />
                <span className="self-center text-xs text-muted-foreground">
                    {filtered.length} leads
                </span>
            </div>
            <div className="overflow-hidden rounded-2xl border border-border bg-card">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/40 text-xs tracking-wide text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Business</th>
                                <th className="px-4 py-3">Score</th>
                                <th className="px-4 py-3">Priority</th>
                                <th className="px-4 py-3">Next action</th>
                                <th className="px-4 py-3">Refresh</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {filtered.map((lead) => (
                                <tr key={lead.id}>
                                    <td className="px-4 py-4">
                                        <div className="font-medium">
                                            {lead.name}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {lead.website_url ||
                                                'No website recorded'}
                                        </div>
                                    </td>
                                    <td className="px-4 py-4 font-semibold tabular-nums">
                                        {lead.score}/100
                                    </td>
                                    <td className="px-4 py-4">
                                        <span
                                            className={`rounded-full px-2.5 py-1 text-xs font-semibold ${band(lead.priority_band)}`}
                                        >
                                            {lead.priority_band}
                                        </span>
                                    </td>
                                    <td className="px-4 py-4 text-muted-foreground">
                                        {lead.recommended_action?.replaceAll(
                                            '_',
                                            ' ',
                                        )}
                                    </td>
                                    <td className="px-4 py-4">
                                        <button
                                            onClick={async () => {
                                                try {
                                                    await prospectApi(
                                                        `/intelligence/leads/${lead.id}/refresh`,
                                                        'POST',
                                                        {},
                                                    );
                                                    router.reload({
                                                        only: ['leads'],
                                                    });
                                                } catch (e) {
                                                    window.alert(
                                                        (e as Error).message,
                                                    );
                                                }
                                            }}
                                            className="rounded-lg border px-3 py-1.5 text-xs hover:bg-muted/40"
                                        >
                                            Refresh score
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {filtered.length === 0 && (
                    <p className="p-8 text-center text-sm text-muted-foreground">
                        No scored leads found. Run score refresh from the lead
                        record or API.
                    </p>
                )}
            </div>
        </ProspectAiLayout>
    );
}
