import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    Cpu,
    Gauge,
    Lightbulb,
    Radar,
    RefreshCw,
} from 'lucide-react';
import { useState } from 'react';

type Recommendation = {
    id: number;
    service_key: string;
    title: string;
    reason: string;
    priority: 'high' | 'medium' | 'low';
    opportunity_score: number;
};

type Profile = {
    cms?: string[];
    frameworks?: string[];
    analytics?: string[];
    marketing_tools?: string[];
    confidence?: number;
} | null;

type LeadItem = {
    id: number;
    business_name: string;
    website_url: string;
    city?: string | null;
    technology_profile?: Profile;
    opportunity_recommendations?: Recommendation[];
    lighthouse_report?: {
        status: string;
        scores?: Record<string, number | null>;
    } | null;
    latest_audit?: {
        overall_score: number;
        scores?: Record<string, number>;
    } | null;
};

type Props = {
    leads: {
        data: LeadItem[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    stats: {
        profiles: number;
        recommendations: number;
        lighthouse_completed: number;
    };
};

function Metric({
    label,
    value,
    icon: Icon,
}: {
    label: string;
    value: number;
    icon: typeof Activity;
}) {
    return (
        <div className="rounded-2xl border bg-card p-4 shadow-sm">
            <div className="flex items-center justify-between text-sm text-muted-foreground">
                <span>{label}</span>
                <Icon className="h-4 w-4" />
            </div>
            <div className="mt-2 font-display text-[2rem] leading-none">
                {value.toLocaleString()}
            </div>
        </div>
    );
}

export default function IntelligenceIndex({ leads, stats }: Props) {
    const [running, setRunning] = useState<number | null>(null);
    const run = (id: number) => {
        setRunning(id);
        router.post(
            `/leads/${id}/intelligence/run`,
            {},
            { onFinish: () => setRunning(null) },
        );
    };

    return (
        <>
            <Head title="Website Intelligence" />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2">
                            <Radar className="h-5 w-5" />
                            <h1 className="font-display text-[2rem] leading-[1.1] md:text-[2.4rem]">
                                Website Intelligence
                            </h1>
                        </div>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Technology fingerprints, technical audit findings,
                            and service opportunities.
                        </p>
                    </div>
                    <Link
                        href="/leads"
                        className="text-sm underline underline-offset-4"
                    >
                        Manage leads
                    </Link>
                </div>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <Metric
                        label="Technology profiles"
                        value={stats.profiles}
                        icon={Cpu}
                    />
                    <Metric
                        label="Suggested opportunities"
                        value={stats.recommendations}
                        icon={Lightbulb}
                    />
                    <Metric
                        label="Lighthouse reports"
                        value={stats.lighthouse_completed}
                        icon={Gauge}
                    />
                </div>

                <div className="space-y-3">
                    {leads.data.map((lead) => (
                        <section
                            key={lead.id}
                            className="rounded-2xl border bg-card p-4 shadow-sm"
                        >
                            <div className="flex flex-col justify-between gap-3 lg:flex-row lg:items-start">
                                <div className="min-w-0">
                                    <h2 className="font-semibold">
                                        {lead.business_name}
                                    </h2>
                                    <a
                                        href={lead.website_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-sm break-all text-muted-foreground underline"
                                    >
                                        {lead.website_url}
                                    </a>
                                    {lead.city && (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {lead.city}
                                        </p>
                                    )}
                                </div>
                                <div className="flex shrink-0 flex-wrap gap-2">
                                    <Link
                                        href={`/leads/${lead.id}/competitors`}
                                        className="inline-flex items-center justify-center rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted"
                                    >
                                        Competitors
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => run(lead.id)}
                                        disabled={running === lead.id}
                                        className="inline-flex items-center justify-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50"
                                    >
                                        <RefreshCw
                                            className={`h-4 w-4 ${running === lead.id ? 'animate-spin' : ''}`}
                                        />
                                        {running === lead.id
                                            ? 'Queueing…'
                                            : 'Run intelligence'}
                                    </button>
                                </div>
                            </div>

                            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                                <div>
                                    <div className="mb-2 flex items-center gap-2 text-sm font-medium">
                                        <Cpu className="h-4 w-4" /> Technology
                                        detected
                                    </div>
                                    {lead.technology_profile ? (
                                        <div className="flex flex-wrap gap-2">
                                            {[
                                                ...(lead.technology_profile
                                                    .cms ?? []),
                                                ...(lead.technology_profile
                                                    .frameworks ?? []),
                                                ...(lead.technology_profile
                                                    .analytics ?? []),
                                                ...(lead.technology_profile
                                                    .marketing_tools ?? []),
                                            ].map((tech) => (
                                                <span
                                                    key={tech}
                                                    className="rounded-full bg-muted px-2.5 py-1 text-xs"
                                                >
                                                    {tech}
                                                </span>
                                            ))}
                                            {lead.technology_profile
                                                .confidence !== undefined && (
                                                <span className="text-xs text-muted-foreground">
                                                    Confidence{' '}
                                                    {
                                                        lead.technology_profile
                                                            .confidence
                                                    }
                                                    %
                                                </span>
                                            )}
                                        </div>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            No technology profile yet. Run
                                            intelligence after crawling.
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <div className="mb-2 flex items-center gap-2 text-sm font-medium">
                                        <Lightbulb className="h-4 w-4" />{' '}
                                        Service opportunities
                                    </div>
                                    {lead.opportunity_recommendations
                                        ?.length ? (
                                        <div className="space-y-2">
                                            {lead.opportunity_recommendations
                                                .slice(0, 4)
                                                .map((item) => (
                                                    <div
                                                        key={item.id}
                                                        className="flex items-start justify-between gap-3 rounded-lg bg-muted/50 p-2.5"
                                                    >
                                                        <div>
                                                            <div className="text-sm font-medium">
                                                                {item.title}
                                                            </div>
                                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                                {item.reason}
                                                            </p>
                                                        </div>
                                                        <span className="shrink-0 text-xs font-semibold">
                                                            {
                                                                item.opportunity_score
                                                            }
                                                            /100
                                                        </span>
                                                    </div>
                                                ))}
                                        </div>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            No recommendations generated yet.
                                        </p>
                                    )}
                                </div>
                            </div>

                            {lead.latest_audit && (
                                <div className="mt-4 flex flex-wrap gap-3 border-t pt-3 text-xs text-muted-foreground">
                                    <span className="font-medium">
                                        Rules audit ·{' '}
                                        {lead.latest_audit.overall_score}/100
                                    </span>
                                    {Object.entries(
                                        lead.latest_audit.scores ?? {},
                                    ).map(([key, value]) => (
                                        <span key={key}>
                                            {key}: {value}
                                        </span>
                                    ))}
                                </div>
                            )}
                            {lead.lighthouse_report && (
                                <div className="mt-4 flex flex-wrap gap-3 border-t pt-3 text-xs text-muted-foreground">
                                    <span className="font-medium">
                                        Lighthouse ·{' '}
                                        {lead.lighthouse_report.status}
                                    </span>
                                    {Object.entries(
                                        lead.lighthouse_report.scores ?? {},
                                    ).map(([key, value]) => (
                                        <span key={key}>
                                            {key}: {value ?? '—'}
                                        </span>
                                    ))}
                                </div>
                            )}
                        </section>
                    ))}
                    {!leads.data.length && (
                        <div className="rounded-2xl border border-dashed p-10 text-center text-sm text-muted-foreground">
                            No leads with websites yet. Add a lead and crawl its
                            website to start.
                        </div>
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    {leads.links.map((link, index) => (
                        <button
                            key={index}
                            disabled={!link.url}
                            onClick={() => link.url && router.visit(link.url)}
                            className={`rounded-md border px-3 py-1.5 text-sm ${link.active ? 'bg-primary text-primary-foreground' : 'disabled:opacity-40'}`}
                        >
                            {link.label
                                .replace('&laquo;', '‹')
                                .replace('&raquo;', '›')}
                        </button>
                    ))}
                </div>
            </div>
        </>
    );
}
