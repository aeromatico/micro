#!/usr/bin/env node
/**
 * Genera assets/css/backend-icons.css: cambia los iconos de October del menú
 * por iconos Lucide usando máscaras CSS (toman el color del texto).
 *
 *   LUCIDE=/ruta/node_modules/lucide node bin/build-backend-icons.cjs
 *
 * Para cambiar un icono, edita MAP (clase de October → nombre de Lucide) y
 * vuelve a ejecutar. Lo que no esté en MAP conserva el icono original.
 */
const fs = require('fs');
const path = require('path');
const lucide = require(process.env.LUCIDE || 'lucide');

const MAP = {
  'address-book': 'contact', adjust: 'contrast', android: 'bot', 'app-window': 'app-window',
  archive: 'archive', 'arrows-v': 'arrow-up-down', ban: 'ban', 'bar-chart': 'chart-column',
  bars: 'menu', bell: 'bell', bolt: 'zap', book: 'book-open', bookmark: 'bookmark',
  briefcase: 'briefcase', building: 'building-2', bullhorn: 'megaphone', bullseye: 'target',
  calculator: 'calculator', calendar: 'calendar', check: 'check', clock: 'clock', cloud: 'cloud',
  code: 'code', cog: 'settings', cogs: 'settings-2', columns: 'columns-3',
  'comment-o': 'message-circle', commenting: 'message-circle-more', comments: 'messages-square',
  components: 'blocks', copy: 'copy', 'credit-card': 'credit-card', cubes: 'boxes',
  cutlery: 'utensils', dashboard: 'layout-dashboard', database: 'database', desktop: 'monitor',
  diamond: 'gem', download: 'download', envelope: 'mail', 'envelope-open': 'mail-open',
  exchange: 'arrow-left-right', exit: 'log-out', file: 'file', 'file-text': 'file-text',
  'file-text-o': 'file-text', filter: 'funnel', flask: 'flask-conical', 'folder-open': 'folder-open',
  'folder-open-o': 'folder-open', gift: 'gift', globe: 'globe', 'globe-site': 'globe',
  group: 'users', heart: 'heart', heartbeat: 'heart-pulse', history: 'history', home: 'house',
  'id-card': 'id-card', 'id-card-1': 'id-card', image: 'image', inbox: 'inbox',
  institution: 'landmark', key: 'key-round', 'life-ring': 'life-buoy', 'lightbulb-o': 'lightbulb',
  'line-chart': 'chart-line', link: 'link', list: 'list', 'list-alt': 'list-checks',
  'list-ol': 'list-ordered', 'list-ul': 'list', 'location-target': 'locate-fixed',
  'log-settings': 'scroll-text', magic: 'wand-sparkles', 'mail-branding': 'mail',
  'mail-settings': 'mail-check', map: 'map', 'map-marker': 'map-pin', microphone: 'mic',
  mobile: 'smartphone', money: 'banknote', 'paint-brush': 'paintbrush', 'paper-plane': 'send',
  pencil: 'pencil', 'pencil-square-o': 'square-pen', percent: 'percent', phone: 'phone',
  plug: 'plug', plus: 'plus', power: 'power', 'puzzle-piece': 'puzzle', qrcode: 'qr-code',
  refresh: 'refresh-cw', search: 'search', server: 'server', 'share-alt': 'share-2',
  'share-square-o': 'share', shield: 'shield', 'shopping-bag': 'shopping-bag',
  'shopping-basket': 'shopping-basket', 'shopping-cart': 'shopping-cart', 'sign-in': 'log-in',
  sitemap: 'network', star: 'star', table: 'table', tag: 'tag', tags: 'tags', tasks: 'list-todo',
  'text-lock': 'lock', 'th-large': 'layout-grid', 'th-list': 'rows-3', ticket: 'ticket',
  truck: 'truck', tv: 'tv', university: 'landmark', upload: 'upload', user: 'user',
  'user-account': 'circle-user', 'user-actions-key': 'key-round', 'user-group': 'users',
  'user-plus': 'user-plus', users: 'users',
};

// Iconos Phosphor (class="ph ph-…") usados por algunos plugins.
const PH = {
  'envelope-simple': 'mail', monitor: 'monitor', notepad: 'notebook-pen',
  'terminal-window': 'square-terminal', 'users-three': 'users', wrench: 'wrench',
};

// Iconos que October pinta como <img src="….svg">.
const IMG = {
  'editor-icon.svg': 'square-pen', 'media-icon.svg': 'images', 'cog-icon.svg': 'settings',
  'blog-icon.svg': 'newspaper', 'user-icon.svg': 'users', 'dashboard-icon.svg': 'layout-dashboard',
  'vdlp/redirect/assets/images/icon.svg': 'corner-up-right',
};

function svg(name) {
  const key = name.replace(/(^|-)([a-z0-9])/g, (_, __, c) => c.toUpperCase());
  const node = lucide.icons[key];
  if (!node) throw new Error('Lucide sin icono: ' + name);
  const body = node.map(([tag, attrs]) =>
    `<${tag} ${Object.entries(attrs).map(([k, v]) => `${k}='${v}'`).join(' ')}/>`).join('');
  const s = `<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.75' stroke-linecap='round' stroke-linejoin='round'>${body}</svg>`;
  return `url("data:image/svg+xml,${s.replace(/%/g, '%25').replace(/#/g, '%23').replace(/</g, '%3C').replace(/>/g, '%3E')}")`;
}

// Contenedores del menú: rail, submenús, menú lateral, móvil y Ajustes.
const WRAP = ':is(.nav-icon, .mainmenu-item, .settings-list, .sidenav-item, .menu-item, .sd-main, .sd-sub, .sd-head)';

const vars = [];
const fonts = [];
for (const [cls, name] of Object.entries(MAP)) {
  vars.push(`i.icon-${cls}{--ic:${svg(name)}}`);
  fonts.push(`.icon-${cls}`);
}
for (const [cls, name] of Object.entries(PH)) {
  vars.push(`i.ph-${cls}{--ic:${svg(name)}}`);
  fonts.push(`.ph-${cls}`);
}

const sel = `${WRAP} > i:is(${fonts.join(',')})`;
let css = `/* GENERADO por bin/build-backend-icons.cjs — no editar a mano. */\n${vars.join('\n')}\n`;
css += `${sel}{display:inline-block;width:1em;height:1em;vertical-align:-.125em;background-color:currentColor!important;-webkit-mask:var(--ic) center/contain no-repeat;mask:var(--ic) center/contain no-repeat}\n`;
css += `${sel}::before,${sel}::after{content:none!important}\n`;

for (const [file, name] of Object.entries(IMG)) {
  css += `img.svg-icon[src*="${file}"]{--ic:${svg(name)}}\n`;
}
const imgs = `img.svg-icon:is(${Object.keys(IMG).map((f) => `[src*="${f}"]`).join(',')})`;
css += `${imgs}{object-position:-9999px 0;background-color:var(--aero-icon,currentColor);-webkit-mask:var(--ic) center/contain no-repeat;mask:var(--ic) center/contain no-repeat;filter:none!important}\n`;

const out = path.join(__dirname, '..', 'assets', 'css', 'backend-icons.css');
fs.writeFileSync(out, css);
console.log(`${out}: ${Object.keys(MAP).length + Object.keys(PH).length + Object.keys(IMG).length} iconos, ${(css.length / 1024).toFixed(1)} KB`);
