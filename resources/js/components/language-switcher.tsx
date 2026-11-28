import { setLocale, useLocale } from '@/lib/i18n';
import type { Locale } from '@/lib/i18n';
import { cn } from '@/lib/utils';

const OPTIONS: { value: Locale; label: string; name: string }[] = [
    { value: 'id', label: 'ID', name: 'Bahasa Indonesia' },
    { value: 'en', label: 'EN', name: 'English' },
];

export function LanguageSwitcher({ className }: { className?: string }) {
    const locale = useLocale();

    return (
        <div
            data-no-i18n
            role="group"
            aria-label="Language"
            className={cn(
                'inline-flex rounded-lg border border-border/80 bg-card/60 p-0.5 text-[0.6875rem] font-semibold tracking-wide',
                className,
            )}
        >
            {OPTIONS.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    title={o.name}
                    aria-pressed={locale === o.value}
                    onClick={() => setLocale(o.value)}
                    className={cn(
                        'rounded-md px-2.5 py-1 transition-colors',
                        locale === o.value
                            ? 'bg-primary text-primary-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}
