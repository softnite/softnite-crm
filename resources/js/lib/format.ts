/** Small helpers to show numbers, times and durations the Indian way. */

/** 125 → "2m 05s",  3725 → "1h 02m" */
export function duration(seconds: number | null | undefined): string {
    const s = Math.max(0, Math.round(seconds ?? 0));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const rest = s % 60;

    if (h > 0) {
        return `${h}h ${String(m).padStart(2, '0')}m`;
    }

    return `${m}m ${String(rest).padStart(2, '0')}s`;
}

/** "15 Nov, 10:30 am" */
export function dateTime(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('en-IN', {
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
    });
}

/** "15 Nov 2026" */
export function date(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleDateString('en-IN', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

/** "5 min ago", "in 2 h" */
export function relative(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }
    const diff = (new Date(iso).getTime() - Date.now()) / 60000;
    const abs = Math.abs(diff);
    const text =
        abs < 1
            ? 'now'
            : abs < 60
              ? `${Math.round(abs)} min`
              : abs < 1440
                ? `${Math.round(abs / 60)} h`
                : `${Math.round(abs / 1440)} d`;

    if (text === 'now') {
        return 'just now';
    }

    return diff < 0 ? `${text} ago` : `in ${text}`;
}

/** 123456 → "1,23,456" */
export function number(value: number | null | undefined): string {
    return (value ?? 0).toLocaleString('en-IN');
}

/** Lead / call status keys → readable words. */
export function statusLabel(status: string): string {
    return status.replaceAll('_', ' ').replace(/^\w/, (c) => c.toUpperCase());
}

/** Colour of a status pill. */
export function statusPill(status: string): string {
    switch (status) {
        case 'qualified':
        case 'available':
        case 'active':
        case 'Success':
            return 'pill-green';
        case 'reschedule':
        case 'break':
        case 'paused':
            return 'pill-amber';
        case 'new':
            return 'pill-blue';
        case 'missed_call':
        case 'not_interested':
        case 'suspended':
            return 'pill-red';
        default:
            return 'pill-grey';
    }
}
