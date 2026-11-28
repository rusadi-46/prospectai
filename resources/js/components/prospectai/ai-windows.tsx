import { cn } from "@/lib/utils";

/** One usage window as reported by AiGate::windows(). `resets_at` is null until the window has started. */
export type AiWindow = {
    key: "five_hour" | "week";
    label: string;
    used: number;
    cap: number;
    remaining: number;
    requests: number;
    resets_at: string | null;
};

const TITLES: Record<AiWindow["key"], string> = {
    five_hour: "Token per 5 jam",
    week: "Token mingguan",
};

const nf = (n: number) => new Intl.NumberFormat("id-ID").format(n);
const at = (iso: string) =>
    new Intl.DateTimeFormat("id-ID", {
        day: "numeric",
        month: "short",
        hour: "2-digit",
        minute: "2-digit",
    }).format(new Date(iso));

export function AiWindowMeters({ windows }: { windows: AiWindow[] }) {
    return (
        <div className="space-y-3">
            {windows.map((w) => {
                const pct =
                    w.cap > 0
                        ? Math.min(100, Math.round((w.used / w.cap) * 100))
                        : 100;

                return (
                    <div key={w.key}>
                        <div className="mb-1.5 flex items-baseline justify-between gap-2 text-xs tabular-nums">
                            <span>{TITLES[w.key]}</span>
                            <span className="text-muted-foreground">
                                {`${nf(w.used)} / ${nf(w.cap)}`}
                            </span>
                        </div>
                        <div
                            className="h-2 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            aria-label={TITLES[w.key]}
                            aria-valuemin={0}
                            aria-valuemax={w.cap}
                            aria-valuenow={Math.min(w.used, w.cap)}
                        >
                            <div
                                className={cn(
                                    "h-full rounded-full",
                                    pct >= 80
                                        ? "bg-amber-500"
                                        : "bg-primary/70",
                                )}
                                style={{
                                    width: `${Math.max(pct, w.used > 0 ? 2 : 0)}%`,
                                }}
                            />
                        </div>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {w.resets_at
                                ? `Batas direset ${at(w.resets_at)}`
                                : "Dihitung mulai permintaan berikutnya"}
                        </p>
                    </div>
                );
            })}
        </div>
    );
}
