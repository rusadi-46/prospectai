import { useState, type FormEvent } from "react";
import { Head, Link, router } from "@inertiajs/react";

type Snapshot = {
    id: number;
    status: string;
    seo_score: number | null;
    captured_at: string | null;
    signals: Record<string, any> | null;
    error_message?: string | null;
};
type Competitor = {
    id: number;
    name: string;
    website_url: string;
    domain: string;
    last_scanned_at: string | null;
    last_error: string | null;
    snapshots: Snapshot[];
};
type Insight = {
    id: number;
    provider: string | null;
    status: string;
    confidence: number | null;
    ai_analysis: Record<string, any> | null;
    recommendations: any[] | null;
    error_message: string | null;
    created_at: string;
};
type Props = {
    lead: { id: number; business_name: string; website_url: string };
    competitors: Competitor[];
    benchmark: Record<string, any>;
    insights: Insight[];
};

export default function Competitors({
    lead,
    competitors,
    benchmark,
    insights,
}: Props) {
    const [name, setName] = useState("");
    const [url, setUrl] = useState("");
    const [busy, setBusy] = useState(false);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.post(
            `/leads/${lead.id}/competitors`,
            { name, website_url: url },
            {
                onSuccess: () => {
                    setName("");
                    setUrl("");
                },
            },
        );
    };
    const queue = () => {
        setBusy(true);
        router.post(
            `/leads/${lead.id}/competitors/benchmark`,
            {},
            { onFinish: () => setBusy(false) },
        );
    };
    const latest = insights[0];
    return (
        <>
            <Head title={`Competitor Intelligence — ${lead.business_name}`} />
            <main className="mx-auto max-w-[120rem] space-y-6 p-6 2xl:px-14">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <Link
                            href={`/leads/${lead.id}`}
                            className="text-sm text-primary"
                        >
                            ← {lead.business_name}
                        </Link>
                        <h1 className="mt-2 font-display text-[2rem] leading-[1.1] md:text-[2.4rem]">
                            Competitor intelligence
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {lead.business_name} · {lead.website_url}
                        </p>
                    </div>
                    <button
                        onClick={queue}
                        disabled={busy || competitors.length === 0}
                        className="rounded-lg bg-primary font-medium shadow-xs transition-colors hover:bg-primary/90 px-4 py-2 text-primary-foreground disabled:opacity-50"
                    >
                        {busy ? "Queuing…" : "Run benchmark & AI analysis"}
                    </button>
                </div>
                <section className="grid gap-4 sm:grid-cols-3">
                    <Metric
                        label="Competitors"
                        value={benchmark.competitor_count ?? 0}
                    />
                    <Metric
                        label="Scanned"
                        value={benchmark.scanned_count ?? 0}
                    />
                    <Metric
                        label="Average heuristic SEO"
                        value={
                            benchmark.average_competitor_seo_heuristic ?? "—"
                        }
                    />
                </section>
                <section className="rounded-2xl border bg-card p-5 shadow-sm">
                    <h2 className="mb-4 text-lg font-semibold">
                        Add competitor website
                    </h2>
                    <form
                        onSubmit={submit}
                        className="grid gap-3 md:grid-cols-[1fr_2fr_auto]"
                    >
                        <input
                            required
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            placeholder="Competitor name"
                            className="rounded-lg border px-3 py-2"
                        />
                        <input
                            required
                            type="url"
                            value={url}
                            onChange={(e) => setUrl(e.target.value)}
                            placeholder="https://competitor.example"
                            className="rounded-lg border px-3 py-2"
                        />
                        <button className="rounded-lg border px-4 py-2">
                            Add competitor
                        </button>
                    </form>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Only public homepage signals are collected. Add websites
                        you are authorized to assess.
                    </p>
                </section>
                <section className="rounded-2xl border bg-card p-5 shadow-sm">
                    <h2 className="mb-4 text-lg font-semibold">
                        Competitor snapshots
                    </h2>
                    {competitors.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No competitors added yet.
                        </p>
                    ) : (
                        <div className="divide-y">
                            {competitors.map((c) => {
                                const s = c.snapshots?.[0];
                                return (
                                    <div
                                        key={c.id}
                                        className="flex flex-wrap items-center justify-between gap-3 py-4"
                                    >
                                        <div>
                                            <div className="font-medium">
                                                {c.name}
                                            </div>
                                            <a
                                                className="text-sm text-primary"
                                                href={c.website_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                {c.domain}
                                            </a>
                                            <div className="mt-1 text-xs text-muted-foreground">
                                                {s?.captured_at
                                                    ? `Scanned ${new Date(s.captured_at).toLocaleString()}`
                                                    : c.last_error ||
                                                      "Not scanned yet"}
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-3">
                                            <span className="rounded-full bg-muted px-3 py-1 text-sm">
                                                {s?.seo_score ?? "—"} / 100
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {s?.status ?? "pending"}
                                            </span>
                                            <button
                                                onClick={() =>
                                                    router.delete(
                                                        `/leads/${lead.id}/competitors/${c.id}`,
                                                    )
                                                }
                                                className="text-sm text-destructive"
                                            >
                                                Remove
                                            </button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>
                <section className="grid gap-4 lg:grid-cols-2">
                    <div className="rounded-2xl border bg-card p-5">
                        <h2 className="mb-3 text-lg font-semibold">
                            Observed comparison gaps
                        </h2>
                        {(benchmark.target_gaps ?? []).length ? (
                            <ul className="list-disc space-y-2 pl-5 text-sm">
                                {benchmark.target_gaps.map(
                                    (g: string, i: number) => (
                                        <li key={i}>{g}</li>
                                    ),
                                )}
                            </ul>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                No evidence-based gaps found yet. Run a lead
                                crawl and competitor benchmark.
                            </p>
                        )}
                    </div>
                    <div className="rounded-2xl border bg-card p-5">
                        <h2 className="mb-3 text-lg font-semibold">
                            Latest AI analysis
                        </h2>
                        {!latest ? (
                            <p className="text-sm text-muted-foreground">
                                No AI report yet.
                            </p>
                        ) : (
                            <>
                                <div className="mb-2 text-xs text-muted-foreground">
                                    {latest.provider ?? "AI"} · {latest.status}{" "}
                                    · Confidence {latest.confidence ?? "—"}%
                                </div>
                                {latest.status === "failed" ? (
                                    <p className="text-sm text-destructive">
                                        {latest.error_message}
                                    </p>
                                ) : (
                                    <>
                                        <p className="text-sm">
                                            {latest.ai_analysis
                                                ?.executive_summary ??
                                                "Analysis is being prepared."}
                                        </p>
                                        <h3 className="mt-4 font-medium">
                                            Prioritized actions
                                        </h3>
                                        <ul className="mt-2 list-disc space-y-1 pl-5 text-sm">
                                            {(latest.recommendations ?? [])
                                                .slice(0, 6)
                                                .map((item: any, i: number) => (
                                                    <li key={i}>
                                                        {typeof item ===
                                                        "string"
                                                            ? item
                                                            : (item.title ??
                                                              item.action ??
                                                              item.description ??
                                                              JSON.stringify(
                                                                  item,
                                                              ))}
                                                    </li>
                                                ))}
                                        </ul>
                                    </>
                                )}
                            </>
                        )}
                    </div>
                </section>
                <p className="text-xs text-muted-foreground">
                    Scores are lightweight homepage heuristics, not Google
                    rankings, traffic estimates, Lighthouse scores, or proof of
                    competitor performance. Validate findings before using them
                    in client proposals.
                </p>
            </main>
        </>
    );
}

function Metric({ label, value }: { label: string; value: string | number }) {
    return (
        <div className="rounded-2xl border bg-card p-4">
            <div className="text-sm text-muted-foreground">{label}</div>
            <div className="mt-1 font-display text-[2rem] leading-none">
                {value}
            </div>
        </div>
    );
}
