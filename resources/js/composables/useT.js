import { usePage } from '@inertiajs/vue3';

// Translate an English string with the JSON files in /lang (en.json, bn.json).
// Unknown strings fall back to English, so the UI never shows a blank.
export function useT() {
    const page = usePage();
    return (text, replace = {}) => {
        let out = page.props.translations?.[text] ?? text;
        for (const [k, v] of Object.entries(replace)) {
            out = out.replaceAll(`:${k}`, v);
        }
        return out;
    };
}
