import { ref } from 'vue';

// Reads the server-sent events of one chat turn from a POST request.
// EventSource only does GET, so this parses the stream from fetch().
export function useChatStream() {
    const streaming = ref(false);
    let controller = null;

    async function send(url, body, onEvent) {
        streaming.value = true;
        controller = new AbortController();
        try {
            const isForm = body instanceof FormData;
            const headers = {
                Accept: 'text/event-stream',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'X-Requested-With': 'XMLHttpRequest',
            };
            if (!isForm) headers['Content-Type'] = 'application/json';
            const res = await fetch(url, {
                method: 'POST',
                headers,
                body: isForm ? body : JSON.stringify(body),
                signal: controller.signal,
            });
            if (!res.ok || !res.body) {
                let message = `Request failed (${res.status}).`;
                try {
                    message = (await res.json()).message || message;
                } catch (e) {
                    // not JSON
                }
                onEvent({ type: 'error', message });
                return;
            }
            const reader = res.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            for (;;) {
                const { value, done } = await reader.read();
                if (done) break;
                buffer += decoder.decode(value, { stream: true });
                let idx;
                while ((idx = buffer.indexOf('\n\n')) !== -1) {
                    const raw = buffer.slice(0, idx);
                    buffer = buffer.slice(idx + 2);
                    for (const line of raw.split('\n')) {
                        if (line.startsWith('data: ')) {
                            try {
                                onEvent(JSON.parse(line.slice(6)));
                            } catch (e) {
                                // ignore a broken line
                            }
                        }
                    }
                }
            }
        } catch (e) {
            if (e.name !== 'AbortError') onEvent({ type: 'error', message: e.message });
        } finally {
            streaming.value = false;
            controller = null;
        }
    }

    function stop() {
        controller?.abort();
    }

    return { streaming, send, stop };
}
