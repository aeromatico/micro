#!/usr/bin/env node
/**
 * Ejecutor de agentes de Aero. Pide trabajos a la plataforma por HTTP, corre cada uno
 * con `claude -p` dentro de un sandbox de systemd (sin /www, sin base, sin claves) y
 * devuelve los archivos en un .zip. No lee ningún archivo de la plataforma.
 *
 * Uso: node runner.mjs [--once]      Configuración por entorno (ver runner.env.example).
 */
import { spawn, execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { Readable, pipeline } from 'node:stream';

const env = (name, fallback) => {
  const value = process.env[name] ?? fallback;
  if (value === undefined) { console.error('Falta la variable ' + name); process.exit(1); }
  return value;
};

const PLATFORM = env('PLATFORM_URL').replace(/\/$/, '');
const TOKEN = env('AERO_RUNNER_TOKEN');
// Proveedores que este ejecutor puede atender. «Normal» usa deepseek; «Turbo», anthropic.
const LOCAL = env('RUNNER_AUTH', 'api') === 'local';          // desarrollo: Turbo con la sesión de Claude del servidor
const PROVIDERS = {
  deepseek: { url: env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com/anthropic'), key: env('DEEPSEEK_API_KEY', '') },
  anthropic: { url: env('ANTHROPIC_UPSTREAM_URL', 'https://api.anthropic.com'), key: env('ANTHROPIC_API_KEY', '') },
};
// Cloudflare AI Gateway con Unified Billing: «Turbo» sin clave de Anthropic (ANTHROPIC_UPSTREAM_URL = …/<cuenta>/<gateway>/anthropic).
PROVIDERS.anthropic.gateway = env('CF_AIG_TOKEN', '');
const hasCredential = (name) => Boolean(PROVIDERS[name].key || PROVIDERS[name].gateway);
const SUPPORTED = Object.keys(PROVIDERS).filter((name) => hasCredential(name) || (name === 'anthropic' && LOCAL));
const providerOf = (model) => (model.startsWith('deepseek') ? 'deepseek' : 'anthropic');
const useSession = (job) => LOCAL && providerOf(job.model) === 'anthropic' && !hasCredential('anthropic');
const LOCAL_TENANTS = env('LOCAL_TENANTS', '').split(',').filter(Boolean);
const WORK = env('WORK_ROOT', '/var/lib/aero-agent/runs');
const SKILLS = env('SKILLS_DIR', '/opt/aero-agent/taste-skill');
const CLAUDE = fs.realpathSync(env('CLAUDE_BIN'));
const CHROME = env('CHROME_BIN');
const NODE_DIR = env('NODE_DIR');
const RUN_USER = env('RUN_USER', 'aero-agent');          // en desarrollo puede ser nobody
const BUDGET = env('MAX_BUDGET_USD', '4');
const ONCE = process.argv.includes('--once');

const api = (route, options = {}) => fetch(PLATFORM + '/api/v1/runner/' + route, {
  ...options,
  headers: { Authorization: 'Bearer ' + TOKEN, Accept: 'application/json', ...(options.headers ?? {}) },
  signal: AbortSignal.timeout(120_000),
});

/** USD por millón [leído de caché, entrada, salida], fuera de hora punta. Fuente: api-docs.deepseek.com/quick_start/pricing */
const DEEPSEEK_PRICES = { 'deepseek-flash': [0.003, 0.15, 0.6], 'deepseek-v4-pro': [0.022, 0.66, 1.98] };

/** Claude Code no conoce el precio de DeepSeek: se calcula por tokens (en hora punta cuesta el doble). */
function deepseekCost(model, u) {
  const [hit, miss, out] = DEEPSEEK_PRICES[model] ?? DEEPSEEK_PRICES['deepseek-v4-pro'];
  const now = new Date(), hour = now.getUTCHours(), day = now.getUTCDay();
  const peak = day >= 1 && day <= 5 && ((hour >= 1 && hour < 4) || (hour >= 6 && hour < 10)) ? 2 : 1;
  return peak * ((u.cache_read_input_tokens ?? 0) * hit + ((u.input_tokens ?? 0) + (u.cache_creation_input_tokens ?? 0)) * miss + (u.output_tokens ?? 0) * out) / 1e6;
}

/** Intermediario local: el sandbox solo conoce un pase del trabajo; la clave real se agrega aquí. */
function startProxy(jobToken, model) {
  const provider = PROVIDERS[providerOf(model)];
  const server = http.createServer(async (req, res) => {
    const sent = req.headers['x-api-key'] ?? req.headers.authorization?.replace(/^Bearer /, '');
    if (sent !== jobToken || req.method !== 'POST' || !req.url.startsWith('/v1/messages')) {
      res.writeHead(403).end(); return;
    }
    try {
      const chunks = [];
      for await (const chunk of req) chunks.push(chunk);
      const body = JSON.parse(Buffer.concat(chunks));
      body.model = model;
      const headers = { 'content-type': 'application/json' };
      // Sin clave propia no se manda x-api-key: la clave en el pedido anularía el saldo del gateway.
      if (provider.key) headers['x-api-key'] = provider.key;
      if (provider.gateway) headers['cf-aig-authorization'] = 'Bearer ' + provider.gateway;
      if (providerOf(model) === 'deepseek') headers.authorization = 'Bearer ' + provider.key;
      for (const name of ['anthropic-version', 'anthropic-beta']) if (req.headers[name]) headers[name] = req.headers[name];
      const upstream = await fetch(provider.url + req.url, { method: 'POST', headers, body: JSON.stringify(body) });
      if (!upstream.ok) console.error('proveedor:', upstream.status, (await upstream.clone().text()).slice(0, 300));
      res.writeHead(upstream.status, { 'content-type': upstream.headers.get('content-type') ?? 'application/json' });
      // Un corte a mitad de respuesta no puede tumbar el ejecutor: Claude Code reintenta solo.
      upstream.body ? pipeline(Readable.fromWeb(upstream.body), res, (error) => error && console.error('proxy:', error.message)) : res.end();
    } catch (error) {
      console.error('proxy:', error.message);
      res.headersSent ? res.destroy() : res.writeHead(502).end();
    }
  });
  return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server)));
}

