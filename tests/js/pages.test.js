import { describe, expect, it, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';

const pages = import.meta.glob('../../resources/js/Pages/**/*.vue', { eager: true });

const sampleProps = {
    'Chat/Index': {
        conversations: [{ id: 1, title: 'Fees', pinned: true, folder: null }, { id: 2, title: 'Trip', pinned: false, folder: 'Imported' }],
        conversation: { id: 1, title: 'Fees', provider_id: 3, model: 'llama3.2', assistant: null, knowledge_base_ids: [], share_url: null, pending_approvals: [{ id: 9, tool: 'Helpdesk: create_ticket', arguments: { title: 'x' } }],
            messages: [{ id: 1, role: 'user', content: 'Hi', images: [] }, { id: 2, role: 'assistant', content: '**Bold** and `code`\n\n```js\nlet a = 1;\n```', citations: [{ n: 1, document: 'rules.pdf', page: 2, excerpt: 'x' }], status: 'done' }] },
        providers: [{ id: 3, name: 'Ollama', models: ['llama3.2', 'qwen3'], default_model: 'llama3.2', meta: { 'llama3.2': { label: 'Llama 3.2', badges: ['fast'] }, qwen3: { label: 'Qwen3', badges: ['smart', 'bangla'] } } }],
        assistants: [{ id: 1, name: 'Teacher', starters: ['Make a lesson plan'] }], knowledgeBases: [{ id: 1, name: 'School' }],
        prompts: [{ id: 1, command: 'letter', title: 'Letter', content: 'Write to {{name}}' }], search: '',
    },
    'Knowledge/Index': { knowledgeBases: [{ id: 1, name: 'School', documents_count: 2 }], providers: [] },
    'Knowledge/Show': { knowledgeBase: { id: 1, name: 'School' }, documents: [{ id: 1, name: 'a.pdf', size: 2048, status: 'ready', chunk_count: 3 }], extensions: ['pdf'], maxKb: 20480 },
    'Assistants/Index': { templates: [{ key: 'teacher', name: 'Teacher helper', icon: 'graduation-cap', description: 'Lessons', starters: [] }], assistants: [{ id: 1, name: 'Teacher', tools: [], visibility: 'team', widget_token: 'x', widget_script: '/widget/x.js', widget_origins: [] }], providers: [], knowledgeBases: [], tools: [{ id: 'web_search', name: 'web_search' }], groups: [{ id: 1, name: 'Teachers' }], isAdmin: true },
    'Account/Edit': { tokens: [{ id: 1, name: 'cli', last_four: 'abcd', last_used_at: null }], apiBase: '/api/v1' },
    'Admin/Providers': { providers: [{ id: 1, name: 'Ollama', driver: 'ollama', models: [], key: null, enabled: true }], drivers: ['ollama', 'custom'] },
    'Admin/Users': { members: [{ id: 1, name: 'Md', email: 'a@b', role: 'owner', month_spend: 0 }, { id: 2, name: 'Rahim', email: 'r@b', role: 'pending', month_spend: 0 }], roles: ['owner', 'admin', 'member', 'viewer'],
        invites: [{ id: 1, url: 'http://x/join/abc', role: 'member', uses: 2, max_uses: 10, expires_at: '2027-01-06', usable: true }], requireApproval: true },
    'Admin/Settings': { team: { name: 'EasyIT' }, settings: { brand: { primary_color: '#2563eb' }, limits: {}, privacy: { store_message_text: true }, models_by_role: {}, signup: { require_approval: false } }, badges: ['fast', 'smart', 'bangla'],
        providers: [{ id: 1, name: 'O', models: ['qwen3:8b'], labels: [{ key: '1:qwen3:8b', model: 'qwen3:8b', label: 'Qwen3 8B', badges: ['smart', 'bangla'], custom: false, auto: { label: 'Qwen3 8B', badges: ['smart', 'bangla'] } }] }] },
    'Auth/Pending': { team: 'EasyIT' },
    'Admin/Mcp': { servers: [{ id: 1, name: 'H', url: 'https://x', tools: [{ name: 't', description: 'd' }], auto_approve: [], enabled: true }] },
    'Admin/Usage': { byUser: [{ user_id: 1, user: 'Md', calls: 3, cost_usd: 0.1 }], byModel: [], byDay: [{ day: '2026-12-29', tokens: 100, cost_usd: 0.01 }] },
    'Admin/Audit': { logs: { data: [{ id: 1, created_at: '2026-12-29', action: 'x', user: { name: 'Md' } }], links: [] } },
    'Admin/Setup': { checks: [{ label: 'Ollama (free local AI)', state: 'ok', detail: 'Found at http://127.0.0.1:11434' }, { label: 'Graphics card', state: 'info', detail: 'None found' }], ollama: { url: 'http://127.0.0.1:11434', models: ['llama3.2:3b'] }, hardware: { ram_gb: 16, gpu: null }, starterModels: [{ name: 'qwen3:8b', size: 'about 5.2 GB', note: 'Strong', fit: 'cpu', recommended: true, embedding: false }, { name: 'bge-m3', size: 'about 1.2 GB', note: 'Files', fit: 'cpu', recommended: true, embedding: true }], hasProviders: false },
    'Admin/Ollama': { provider: { id: 1, name: 'O', url: 'u', default_model: 'gemma3:4b', embedding_model: 'bge-m3', options: { keep_alive: '30m' } }, models: [{ name: 'gemma3:4b', size_gb: 3.3 }, { name: 'custom:1b', size_gb: 1 }], error: null, version: '0.13.0',
        running: [{ name: 'gemma3:4b', size_gb: 4, gpu_percent: 50 }], hardware: { ram_gb: 16, gpu: { name: 'RTX 3060', vram_gb: 12 }, manual: false },
        library: [{ name: 'gemma3:4b', size: 3.3, min_ram: 8, tags: ['chat', 'bangla'], note: 'Bangla', fit: 'gpu', installed: true }, { name: 'qwen3:8b', size: 5.2, min_ram: 16, tags: ['chat'], note: 'x', fit: 'cpu', installed: false }, { name: 'qwen3:30b', size: 19, min_ram: 32, tags: ['chat'], note: 'big', fit: 'too_big', installed: false }],
        recommended: { chat: 'qwen3:14b', embedding: 'bge-m3' },
        downloads: [{ model: 'qwen3:8b', state: 'downloading', completed: 2147483648, total: 5368709120, percent: 40, speed: 5242880, eta: 600 }, { model: 'bad:1b', state: 'failed', error: 'file does not exist', percent: 0 }] },
    'Admin/Health': { checks: [{ name: 'Database', ok: true, detail: 'sqlite' }], backups: [{ name: 'backup-2026-12-30-020000.zip', size_mb: 1.2, date: '2026-12-30 02:00' }] },
    'Admin/Groups': { groups: [{ id: 1, name: 'Teachers', users: [], models: [] }], members: [], models: [] },
    Compare: { models: [{ key: '1:a', label: 'O · a' }, { key: '1:b', label: 'O · b' }] },
    Prompts: { prompts: [{ id: 1, command: 'letter', title: 'Letter', content: 'x', visibility: 'team' }] },
    'Share/Show': { shareBrand: { name: 'X', primary_color: '#000' }, title: 'T', messages: [{ role: 'user', content: 'Hi' }] },
    'Auth/Login': { canRegister: true }, 'Auth/Register': { firstUser: true, mode: 'selfhosted' }, 'Auth/ResetPassword': { token: 't', email: 'e' },
};

describe('every page renders without errors', () => {
    for (const [path, mod] of Object.entries(pages)) {
        const name = path.replace('../../resources/js/Pages/', '').replace('.vue', '');
        it(name, () => {
            const errors = [];
            const w = mount(mod.default, { props: sampleProps[name] || {}, global: { config: { errorHandler: (e) => errors.push(e), warnHandler: () => {} } } });
            expect(errors).toEqual([]);
            expect(w.html().length).toBeGreaterThan(20);
        });
    }
});

describe('ollama page', () => {
    const Ollama = pages['../../resources/js/Pages/Admin/Ollama.vue'].default;
    it('shows progress, GPU use, fit badges and install buttons', async () => {
        const w = mount(Ollama, { props: sampleProps['Admin/Ollama'] });
        await flushPromises();
        const text = w.text();
        expect(text).toContain('40%');
        expect(text).toContain('2.0 / 5.0 GB');
        expect(text).toContain('10 min');
        expect(text).toContain('file does not exist');
        expect(text).toContain('50% GPU, rest CPU');
        expect(text).toContain('RTX 3060');
        expect(text).toContain('Uninstall');
        expect(text).toContain('custom:1b');
        // The default filter hides models that are too big for this computer.
        expect(text).not.toContain('qwen3:30b');
    });

    it('explains a stopped Ollama in plain words, with ways to fix it', async () => {
        const props = structuredClone(sampleProps['Admin/Ollama']);
        props.error = 'Ollama is not running, or this app cannot reach it. Start Ollama, then press Try again.';
        props.problem = { code: 'not_running', url: 'http://127.0.0.1:11434', tried: ['http://ollama:11434', 'http://host.docker.internal:11434'], in_docker: true, custom_url: false };
        props.models = [];
        props.hardware = { ram_gb: 5.7, gpu: null, manual: false };
        const w = mount(Ollama, { props });
        const text = w.text();
        expect(text).toContain('Ollama is not running');
        expect(text).toContain('Try again');
        expect(text).toContain('How to start Ollama');
        expect(text).toContain('host.docker.internal');
        expect(text).toContain('Without a graphics card');
        expect(text).not.toMatch(/fopen|Guzzle|StreamHandler/);
        const bundled = w.findAll('button').find((b) => b.text().includes('comes with the app'));
        await bundled.trigger('click');
        expect(w.text()).toContain('EASYIT_WITH_OLLAMA=1');
    });
});

describe('setup page', () => {
    it('shows what this computer has before anything is installed', () => {
        const Setup = pages['../../resources/js/Pages/Admin/Setup.vue'].default;
        const w = mount(Setup, { props: sampleProps['Admin/Setup'] });
        expect(w.text()).toContain('What this computer has');
        expect(w.text()).toContain('Found at http://127.0.0.1:11434');
    });
});

describe('chat page', () => {
    const Chat = pages['../../resources/js/Pages/Chat/Index.vue'].default;

    it('shows friendly model names, chat files, edit and answer actions', async () => {
        const props = structuredClone(sampleProps['Chat/Index']);
        props.conversation.files = [{ id: 1, name: 'fees.pdf', status: 'processing' }, { id: 2, name: 'rules.docx', status: 'ready' }];
        props.conversation.model = 'llama3.2';
        const w = mount(Chat, { props });
        await flushPromises();
        expect(w.text()).toContain('Llama 3.2');
        expect(w.text()).toContain('fees.pdf');
        expect(w.html()).toContain('/messages.download/2,doc'.replace('/2,doc', '/2,doc'));
        expect(w.find('[aria-label="Edit question"]').exists()).toBe(true);
        expect(w.find('[aria-label="Share to WhatsApp"]').exists()).toBe(true);
    });

    it('shows the getting started list and an assistant\'s example questions on a new chat', async () => {
        const props = { ...structuredClone(sampleProps['Chat/Index']), conversation: null, preselectAssistant: 1,
            onboarding: { steps: [{ key: 'ai', done: true, url: '/a' }, { key: 'files', done: false, url: '/b' }, { key: 'assistant', done: false, url: '/c' }, { key: 'team', done: false, url: '/d' }] } };
        const w = mount(Chat, { props });
        await flushPromises();
        expect(w.text()).toContain('Getting started');
        expect(w.text()).toContain('1/4');
        expect(w.text()).toContain('Make a lesson plan');
    });

    it('renders markdown safely, translations and citations', async () => {
        const w = mount(Chat, { props: sampleProps['Chat/Index'] });
        await flushPromises();
        expect(w.html()).toContain('<strong>Bold</strong>');
        expect(w.text()).toContain('নতুন চ্যাট');
        expect(w.text()).toContain('rules.pdf');
        expect(w.text()).toContain('Helpdesk: create_ticket');
    });

    it('strips scripts from model output', async () => {
        const props = structuredClone(sampleProps['Chat/Index']);
        props.conversation.messages[1].content = '<img src=x onerror="alert(1)"><script>alert(2)</script>ok';
        const w = mount(Chat, { props });
        await flushPromises();
        expect(w.text()).toContain('ok');
        expect(w.html()).not.toContain('onerror');
        expect(w.html()).not.toContain('<script>');
    });

    it('typing / shows saved prompts', async () => {
        const w = mount(Chat, { props: sampleProps['Chat/Index'] });
        await w.find('textarea').setValue('/let');
        expect(w.text()).toContain('/letter');
    });

    it('streams a reply into the page', async () => {
        const chunks = ['data: {"type":"start"}\n\n', 'data: {"type":"token","text":"Hello "}\n\n', 'data: {"type":"token","text":"world"}\n\n', 'data: {"type":"done","message_id":5}\n\n'];
        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            body: new ReadableStream({ start(c) { chunks.forEach((s) => c.enqueue(new TextEncoder().encode(s))); c.close(); } }),
            json: async () => ({}),
        }));
        const w = mount(Chat, { props: sampleProps['Chat/Index'] });
        await w.find('textarea').setValue('Hi again');
        await w.find('form.composer').trigger('submit');
        await flushPromises();
        await new Promise((r) => setTimeout(r, 20));
        expect(w.text()).toContain('Hello world');
    });
});
