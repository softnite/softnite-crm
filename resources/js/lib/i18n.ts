import { usePage } from '@inertiajs/vue3';

/**
 * App translations. The English sentence is the key; lang/{code}.json holds the other languages.
 *
 *   const { t } = useT();
 *   t('Good morning, :name', { name: 'Pooja' })
 *
 * A missing translation simply shows the English text.
 */
export function useT() {
    const page = usePage();

    function t(text: string, replace: Record<string, string | number> = {}): string {
        let out = page.props.translations?.[text] ?? text;
        // Longer names first, so ":price" is not replaced inside ":prices"
        const values = Object.entries(replace).sort(([a], [b]) => b.length - a.length);
        for (const [key, value] of values) {
            out = out.replaceAll(`:${key}`, String(value));
        }

        return out;
    }

    return { t };
}
