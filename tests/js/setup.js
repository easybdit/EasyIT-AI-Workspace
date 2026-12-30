import { vi } from 'vitest';
import { config } from '@vue/test-utils';
import { reactive } from 'vue';

// Shared Inertia page props for every component under test.
export const page = reactive({
    props: {
        brand: { name: 'EasyIT AI Workspace', primary_color: '#2563eb', logo_url: null, footer_text: 'Footer' },
        auth: { user: { id: 1, name: 'Md', role: 'owner', is_admin: true, two_factor: false }, team: { id: 1, name: 'EasyIT' }, teams: [{ id: 1, name: 'EasyIT' }] },
        locale: 'bn',
        locales: { en: 'English', bn: 'বাংলা' },
        translations: { 'New chat': 'নতুন চ্যাট', Send: 'পাঠান' },
        flash: {},
        mode: 'selfhosted',
    },
});

const route = (name, params) => `/${name}${params !== undefined ? '/' + params : ''}`;
route.current = () => false;
globalThis.route = (...a) => (a.length ? route(...a) : route);
config.global.mocks = { route: globalThis.route };

vi.mock('@inertiajs/vue3', async () => {
    const { h, defineComponent } = await import('vue');
    const formFactory = (data) => {
        const f = reactive({ ...data, errors: {}, processing: false });
        f.post = vi.fn(); f.put = vi.fn(); f.patch = vi.fn(); f.reset = vi.fn(); f.defaults = vi.fn(); f.transform = vi.fn(() => f);
        return f;
    };
    return {
        usePage: () => page,
        useForm: formFactory,
        router: { visit: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn(), get: vi.fn(), reload: vi.fn() },
        Head: defineComponent({ render: () => null }),
        Link: defineComponent({ props: ['href'], setup: (p, { slots }) => () => h('a', { href: p.href }, slots.default?.()) }),
    };
});

window.HTMLElement.prototype.scrollTo = () => {};
document.head.innerHTML = '<meta name="csrf-token" content="t">';
