import { onBeforeUnmount, ref } from 'vue';

// Voice in the browser: speech to text for the message box, and reading answers aloud.
// Chrome and Edge send the audio to their own speech service; Firefox has no speech input.
export function useSpeech(localeRef) {
    const Recognition = typeof window !== 'undefined' ? window.SpeechRecognition || window.webkitSpeechRecognition : null;
    const canListen = !!Recognition;
    const canSpeak = typeof window !== 'undefined' && 'speechSynthesis' in window;
    const listening = ref(false);
    const speakingId = ref(null);
    let rec = null;

    const lang = () => (localeRef.value === 'bn' ? 'bn-BD' : 'en-US');

    function listen(onText) {
        if (!canListen) return;
        if (listening.value) {
            rec?.stop();
            return;
        }
        rec = new Recognition();
        rec.lang = lang();
        rec.interimResults = true;
        rec.continuous = false;
        let finalText = '';
        rec.onresult = (e) => {
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                const r = e.results[i];
                if (r.isFinal) finalText += r[0].transcript;
                else interim += r[0].transcript;
            }
            onText(finalText + interim, false);
        };
        rec.onend = () => {
            listening.value = false;
            onText(finalText, true);
        };
        rec.onerror = () => (listening.value = false);
        listening.value = true;
        rec.start();
    }

    function plain(markdown) {
        return markdown.replace(/```[\s\S]*?```/g, ' ').replace(/[#*_>`|[\]()-]/g, ' ').replace(/\s+/g, ' ').trim();
    }

    function speak(id, text) {
        if (!canSpeak) return;
        window.speechSynthesis.cancel();
        if (speakingId.value === id) {
            speakingId.value = null;
            return;
        }
        const u = new SpeechSynthesisUtterance(plain(text));
        // Bangla letters in the answer: use a Bangla voice when the device has one.
        u.lang = /[\u0980-\u09FF]/.test(text) ? 'bn-BD' : 'en-US';
        const voice = window.speechSynthesis.getVoices().find((v) => v.lang?.toLowerCase().startsWith(u.lang.slice(0, 2)));
        if (voice) u.voice = voice;
        u.onend = () => (speakingId.value = null);
        speakingId.value = id;
        window.speechSynthesis.speak(u);
    }

    onBeforeUnmount(() => {
        rec?.abort?.();
        if (canSpeak) window.speechSynthesis.cancel();
    });

    return { canListen, canSpeak, listening, speakingId, listen, speak };
}
