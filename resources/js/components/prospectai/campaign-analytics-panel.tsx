import React, { useEffect, useState } from 'react';

type Metrics = {
    sent: number;
    replies: number;
    positive_replies: number;
    opt_outs: number;
    reply_rate: number;
    positive_reply_rate: number;
};

export default function AnalyticsPanel({ campaignId }: { campaignId: number }) {
    const [metrics, setMetrics] = useState<Metrics | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        let active = true;
        fetch(`/campaigns/${campaignId}/analytics`, {
            headers: { Accept: 'application/json' },
        })
            .then((response) => {
                if (!response.ok)
                    throw new Error('Could not load campaign analytics.');
                return response.json();
            })
            .then((data) => {
                if (active) setMetrics(data);
            })
            .catch((err) => {
                if (active) setError(err.message);
            });
        return () => {
            active = false;
        };
    }, [campaignId]);

    if (error) return <p className="text-sm text-destructive">{error}</p>;
    if (!metrics)
        return (
            <p className="text-sm text-muted-foreground">
                Loading campaign metrics…
            </p>
        );

    const items = [
        ['Sent', metrics.sent],
        ['Replies', metrics.replies],
        ['Positive replies', metrics.positive_replies],
        ['Opt-outs', metrics.opt_outs],
        ['Reply rate', `${metrics.reply_rate}%`],
        ['Positive reply rate', `${metrics.positive_reply_rate}%`],
    ];

    return (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
            {items.map(([label, value]) => (
                <div key={label} className="rounded-lg border p-4">
                    <div className="text-sm text-muted-foreground">{label}</div>
                    <div className="mt-1 text-2xl font-semibold">{value}</div>
                </div>
            ))}
        </div>
    );
}
