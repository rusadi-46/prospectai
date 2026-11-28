import $ from 'jquery';
import { useEffect, useId, useRef } from 'react';
import select2Factory from 'select2';
import { useLocale } from '@/lib/i18n';
import { translate } from '@/lib/i18n';
import { cn } from '@/lib/utils';

// The CommonJS build of select2 exports a factory; it must be called once to attach `.select2()` to our jQuery instance.
const registerSelect2 = select2Factory as unknown as (root: Window, jq: typeof $) => void;
if (typeof window !== 'undefined' && !(($.fn as unknown as Record<string, unknown>).select2)) {
    registerSelect2(window, $);
}

export type Select2Option = { value: string | number; label: string };

type Props = {
    value: string | number | null | undefined;
    onChange: (value: string) => void;
    options: Select2Option[];
    placeholder?: string;
    /** Show a search box. Default: only when there are more than 8 options. */
    searchable?: boolean;
    /** Allow clearing the selection (shows an "x"). */
    clearable?: boolean;
    disabled?: boolean;
    id?: string;
    name?: string;
    className?: string;
    'aria-label'?: string;
    /** Render the dropdown inside this element (needed inside dialogs so it is not clipped). */
    dropdownParent?: HTMLElement | null;
};

/**
 * Thin React wrapper around Select2 (jQuery plugin). React stays the source of truth for the value: the plugin is only
 * a view, kept in sync after every render and torn down on unmount. Styling lives in app.css (.select2-themed).
 */
export function Select2({
    value,
    onChange,
    options,
    placeholder,
    searchable,
    clearable,
    disabled,
    id,
    name,
    className,
    dropdownParent,
    ...rest
}: Props) {
    const ref = useRef<HTMLSelectElement>(null);
    const onChangeRef = useRef(onChange);
    const reactId = useId();
    const locale = useLocale();
    const ph = placeholder ? translate(placeholder, locale) : '';

    useEffect(() => {
        onChangeRef.current = onChange;
    });

    // Initialise once; destroy on unmount so no orphaned DOM or handlers remain.
    useEffect(() => {
        const el = ref.current;
        if (!el) return;
        const $el = $(el);
        $el.select2({
            width: '100%',
            placeholder: ph,
            allowClear: !!clearable,
            minimumResultsForSearch:
                searchable === undefined
                    ? options.length > 8
                        ? 0
                        : Infinity
                    : searchable
                      ? 0
                      : Infinity,
            dropdownParent: dropdownParent ? $(dropdownParent) : undefined,
            language: {
                noResults: () => translate('Tidak ada hasil', locale),
                searching: () => translate('Mencari…', locale),
            },
        });
        $el.on('change.select2react', () => {
            onChangeRef.current(String($el.val() ?? ''));
        });

        return () => {
            $el.off('change.select2react');
            if ($el.data('select2')) $el.select2('destroy');
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [options.length > 8, !!clearable, locale, dropdownParent]);

    // Keep the plugin's displayed value in sync with React state.
    useEffect(() => {
        const el = ref.current;
        if (!el) return;
        const $el = $(el);
        const next = value === null || value === undefined ? '' : String(value);
        if (String($el.val() ?? '') !== next) {
            $el.val(next).trigger('change.select2');
        }
    }, [value, options]);

    return (
        <select
            ref={ref}
            id={id ?? reactId}
            name={name}
            disabled={disabled}
            aria-label={rest['aria-label']}
            className={cn('select2-themed w-full', className)}
            value={value === null || value === undefined ? '' : String(value)}
            onChange={() => undefined}
            data-no-i18n
        >
            <option value="" />
            {options.map((o) => (
                <option key={String(o.value)} value={String(o.value)}>
                    {translate(o.label, locale)}
                </option>
            ))}
        </select>
    );
}
