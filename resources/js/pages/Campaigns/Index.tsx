import React, { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';

type Campaign = {
    id: number;
    name: string;
    status: string;
    recipients_count: number;
    created_at: string;
};
export default function Index({
    campaigns,
    stats,
}: {
    campaigns: Campaign[];
    stats: Record<string, number>;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        name: '',
        description: '',
        sender_name: '',
        sender_email: '',
        reply_to: '',
        steps: [
            {
                delay_days: 0,
                subject_template: 'A few ideas for {{business_name}}',
                body_template:
                    'Hi {{business_name}},\n\nI was reviewing {{website_url}} and noticed {{opportunity_summary}}.\n\nA few observations:\n{{audit_evidence}}\n\nWould you be open to a short conversation about practical improvements?\n\nBest regards,',
            },
        ],
    });
    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.post('/campaigns');
    }
    return (
        <>
            <Head title="Email Campaigns" />
            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="font-display text-[2rem] leading-[1.1] md:text-[2.4rem]">
                            Sales Campaigns
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Personalized outreach with mandatory human approval.
                        </p>
                    </div>
                    <button
                        onClick={() => setOpen(!open)}
                        className="rounded-lg bg-primary px-4 py-2 text-primary-foreground"
                    >
                        Create campaign
                    </button>
                </div>
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {[
                        ['Campaigns', stats.campaigns],
                        ['Active', stats.active],
                        ['Draft messages', stats.pending_approval],
                        ['Sent messages', stats.sent],
                    ].map(([k, v]) => (
                        <div
                            key={k}
                            className="rounded-2xl border bg-card p-4"
                        >
                            <div className="text-sm text-muted-foreground">{k}</div>
                            <div className="mt-2 font-display text-[2rem] leading-none">
                                {v}
                            </div>
                        </div>
                    ))}
                </div>
                {open && (
                    <form
                        onSubmit={submit}
                        className="space-y-3 rounded-2xl border bg-card p-4"
                    >
                        <h2 className="font-semibold">New campaign</h2>
                        <input
                            required
                            placeholder="Campaign name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            className="w-full rounded border p-2"
                        />
                        <textarea
                            placeholder="Description / target segment"
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                            className="w-full rounded border p-2"
                        />
                        <div className="grid gap-2 md:grid-cols-3">
                            <input
                                placeholder="Sender name"
                                value={form.data.sender_name}
                                onChange={(e) =>
                                    form.setData('sender_name', e.target.value)
                                }
                                className="rounded border p-2"
                            />
                            <input
                                placeholder="Sender email"
                                value={form.data.sender_email}
                                onChange={(e) =>
                                    form.setData('sender_email', e.target.value)
                                }
                                className="rounded border p-2"
                            />
                            <input
                                placeholder="Reply-to"
                                value={form.data.reply_to}
                                onChange={(e) =>
                                    form.setData('reply_to', e.target.value)
                                }
                                className="rounded border p-2"
                            />
                        </div>
                        <div className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                            Campaign starts as draft. No email is sent until the
                            campaign is activated and each message is
                            individually approved.
                        </div>
                        <button
                            disabled={form.processing}
                            className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2 text-primary-foreground"
                        >
                            Save draft
                        </button>
                    </form>
                )}
                <div className="overflow-x-auto rounded-2xl border bg-card">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/60">
                            <tr>
                                <th className="p-3">Campaign</th>
                                <th className="p-3">Recipients</th>
                                <th className="p-3">Status</th>
                                <th className="hidden p-3 sm:table-cell">Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            {campaigns.map((c) => (
                                <tr
                                    key={c.id}
                                    className="border-t"
                                >
                                    <td className="p-3">
                                        <a
                                            className="font-medium text-primary"
                                            href={`/campaigns/${c.id}`}
                                        >
                                            {c.name}
                                        </a>
                                    </td>
                                    <td className="p-3">
                                        {c.recipients_count}
                                    </td>
                                    <td className="p-3 capitalize">
                                        {c.status}
                                    </td>
                                    <td className="hidden p-3 sm:table-cell">
                                        {new Date(
                                            c.created_at,
                                        ).toLocaleDateString()}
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