function prepare(job, dir) {
  fs.rmSync(dir, { recursive: true, force: true });
  fs.mkdirSync(path.join(dir, '.claude/skills'), { recursive: true });
  fs.mkdirSync(path.join(dir, 'home'));
  fs.symlinkSync(path.join(SKILLS, 'skills/taste-skill'), path.join(dir, '.claude/skills', job.skill));
  fs.writeFileSync(path.join(dir, 'chrome.sh'), `#!/bin/sh\nexec ${CHROME} --no-sandbox "$@"\n`, { mode: 0o755 });
  for (const [name, content] of Object.entries(job.files ?? {})) {
    fs.mkdirSync(path.join(dir, 'cliente'), { recursive: true });
    fs.writeFileSync(path.join(dir, 'cliente', path.basename(name)), Buffer.from(content, 'base64'));
  }
  if (!useSession(job)) execFileSync('chown', ['-R', RUN_USER + ':', dir]);
}

function sandbox(job, dir, extraEnv) {
  const properties = [
    'ProtectSystem=strict', 'TemporaryFileSystem=/www', 'BindReadOnlyPaths=' + NODE_DIR,
    'RuntimeMaxSec=1500', 'MemoryMax=3G', 'WorkingDirectory=' + dir,
  ];
  const variables = { PATH: NODE_DIR + '/bin:/usr/bin:/bin', CHROME_PATH: path.join(dir, 'chrome.sh'), ...extraEnv };

  if (!useSession(job)) {
    properties.push('User=' + RUN_USER, 'NoNewPrivileges=yes', 'PrivateTmp=yes', 'ProtectHome=tmpfs',
      'BindReadOnlyPaths=' + CLAUDE, 'BindReadOnlyPaths=' + path.dirname(CHROME), 'ReadWritePaths=' + dir);
    variables.HOME = path.join(dir, 'home');
  } else {
    // Desarrollo: usa la sesión de Claude de este servidor. Solo para los tenants permitidos.
    properties.push('InaccessiblePaths=/root/.ssh', `ReadWritePaths=${dir} /root/.claude /root/.claude.json /tmp /var/tmp`);
    variables.HOME = '/root';
    variables.IS_SANDBOX = '1';
  }

  const claude = [CLAUDE, '-p', '--model', job.model, '--add-dir', SKILLS, '--setting-sources', 'project', '--strict-mcp-config',
    '--permission-mode', 'dontAsk', '--max-budget-usd', providerOf(job.model) === 'deepseek' ? '20' : BUDGET, '--output-format', 'stream-json', '--verbose',
    '--allowedTools', 'Read', 'Write', 'Edit', 'Glob', 'Grep', 'Skill',
    ...['node', 'ls', 'mkdir', 'cp', 'mv', 'cat', 'grep', 'head', 'tail', 'wc', 'find', 'sed', 'which', 'rmdir'].map((c) => `Bash(${c}:*)`)];

  return ['--quiet', '--wait', '--pipe', '--collect', '--unit=aero-run-' + job.id + '-' + Date.now(),
    ...properties.flatMap((p) => ['-p', p]),
    ...Object.entries(variables).flatMap(([k, v]) => ['-E', k + '=' + v]),
    ...claude];
}

