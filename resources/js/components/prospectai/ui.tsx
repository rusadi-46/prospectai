import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Shared, minimal building blocks so every ProspectAI page looks and behaves the same. */

export function Page({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'mx-auto flex w-full max-w-[120rem] flex-col gap-8 px-5 py-8 md:px-8 lg:px-10 lg:py-10 2xl:px-14',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function PageHeader({
    title,
    description,
    actions,
    eyebrow,
}: {
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    eyebrow?: string;
}) {
    return (
        <header className="flex flex-col gap-5 border-b border-border/70 pb-7 sm:flex-row sm:items-end sm:justify-between">
            <div className="min-w-0">
                {eyebrow && <p className="eyebrow mb-3">{eyebrow}</p>}
                <h1 className="font-display text-[2rem] leading-[1.1] md:text-[2.4rem]">
                    {title}
                </h1>
                {description && (
                    <p className="mt-3 max-w-xl text-[0.95rem] leading-relaxed text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {actions && (
                <div className="flex flex-wrap items-center gap-2">
                    {actions}
                </div>
            )}
        </header>
    );
}

export function Card({
    title,
    action,
    children,
    className,
}: {
    title?: string;
    action?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'rounded-xl border border-border/80 bg-card text-card-foreground shadow-[0_1px_0_rgb(0_0_0/0.02),0_12px_32px_-18px_rgb(30_41_59/0.18)]',
                className,
            )}
        >
            {(title || action) && (
                <div className="flex flex-wrap items-baseline justify-between gap-2 px-5 pt-4 pb-1">
                    {title && (
                        <h2 className="text-[1.05rem] leading-tight font-semibold tracking-tight">
                            {title}
                        </h2>
                    )}
                    {action}
                </div>
            )}
            <div className="p-5">{children}</div>
        </section>
    );
}

/** One continuous strip of key figures separated by hairlines, instead of a row of identical boxes. */
export function StatStrip({ children }: { children: ReactNode }) {
    return (
        <div className="grid grid-cols-2 overflow-hidden rounded-xl border border-border/80 bg-card lg:grid-cols-4 [&>*]:border-border/70 [&>*:nth-child(n+3)]:border-t lg:[&>*:nth-child(n+3)]:border-t-0 [&>*:nth-child(even)]:border-l lg:[&>*:not(:first-child)]:border-l">
            {children}
        </div>
    );
}

export function Stat({
    label,
    value,
    hint,
    icon: Icon,
}: {
    label: string;
    value: ReactNode;
    hint?: string;
    icon?: LucideIcon;
}) {
    // Nilai panjang (mis. rupiah) mengikuti lebar sel dan boleh pindah baris setelah "Rp", agar tidak menimpa sel sebelah.
    const long = typeof value === 'string' && value.length > 9;
    return (
        <div className="@container min-w-0 p-5">
            <div className="eyebrow flex items-center justify-between">
                <span>{label}</span>
                {Icon && <Icon className="size-3.5 opacity-70" />}
            </div>
            <div
                className={cn(
                    'font-display mt-3 tabular-nums',
                    long
                        ? 'text-[min(2.1rem,14cqi)] leading-tight'
                        : 'text-[2.1rem] leading-none',
                )}
            >
                {long ? value.replace(/\u00a0/g, ' ') : value}
            </div>
            {hint && (
                <div className="mt-2 text-xs text-muted-foreground">{hint}</div>
            )}
        </div>
    );
}

export function EmptyState({
    title,
    description,
    action,
}: {
    title: string;
    description?: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-2 rounded-2xl border border-dashed bg-card/50 px-6 py-12 text-center">
            <p className="text-sm font-medium">{title}</p>
            {description && (
                <p className="max-w-sm text-sm text-muted-foreground">
                    {description}
                </p>
            )}
            {action && <div className="mt-2">{action}</div>}
        </div>
    );
}

const BAND: Record<string, { label: string; cls: string }> = {
    high: {
        label: 'Prioritas tinggi',
        cls: 'bg-teal-600/10 text-teal-800 ring-teal-700/20 dark:text-teal-300',
    },
    medium: {
        label: 'Menjanjikan',
        cls: 'bg-indigo-500/10 text-indigo-700 ring-indigo-600/20 dark:text-indigo-300',
    },
    low: {
        label: 'Rendah',
        cls: 'bg-amber-600/10 text-amber-800 ring-amber-700/20 dark:text-amber-300',
    },
    not_qualified: {
        label: 'Kurang cocok',
        cls: 'bg-muted text-muted-foreground ring-border',
    },
    unscored: {
        label: 'Belum dinilai',
        cls: 'bg-muted text-muted-foreground ring-border',
    },
};

export function ScoreBadge({ score, band }: { score: number; band: string }) {
    const b = BAND[band] ?? BAND.unscored;
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset',
                b.cls,
            )}
            title={b.label}
        >
            <span className="tabular-nums">{score}</span>
            <span className="hidden sm:inline">{b.label}</span>
        </span>
    );
}

const STATUS_LABEL: Record<string, string> = {
    new: 'Baru',
    audited: 'Teraudit',
    qualified: 'Terkualifikasi',
    proposal_ready: 'Proposal siap',
    contacted: 'Dihubungi',
    replied: 'Membalas',
    meeting: 'Meeting',
    negotiation: 'Negosiasi',
    won: 'Menang',
    lost: 'Gagal',
};
export const statusLabel = (s: string) =>
    STATUS_LABEL[s] ?? s.replace(/_/g, ' ');

export function StatusPill({ status }: { status: string }) {
    const tone =
        status === 'won'
            ? 'bg-teal-600/10 text-teal-800 dark:text-teal-300'
            : status === 'lost'
              ? 'bg-rose-500/10 text-rose-700 dark:text-rose-300'
              : 'bg-secondary text-secondary-foreground';
    return (
        <span
            className={cn(
                'inline-flex rounded-md px-2 py-0.5 text-xs font-medium',
                tone,
            )}
        >
            {statusLabel(status)}
        </span>
    );
}

export function ButtonLink({
    href,
    children,
    variant = 'primary',
    className,
}: {
    href: string;
    children: ReactNode;
    variant?: 'primary' | 'ghost';
    className?: string;
}) {
    return (
        <Link href={href} className={cn(btn(variant), className)}>
            {children}
        </Link>
    );
}

export const btn = (variant: 'primary' | 'ghost' | 'danger' = 'primary') =>
    cn(
        'inline-flex h-9 items-center justify-center gap-2 rounded-lg px-3.5 text-sm font-medium shadow-xs transition-all focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50',
        variant === 'primary' &&
            'bg-primary text-primary-foreground hover:bg-primary/90 active:scale-[0.98]',
        variant === 'ghost' && 'border bg-card hover:bg-accent hover:text-accent-foreground',
        variant === 'danger' &&
            'border border-destructive/30 text-destructive hover:bg-destructive/10',
    );

export const field =
    'h-9 w-full rounded-lg border bg-card px-3 text-sm placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

export const rupiah = (n: number | string | null | undefined) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(n ?? 0));

/** Indonesian mobile numbers only (08… / +628…); landlines cannot use WhatsApp. Returns null otherwise. */
export function whatsappUrl(
    phone: string | null | undefined,
    text: string,
): string | null {
    const d = (phone ?? '').replace(/\D+/g, '');
    const intl = d.startsWith('628')
        ? d
        : d.startsWith('08')
          ? '62' + d.slice(1)
          : null;
    return intl
        ? `https://wa.me/${intl}?text=${encodeURIComponent(text)}`
        : null;
}
