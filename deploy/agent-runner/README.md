# Ejecutor de agentes

Corre los trabajos largos de `aero/workspaces` (hoy: portada con IA). Puede vivir en otro servidor.

1. `useradd --system --no-create-home aero-agent`
2. `git clone https://github.com/Leonxlnx/taste-skill /opt/aero-agent/taste-skill` (commit probado: bada7b7)
3. Copiar `runner.mjs` a `/opt/aero-agent/`, Chromium a `/opt/aero-agent/chromium/`, y el binario de Claude Code.
4. Crear `/etc/aero-agent-runner.env` desde `runner.env.example`; el mismo `AERO_RUNNER_TOKEN` va en el `.env` de la plataforma.
5. Copiar `aero-agent-runner.service` a `/etc/systemd/system/` y `systemctl enable --now aero-agent-runner`.

Modos: «Normal» necesita `DEEPSEEK_API_KEY` y «Turbo» `ANTHROPIC_API_KEY`, o `CF_AIG_TOKEN` con `ANTHROPIC_UPSTREAM_URL` para ir por AI Gateway (sin probar contra Cloudflare); cada modo se ofrece solo si el ejecutor tiene su clave. El costo real de cada trabajo queda en `aero_workspaces_runs.cost_usd`.

Para clientes usar siempre `RUNNER_AUTH=api`. El modo `local` es solo para desarrollo con los tenants de `LOCAL_TENANTS`.
Prueba de un solo trabajo: `node runner.mjs --once`.
