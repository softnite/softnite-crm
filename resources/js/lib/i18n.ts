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
        for (const [key, value] of Object.entries(replace)) {
            out = out.replaceAll(`:${key}`, String(value));
        }

        return out;
    }

    return { t };
}
