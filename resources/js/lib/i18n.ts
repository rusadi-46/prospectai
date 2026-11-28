import { useSyncExternalStore } from 'react';
import { PAIRS, PATTERNS } from '@/lib/i18n-dictionary';

export type Locale = 'id' | 'en';
export const DEFAULT_LOCALE: Locale = 'id';
const STORAGE_KEY = 'prospectai.locale';

type Rule = { re: RegExp; keys: string[]; out: string };

const toEn = new Map<string, string>();
const toId = new Map<string, string>();
for (const [id, en] of PAIRS) {
    toEn.set(id, en);
    toId.set(en, id);
}

const compile = (from: string, to: string): Rule => {
    const keys: string[] = [];
    const src = from
        .split(/(\{\w+\})/)
        .map((part) => {
            const m = part.match(/^\{(\w+)\}$/);
            if (m) {
                keys.push(m[1]);
                return '(.+?)';
            }
            return part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        })
        .join('');
    return { re: new RegExp(`^${src}$`), keys, out: to };
};

const patternsToEn: Rule[] = [];
const patternsToId: Rule[] = [];
for (const [id, en] of [...PAIRS, ...PATTERNS]) {
    if (id.includes('{')) patternsToEn.push(compile(id, en));
    if (en.includes('{')) patternsToId.push(compile(en, id));
}

function apply(rules: Rule[], text: string): string | null {
    for (const r of rules) {
        const m = text.match(r.re);
        if (m) {
            let out = r.out;
            r.keys.forEach((k, i) => {
                out = out.split(`{${k}}`).join(m[i + 1]);
            });
            return out;
        }
    }
    return null;
}

/** Translate one string into `locale`; returns the input unchanged when no entry exists. */
export function translate(text: string, locale: Locale): string {
    const lead = text.match(/^\s*/)?.[0] ?? '';
    const trail = text.match(/\s*$/)?.[0] ?? '';
    const core = text.trim();
    if (!core) return text;
    const map = locale === 'en' ? toEn : toId;
    const hit =
        map.get(core) ??
        apply(locale === 'en' ? patternsToEn : patternsToId, core);

    return hit === null || hit === undefined ? text : lead + hit + trail;
}

// ── Locale store ────────────────────────────────────────────────
let current: Locale = DEFAULT_LOCALE;
const listeners = new Set<() => void>();

export function readLocale(): Locale {
    try {
        const v = localStorage.getItem(STORAGE_KEY);
        return v === 'en' || v === 'id' ? v : DEFAULT_LOCALE;
    } catch {
        return DEFAULT_LOCALE;
    }
}

export function setLocale(next: Locale) {
    current = next;
    try {
        localStorage.setItem(STORAGE_KEY, next);
    } catch {
        // storage unavailable: keep in memory only
    }
    document.documentElement.lang = next;
    translateTree(document.body);
    translateTitle();
    listeners.forEach((l) => l());
}

export function useLocale(): Locale {
    return useSyncExternalStore(
        (cb) => {
            listeners.add(cb);
            return () => listeners.delete(cb);
        },
        () => current,
        () => DEFAULT_LOCALE,
    );
}

// ── DOM translation ─────────────────────────────────────────────
const ATTRS = ['placeholder', 'title', 'aria-label', 'alt'];
const SKIP = new Set(['SCRIPT', 'STYLE', 'CODE', 'PRE', 'TEXTAREA', 'NOSCRIPT']);

function skipped(el: Element | null): boolean {
    return !!el?.closest('[data-no-i18n], code, pre, textarea, script, style');
}

function translateNode(node: Node) {
    if (node.nodeType === Node.TEXT_NODE) {
        const parent = node.parentElement;
        if (!parent || SKIP.has(parent.tagName) || skipped(parent)) return;
        const text = node.nodeValue ?? '';
        const next = translate(text, current);
        if (next !== text) node.nodeValue = next;
        return;
    }
    if (node.nodeType !== Node.ELEMENT_NODE) return;
    const el = node as Element;
    if (SKIP.has(el.tagName) || skipped(el)) return;
    for (const a of ATTRS) {
        const v = el.getAttribute(a);
        if (v) {
            const next = translate(v, current);
            if (next !== v) el.setAttribute(a, next);
        }
    }
    el.childNodes.forEach(translateNode);
}

export function translateTree(root: Node) {
    translateNode(root);
}

function translateTitle() {
    const t = document.title;
    const parts = t.split(' - ');
    const next = parts.map((p) => translate(p, current)).join(' - ');
    if (next !== t) document.title = next;
}

let started = false;
export function startI18n() {
    if (started || typeof document === 'undefined') return;
    started = true;
    current = readLocale();
    document.documentElement.lang = current;

    const run = (records: MutationRecord[]) => {
        for (const r of records) {
            if (r.type === 'characterData') translateNode(r.target);
            else if (r.type === 'attributes') translateNode(r.target);
            else r.addedNodes.forEach(translateNode);
        }
        translateTitle();
    };
    const observer = new MutationObserver(run);
    observer.observe(document.documentElement, {
        childList: true,
        subtree: true,
        characterData: true,
        attributes: true,
        attributeFilter: ATTRS,
    });
    translateTree(document.body);
    translateTitle();
    listeners.forEach((l) => l());
}
