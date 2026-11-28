import React from 'react';
import { Head, router } from '@inertiajs/react';
import { prospectApi } from '../../lib/prospectai-api';
import ProspectAiLayout from '../../layouts/prospectai-layout';
import PageHeading from '../../components/prospectai/page-heading';
import { promptText, showError } from '@/lib/dialogs';

type Item = {
    id: number;
    status: string;
    created_at: string;
    workflow_name: string;
    output_payload: string | null;
    guardrail_findings: string | null;
};
export default function Approvals({
    items,
    canApprove,
}: {
    items: Item[];
    canApprove: boolean;
}) {
    const decide = async (id: number, decision: 'approved' | 'rejected') => {
        const note = await promptText({
            title: decision === 'approved' ? 'Setujui output ini?' : 'Tolak output ini?',
            message: 'Catatan peninjauan (opsional).',
            placeholder: 'Tulis catatan…',
            confirmLabel: decision === 'approved' ? 'Setujui' : 'Tolak',
        });
        if (note === null) return; // cancelled
        try {
            await prospectApi(`/workflow-approvals/${id}/decision`, 'POST', {
                decision,
                note,
            });
            router.reload();
        } catch (e) {
            void showError((e as Error).message);
        }
    };
    return (
        <ProspectAiLayout title="Approval Inbox">
            <Head title="Approval Inbox" />
            <PageHeading
                title="Human Approval Inbox"
                description="Review AI-generated outputs before they can be used by your team."
            />
            <div className="space-y-4">
                {items.map((item) => {
                    let output: any = {};
                    let findings: any = [];
                    try {
                        output = JSON.parse(item.output_payload || '{}');
                    } catch {}
                    try {
                        findings = JSON.parse(item.guardrail_findings || '[]');
                    } catch {}
                    return (
                        <article
                            key={item.id}
                            className="rounded-2xl border bg-card p-4"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 className="font-semibold">
                                        {item.workflow_name}
                                    </h2>
                                    <p className="text-xs text-muted-foreground">
                                        Approval #{item.id} ·{' '}
                                        {new Date(
                                            item.created_at,
                                        ).toLocaleString()}
                                    </p>
                                </div>
                                <span className="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700 dark:bg-amber-950/40 dark:text-amber-300">
                                    Pending review
                                </span>
                            </div>
                            <pre className="mt-4 max-h-72 overflow-auto rounded-2xl bg-muted/40 p-4 text-xs whitespace-pre-wrap">
                                {JSON.stringify(output, null, 2)}
                            </pre>
                            {findings.length > 0 && (
                                <div className="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                                    <strong>Guardrail findings:</strong>{' '}
                                    {findings
                                        .map(
                                            (f: any) =>
                                                f.code || JSON.stringify(f),
                                        )
                                        .join(', ')}
                                </div>
                            )}
                            {canApprove && (
                                <div className="mt-4 flex justify-end gap-2">
                                    <button
                                        onClick={() =>
                                            decide(item.id, 'rejected')
                                        }
                                        className="rounded-lg border border-rose-200 px-4 py-2 text-sm font-medium text-rose-700 dark:border-rose-900 dark:text-rose-300"
                                    >
                                        Reject
                                    </button>
                                    <button
                                        onClick={() =>
                                            decide(item.id, 'approved')
                                        }
                                        className="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white"
                                    >
                                        Approve output
                                    </button>
                                </div>
                            )}
                        </article>
                    );
                })}
            </div>
            {items.length === 0 && (
                <div className="rounded-2xl border border-dashed p-10 text-center text-sm text-muted-foreground">
                    Your approval inbox is clear.
                </div>
            )}
            <p className="mt-5 text-xs text-muted-foreground">
                Approval confirms review of this workflow output only. It does
                not authorize email delivery or CRM mutations.
            </p>
        </ProspectAiLayout>
    );
}
