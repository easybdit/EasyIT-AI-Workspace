<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $assistant->name }}</title>
<style>
  :root { --brand: {{ $brand['primary_color'] }}; }
  * { box-sizing: border-box; }
  body { margin: 0; font: 14px/1.5 system-ui, 'Noto Sans Bengali', sans-serif; display: flex; flex-direction: column; height: 100vh; color: #0f172a; }
  header { background: var(--brand); color: #fff; padding: 12px 14px; font-weight: 600; }
  #log { flex: 1; overflow-y: auto; padding: 12px; display: flex; flex-direction: column; gap: 8px; }
  .m { max-width: 85%; padding: 8px 12px; border-radius: 14px; white-space: pre-wrap; overflow-wrap: anywhere; }
  .u { align-self: flex-end; background: var(--brand); color: #fff; }
  .a { align-self: flex-start; background: #f1f5f9; }
  form { display: flex; gap: 6px; padding: 10px; border-top: 1px solid #e2e8f0; }
  input { flex: 1; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font: inherit; }
  button { background: var(--brand); color: #fff; border: 0; border-radius: 10px; padding: 0 14px; font: inherit; cursor: pointer; }
  small { text-align: center; color: #64748b; padding: 0 0 6px; }
</style>
</head>
<body>
<header>{{ $assistant->name }}</header>
<div id="log" aria-live="polite"></div>
<form id="f"><input id="q" maxlength="4000" placeholder="Type your question" autocomplete="off" aria-label="Message"><button>Send</button></form>
<small>{{ $brand['name'] }} · AI answers can be wrong</small>
<script>
(function () {
  var key = 'easyit-widget-{{ substr(md5($assistant->widget_token), 0, 8) }}';
  var history = JSON.parse(sessionStorage.getItem(key) || '[]');
  var log = document.getElementById('log'), q = document.getElementById('q'), busy = false;
  function add(role, text) { var d = document.createElement('div'); d.className = 'm ' + (role === 'user' ? 'u' : 'a'); d.textContent = text; log.appendChild(d); log.scrollTop = log.scrollHeight; return d; }
  @if ($assistant->widget_greeting) add('assistant', @json($assistant->widget_greeting)); @endif
  history.forEach(function (m) { add(m.role, m.content); });
  document.getElementById('f').onsubmit = async function (e) {
    e.preventDefault(); var text = q.value.trim(); if (!text || busy) return;
    busy = true; q.value = ''; add('user', text); history.push({ role: 'user', content: text });
    var out = add('assistant', '…'), answer = '';
    try {
      var res = await fetch(@json($endpoint), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'text/event-stream' }, body: JSON.stringify({ messages: history.slice(-10) }) });
      if (res.status === 429) { out.textContent = 'Too many messages. Please wait a minute.'; return; }
      var reader = res.body.getReader(), dec = new TextDecoder(), buf = '';
      for (;;) { var r = await reader.read(); if (r.done) break; buf += dec.decode(r.value, { stream: true });
        var i; while ((i = buf.indexOf('\n\n')) !== -1) { var line = buf.slice(0, i); buf = buf.slice(i + 2);
          if (line.indexOf('data: ') === 0) { var ev = JSON.parse(line.slice(6));
            if (ev.type === 'token') { answer += ev.text; out.textContent = answer; log.scrollTop = log.scrollHeight; }
            if (ev.type === 'error') out.textContent = ev.message; } } }
      if (answer) { history.push({ role: 'assistant', content: answer }); sessionStorage.setItem(key, JSON.stringify(history.slice(-20))); }
    } catch (err) { out.textContent = 'Connection problem. Please try again.'; }
    finally { busy = false; }
  };
})();
</script>
</body>
</html>
