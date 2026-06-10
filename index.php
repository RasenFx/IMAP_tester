<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>IMAP Tester</title>
  <style>
    :root { --bg:#0f172a; --card:#1e293b; --line:#334155; --txt:#e2e8f0; --muted:#94a3b8; --accent:#3b82f6; --ok:#22c55e; --err:#ef4444; }
    * { box-sizing: border-box; }
    body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px;
           font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background:var(--bg); color:var(--txt); }
    .card { width:100%; max-width:460px; background:var(--card); border:1px solid var(--line);
            border-radius:14px; padding:28px; box-shadow:0 10px 40px rgba(0,0,0,.4); }
    h1 { margin:0 0 4px; font-size:20px; }
    p.sub { margin:0 0 20px; color:var(--muted); font-size:13px; }
    label { display:block; font-size:13px; margin:14px 0 6px; color:var(--muted); }
    input[type=text], input[type=number], input[type=password] {
      width:100%; padding:10px 12px; border-radius:8px; border:1px solid var(--line);
      background:#0f172a; color:var(--txt); font-size:14px; }
    input:focus { outline:none; border-color:var(--accent); }
    .row { display:flex; gap:12px; }
    .row > div { flex:1; }
    .check { display:flex; align-items:center; gap:8px; margin-top:14px; font-size:14px; }
    .check input { width:16px; height:16px; accent-color:var(--accent); }
    button { width:100%; margin-top:22px; padding:12px; border:none; border-radius:8px;
             background:var(--accent); color:#fff; font-size:15px; font-weight:600; cursor:pointer; }
    button:disabled { opacity:.6; cursor:not-allowed; }
    .result { margin-top:18px; padding:14px; border-radius:8px; font-size:13px; display:none; white-space:pre-wrap; }
    .result.ok { display:block; background:rgba(34,197,94,.12); border:1px solid var(--ok); color:#bbf7d0; }
    .result.err { display:block; background:rgba(239,68,68,.12); border:1px solid var(--err); color:#fecaca; }
  </style>
</head>
<body>
  <div class="card">
    <h1>IMAP Tester</h1>
    <p class="sub">Verifica si las credenciales de un servidor IMAP son correctas.</p>

    <form id="form" autocomplete="off" novalidate>
      <label for="host">Servidor (host)</label>
      <input type="text" id="host" placeholder="imap.gmail.com"
             autocomplete="off" data-lpignore="true" data-1p-ignore data-form-type="other" required />

      <div class="row">
        <div>
          <label for="port">Puerto</label>
          <input type="number" id="port" placeholder="993" autocomplete="off" />
        </div>
        <div>
          <label for="user">Usuario / Email</label>
          <input type="text" id="user" placeholder="usuario@dominio.com"
                 autocomplete="off" data-lpignore="true" data-1p-ignore data-form-type="other" required />
        </div>
      </div>

      <label for="password">Contraseña</label>
      <!-- type=text + estilo password: evita que el navegador lo trate como campo de login
           y ofrezca guardar/autocompletar. autocomplete=new-password refuerza el bloqueo. -->
      <input type="password" id="password" placeholder="••••••••"
             autocomplete="new-password" data-lpignore="true" data-1p-ignore data-form-type="other"
             required />

      <div class="check">
        <input type="checkbox" id="secure" checked />
        <label for="secure" style="margin:0;">Conexión segura (TLS/SSL — puerto 993)</label>
      </div>

      <div class="check">
        <input type="checkbox" id="ignoreCert" />
        <label for="ignoreCert" style="margin:0;">Ignorar errores de certificado (servidores con cert. autofirmado)</label>
      </div>

      <button type="submit" id="btn">Probar conexión</button>
    </form>

    <div class="result" id="result"></div>
  </div>

  <script>
    const form = document.getElementById('form');
    const btn = document.getElementById('btn');
    const result = document.getElementById('result');
    const secure = document.getElementById('secure');
    const port = document.getElementById('port');

    secure.addEventListener('change', () => {
      port.placeholder = secure.checked ? '993' : '143';
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      btn.disabled = true;
      btn.textContent = 'Probando...';
      // La clase base '.result' ya oculta el cuadro (display:none vía CSS).
      // No usar style.display en línea: anularía el display:block de .result.ok/.err.
      result.className = 'result';
      result.textContent = '';

      const payload = {
        host: document.getElementById('host').value.trim(),
        port: port.value.trim(),
        user: document.getElementById('user').value.trim(),
        password: document.getElementById('password').value,
        secure: secure.checked,
        ignoreCert: document.getElementById('ignoreCert').checked,
      };

      // Aborta la petición si tarda demasiado, para que SIEMPRE haya respuesta.
      const controller = new AbortController();
      const timer = setTimeout(() => controller.abort(), 20000);

      try {
        const res = await fetch('api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
          signal: controller.signal,
        });
        clearTimeout(timer);

        const text = await res.text();
        let data;
        try {
          data = JSON.parse(text);
        } catch (_) {
          // La respuesta no es JSON (error del servidor): mostramos el texto crudo.
          result.className = 'result err';
          result.textContent = '❌ Respuesta inesperada del servidor:\n' + text.slice(0, 500);
          return;
        }

        if (data.ok) {
          let html = '✅ ' + data.message + '\n';
          html += `Servidor: ${data.host}:${data.port} (${data.secure ? 'TLS' : 'sin cifrar'})`;
          if (data.mailbox) {
            html += `\nINBOX: ${data.mailbox.exists} mensajes`;
            if (data.mailbox.unseen != null) html += ` · ${data.mailbox.unseen} sin leer`;
          }
          html += `\nTiempo: ${data.elapsedMs} ms`;
          result.className = 'result ok';
          result.textContent = html;
        } else {
          result.className = 'result err';
          result.textContent = '❌ ' + data.error;
        }
      } catch (err) {
        result.className = 'result err';
        if (err.name === 'AbortError') {
          result.textContent = '❌ La prueba tardó demasiado y se canceló (servidor sin respuesta / firewall).';
        } else {
          result.textContent = '❌ Error de red al contactar el servidor.';
        }
      } finally {
        clearTimeout(timer);
        btn.disabled = false;
        btn.textContent = 'Probar conexión';
      }
    });
  </script>
</body>
</html>
