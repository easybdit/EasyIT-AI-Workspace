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
        if (pre.querySelector('.code-head')) return;
        const lang = [...el.classList].find((c) => c.startsWith('language-'))?.slice(9) || el.result?.language || 'code';
        const head = document.createElement('div');
        head.className = 'code-head';
        const label = document.createElement('span');
        label.textContent = lang;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'copy-btn';
        btn.textContent = 'Copy';
        btn.onclick = () => {
            navigator.clipboard?.writeText(el.innerText);
            btn.textContent = 'Copied';
            setTimeout(() => (btn.textContent = 'Copy'), 1400);
        };
        head.append(label, btn);
        pre.prepend(head);
    });
}
onMounted(enhance);
onUpdated(enhance);
</script>

<template>
    <div ref="root" class="md" v-html="html" />
</template>
