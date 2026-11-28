import React from 'react';
import { Head, Link } from '@inertiajs/react';
import ProspectAiLayout from '../../layouts/prospectai-layout';
import PageHeading from '../../components/prospectai/page-heading';

type Props = {
    metrics: {
        leads: number;
        deals: number;
        won: number;
        pendingApprovals: number;
        guardrailBlocked: number;
        estimatedCost: number;
    };
    recentRuns: Array<{
        id: number;
        status: string;
        created_at: string;
        workflow_name: string;
    }>;
};
const cards = (m: Props['metrics']) => [
    ['Total leads', m.leads, 'All workspace leads'],
    ['Sales deals', m.deals, `${m.won} won`],
    ['Pending approvals', m.pendingApprovals, 'Human review required'],
    ['AI blocked today', m.guardrailBlocked, 'Guardrail events'],
    ['Estimated AI cost', `$${m.estimatedCost.toFixed(4)}`, 'Month to date'],
];
export default function Dashboard({ metrics, recentRuns }: Props) {
    return (
        <ProspectAiLayout title="Overview">
            <Head title="ProspectAI Dashboard" />
            <PageHeading
                title="Operational overview"
                description="Monitor leads, sales activity, workflow approvals and AI governance."
            />
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                {cards(metrics).map(([label, value, hint]) => (
                    <div
                        key={String(label)}
                        className="rounded-2xl border bg-card p-4"
                    >
                        <div className="text-sm text-muted-foreground">
                            {label}
                        </div>
                        <div className="mt-2 text-3xl font-bold tracking-tight">
                            {value}
                        </div>
                        <div className="mt-2 text-xs text-muted-foreground">
                            {hint}
                        </div>
                    </div>
                ))}
            </div>
            <div className="mt-7 grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                <section className="rounded-2xl border bg-card p-4">
                    <h2 className="font-semibold">Recent workflow runs</h2>
                    <div className="mt-4 divide-y divide-border">
                        {recentRuns.length ? (
                            recentRuns.map((run) => (
                                <div
                                    key={run.id}
                                    className="flex items-center justify-between gap-3 py-3"
                                >
                                    <div>
                                        <div className="text-sm font-medium">
                                            {run.workflow_name}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {new Date(
                                                run.created_at,
                                            ).toLocaleString()}
                                        </div>
                                    </div>
                                    <span className="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700 dark:bg-amber-950/40 dark:text-amber-300">
                                        {run.status.replaceAll('_', ' ')}
                                    </span>
                                </div>
                            ))
                        ) : (
                            <p className="py-8 text-sm text-muted-foreground">
                                No workflow runs yet.
                            </p>
                        )}
                    </div>
                </section>
                <section className="rounded-2xl border bg-card p-4">
                    <h2 className="font-semibold">Quick access</h2>
                    <div className="mt-4 grid gap-2">
                        {[
                            ['Lead Intelligence', '/app/intelligence'],
                            ['Workflow Builder', '/app/workflows'],
                            ['Approval Inbox', '/app/approvals'],
                            ['AI Governance', '/app/governance'],
                            ['Prompt Versions', '/app/prompts'],
                        ].map(([label, href]) => (
                            <Link
                                key={href}
                                href={href}
                                className="flex items-center justify-between rounded-lg border border-border px-3 py-3 text-sm hover:border-foreground/30 hover:bg-accent"
                            >
                                {label}
                                <span>→</span>
                            </Link>
                        ))}
                    </div>
                </section>
            </div>
        </ProspectAiLayout>
    );
}