function runAgent(args, prompt) {
  return new Promise((resolve) => {
    const child = spawn('systemd-run', args, { stdio: ['pipe', 'pipe', 'pipe'] });
    let buffer = '', result = null, errors = '';
    child.stdout.on('data', (data) => {
      buffer += data;
      const lines = buffer.split('\n');
      buffer = lines.pop();
      for (const line of lines) {
        try { const event = JSON.parse(line); if (event.type === 'result') result = event; } catch { /* línea parcial */ }
      }
    });
    child.stderr.on('data', (data) => { errors = (errors + data).slice(-2000); });
    child.on('close', (code) => resolve({ code, result, errors }));
    child.stdin.end(prompt);
  });
}

/** Solo archivos normales (nada de enlaces ni ocultos): lo que entrega el agente no es de fiar. */
function listFiles(root, relative = '') {
  const out = [];
  for (const name of fs.readdirSync(path.join(root, relative))) {
    if (name.startsWith('.')) continue;
    const item = path.join(relative, name);
    const stat = fs.lstatSync(path.join(root, item));
    if (stat.isDirectory()) out.push(...listFiles(root, item));
    else if (stat.isFile()) out.push(item);
  }
  return out;
}

async function process_(job) {
  const dir = path.join(WORK, String(Number(job.id)));
  const form = new FormData();
  let proxy = null;
  const beat = setInterval(() => api('claim?busy=1&providers=' + SUPPORTED.join(','), { method: 'POST' }).catch(() => {}), 60_000);

  try {
    if (useSession(job) && !LOCAL_TENANTS.includes(job.tenant)) throw new Error('La generación todavía no está habilitada para este sitio.');
    prepare(job, dir);

    let extra = {};
    if (!useSession(job)) {
      const jobToken = 'job-' + randomBytes(24).toString('hex');
      proxy = await startProxy(jobToken, job.model);
      extra = {
        ANTHROPIC_BASE_URL: 'http://127.0.0.1:' + proxy.address().port, ANTHROPIC_API_KEY: jobToken,
        // Las tareas auxiliares de Claude Code usan el mismo modelo.
        ANTHROPIC_DEFAULT_HAIKU_MODEL: job.model,
      };
    }

    const { code, result, errors } = await runAgent(sandbox(job, dir, extra), job.prompt);
    if (result) {
      const u = result.usage ?? {};
      const cost = providerOf(job.model) === 'deepseek' ? deepseekCost(job.model, u) : (result.total_cost_usd ?? 0);
      console.log('trabajo', job.id, job.model, 'costo USD', cost.toFixed(4), 'leídos de caché', u.cache_read_input_tokens ?? 0);
      form.append('usage', JSON.stringify({
        input_tokens: (u.input_tokens ?? 0) + (u.cache_creation_input_tokens ?? 0) + (u.cache_read_input_tokens ?? 0),
        output_tokens: u.output_tokens ?? 0, cost_usd: cost,
      }));
    }

    const site = path.join(dir, 'sitio');
    if (!fs.existsSync(path.join(site, 'index.html'))) {
      console.error('trabajo', job.id, 'sin resultado, código', code, errors);
      throw new Error('El agente no terminó la página.');
    }
    const zip = path.join(WORK, job.id + '.zip');
    fs.rmSync(zip, { force: true });
    execFileSync('zip', ['-q', '-y', zip, '-@'], { cwd: site, input: listFiles(site).join('\n') });
    form.append('sitio', new Blob([fs.readFileSync(zip)]), 'sitio.zip');
    fs.rmSync(zip);
  } catch (error) {
    console.error('trabajo', job.id, error.message);
    form.append('error', error.message);
  } finally {
    clearInterval(beat);
    proxy?.close();
  }

  const response = await api(Number(job.id) + '/result', { method: 'POST', body: form });
  console.log('trabajo', job.id, response.status, await response.text());
  if (!process.env.KEEP_RUNS) fs.rmSync(dir, { recursive: true, force: true });
}

if (!SUPPORTED.length) { console.error('Sin proveedores: define DEEPSEEK_API_KEY, ANTHROPIC_API_KEY o RUNNER_AUTH=local.'); process.exit(1); }
fs.mkdirSync(WORK, { recursive: true });
for (;;) {
  let job = null;
  try {
    const response = await api('claim?providers=' + SUPPORTED.join(','), { method: 'POST' });
    if (response.status === 200) job = await response.json();
    else if (response.status !== 204) console.error('claim:', response.status);
  } catch (error) {
    console.error('claim:', error.message);
  }
  if (job) await process_(job).catch((error) => console.error(error));
  if (ONCE) break;
  if (!job) await new Promise((resolve) => setTimeout(resolve, 10_000));
}
