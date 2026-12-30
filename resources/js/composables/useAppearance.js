import { ref } from 'vue';

// Text size and high contrast, kept on this device. The page applies them before it
// paints (see app.blade.php) so there is no jump on load.
export const FONT_SIZES = ['sm', 'md', 'lg', 'xl'];
const font = ref('md');
const contrast = ref(false);

function read() {
    try {
        font.value = localStorage.getItem('easyit-font') || 'md';
        contrast.value = localStorage.getItem('easyit-contrast') === '1';
    } catch {
        // storage blocked
    }
}

function apply() {
    const el = document.documentElement;
    el.dataset.font = font.value;
    el.classList.toggle('contrast', contrast.value);
}

export function useAppearance() {
    if (typeof window !== 'undefined') read();
    return {
        font,
        contrast,
        setFont(size) {
            font.value = size;
            try { localStorage.setItem('easyit-font', size); } catch { /* ignore */ }
            apply();
        },
        toggleContrast() {
            contrast.value = !contrast.value;
            try { localStorage.setItem('easyit-contrast', contrast.value ? '1' : '0'); } catch { /* ignore */ }
            apply();
        },
    };
}
