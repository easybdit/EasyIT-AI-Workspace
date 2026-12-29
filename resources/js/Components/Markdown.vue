<script setup>
import { computed, ref, onUpdated, onMounted } from 'vue';
import { marked } from 'marked';
import DOMPurify from 'dompurify';
import hljs from 'highlight.js/lib/common';

const props = defineProps({ text: { type: String, default: '' } });
const root = ref(null);

marked.setOptions({ gfm: true, breaks: true });

// Model output is untrusted: render markdown, then strip anything unsafe.
const html = computed(() => DOMPurify.sanitize(marked.parse(props.text || '')));

function enhance() {
    root.value?.querySelectorAll('pre code:not(.hljs)').forEach((el) => {
        hljs.highlightElement(el);
        const pre = el.parentElement;
        if (pre.querySelector('.copy-btn')) return;
        const btn = document.createElement('button');
        btn.className = 'copy-btn absolute right-2 top-2 rounded bg-slate-700 px-2 py-0.5 text-xs text-white';
        btn.textContent = 'Copy';
        btn.onclick = () => {
            navigator.clipboard.writeText(el.innerText);
            btn.textContent = '✓';
            setTimeout(() => (btn.textContent = 'Copy'), 1200);
        };
        pre.appendChild(btn);
    });
}
onMounted(enhance);
onUpdated(enhance);
</script>

<template>
    <div ref="root" class="md" v-html="html" />
</template>
