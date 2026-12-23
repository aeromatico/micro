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
import { Readable } from 'node:stream';

const env = (name, fallback) => {
  const value = process.env[name] ?? fallback;
  if (value === undefined) { console.error('Falta la variable ' + name); process.exit(1); }
  return value;
};

const PLATFORM = env('PLATFORM_URL').replace(/\/$/, '');
const TOKEN = env('AERO_RUNNER_TOKEN');
const AUTH = env('RUNNER_AUTH', 'api');                       // api | local (desarrollo)
const API_KEY = AUTH === 'api' ? env('ANTHROPIC_API_KEY') : '';
const LOCAL_TENANTS = env('LOCAL_TENANTS', '').split(',').filter(Boolean);
const WORK = env('WORK_ROOT', '/var/lib/aero-agent/runs');
const SKILLS = env('SKILLS_DIR', '/opt/aero-agent/taste-skill');
const CLAUDE = env('CLAUDE_BIN');
const CHROME = env('CHROME_BIN');
const NODE_DIR = env('NODE_DIR');
const RUN_USER = env('RUN_USER', 'aero-agent');
const BUDGET = env('MAX_BUDGET_USD', '4');
const ONCE = process.argv.includes('--once');

const api = (route, options = {}) => fetch(PLATFORM + '/api/v1/runner/' + route, {
  ...options,
  headers: { Authorization: 'Bearer ' + TOKEN, Accept: 'application/json', ...(options.headers ?? {}) },
  signal: AbortSignal.timeout(120_000),
});

/** Intermediario local: el sandbox solo conoce un pase del trabajo; la clave real se agrega aquí. */
function startProxy(jobToken, model) {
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
      const headers = { 'content-type': 'application/json', 'x-api-key': API_KEY };
      for (const name of ['anthropic-version', 'anthropic-beta']) if (req.headers[name]) headers[name] = req.headers[name];
      const upstream = await fetch('https://api.anthropic.com' + req.url, { method: 'POST', headers, body: JSON.stringify(body) });
      res.writeHead(upstream.status, { 'content-type': upstream.headers.get('content-type') ?? 'application/json' });
      upstream.body ? Readable.fromWeb(upstream.body).pipe(res) : res.end();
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
  if (AUTH === 'api') execFileSync('chown', ['-R', RUN_USER + ':', dir]);
}

function sandbox(job, dir, extraEnv) {
  const properties = [
    'ProtectSystem=strict', 'TemporaryFileSystem=/www', 'BindReadOnlyPaths=' + NODE_DIR,
    'RuntimeMaxSec=1500', 'MemoryMax=3G', 'WorkingDirectory=' + dir,
  ];
  const variables = { PATH: NODE_DIR + '/bin:/usr/bin:/bin', CHROME_PATH: path.join(dir, 'chrome.sh'), ...extraEnv };

  if (AUTH === 'api') {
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
    '--permission-mode', 'dontAsk', '--max-budget-usd', BUDGET, '--output-format', 'stream-json', '--verbose',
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
  const beat = setInterval(() => api('claim?busy=1', { method: 'POST' }).catch(() => {}), 60_000);

  try {
    if (AUTH !== 'api' && !LOCAL_TENANTS.includes(job.tenant)) throw new Error('La generación todavía no está habilitada para este sitio.');
    prepare(job, dir);

    let extra = {};
    if (AUTH === 'api') {
      const jobToken = 'job-' + randomBytes(24).toString('hex');
      proxy = await startProxy(jobToken, job.model);
      extra = { ANTHROPIC_BASE_URL: 'http://127.0.0.1:' + proxy.address().port, ANTHROPIC_API_KEY: jobToken };
    }

    const { code, result, errors } = await runAgent(sandbox(job, dir, extra), job.prompt);
    if (result) {
      const u = result.usage ?? {};
      form.append('usage', JSON.stringify({
        input_tokens: (u.input_tokens ?? 0) + (u.cache_creation_input_tokens ?? 0) + (u.cache_read_input_tokens ?? 0),
        output_tokens: u.output_tokens ?? 0, cost_usd: result.total_cost_usd ?? 0,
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

fs.mkdirSync(WORK, { recursive: true });
for (;;) {
  let job = null;
  try {
    const response = await api('claim', { method: 'POST' });
    if (response.status === 200) job = await response.json();
    else if (response.status !== 204) console.error('claim:', response.status);
  } catch (error) {
    console.error('claim:', error.message);
  }
  if (job) await process_(job).catch((error) => console.error(error));
  if (ONCE) break;
  if (!job) await new Promise((resolve) => setTimeout(resolve, 10_000));
}
