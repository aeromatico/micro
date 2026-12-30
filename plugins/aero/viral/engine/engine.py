#!/usr/bin/env python3
"""Motor de Videos IA: spec.json (guion gráfico) -> index.html (HyperFrames) + assets/mezcla.mp3.

Uso: engine.py CARPETA_DEL_TRABAJO
  spec.json: {words:[{w,s,e}], scenes:[...], brand:{...}, images:{nombre:archivo}, music:ruta|null}
  assets/voz.mp3 y assets/img/* ya copiados.
Todo texto del guion se escapa: puede venir de un modelo o de un usuario.
"""
import html as H
import importlib.util
import json
import pathlib
import re
import shutil
import subprocess
import sys
import unicodedata

ENGINE = pathlib.Path(__file__).resolve().parent
# Estilos con carpeta propia (styles/<estilo>/look.py + style.css).
LOOKS = ("pizarra", "collage", "monigote", "chat", "tipografia", "top3")
OFF, TAIL = 1.2, 2.8


def norm(t):
    t = unicodedata.normalize("NFKD", str(t)).encode("ascii", "ignore").decode().lower()
    return re.sub(r"[^a-z0-9]", "", t)


def e(v, limit=80):
    return H.escape(str(v)[:limit], quote=True)


class Build:
    # Subtítulos: (texto, fondo) de la palabra que se dice y de la ya dicha.
    cap_on = ("#0b0c0d", "var(--accent)")
    cap_off = ("#fff", "#1d1f22")

    def __init__(self, spec):
        self.spec = spec
        self.words = spec["words"]
        self.look = spec.get("look") or ""
        self.lamina = self.look == "lamina"
        self.sfx_on = spec.get("sfx") is not False
        self.card = spec.get("card")
        self.total = round(self.words[-1]["e"] + OFF + (4.2 if self.card else TAIL), 2)
        self.brand = spec.get("brand") or {}
        self.images = spec.get("images") or {}
        self.js, self.scenes, self.sfx = [], [], []
        self.split = spec.get("layout") == "split"
        self.job = pathlib.Path(".")

    # ── pantalla dividida ──
    def size(self, src):
        r = subprocess.run(["ffprobe", "-v", "error", "-select_streams", "v:0", "-show_entries", "stream=width,height", "-of", "csv=p=0",
                            str(self.job / src)], capture_output=True, text=True, timeout=30, check=True)
        return tuple(int(x) for x in r.stdout.strip().split(",")[:2])

    def bottom_photos(self, s, i):
        """Fotos de la mitad de abajo: las que pida la escena o, si no, se van rotando las del usuario."""
        asked = [n for n in s.get("fotos") or [] if self.img(n)]
        if asked:
            return asked[:3]
        used = set()
        for x in self.spec.get("scenes", []):
            if isinstance(x, dict):
                used.update(str(n) for n in [x.get("image"), *(x.get("images") or [])] if isinstance(n, str))
        mine = [n for n in self.images if self.img(n)]
        pool = [n for n in mine if n not in used] or mine
        take = min(2, len(pool))
        return [pool[(i * take + k) % len(pool)] for k in range(take)]

    def collage(self, sid, names, a, b):
        """Fotos pegadas una tras otra en la mitad de abajo (y = 950 a 1920)."""
        photos = [x for x in (self.img(n) for n in names) if x][:3]
        room, pics, y = 800, [], 1085
        sizes = [self.size(x) for x in photos]
        each = room / max(1, len(photos))
        widths = [min(1000, (each + 30) * pw / ph) for pw, ph in sizes]
        heights = [wd * ph / pw for wd, (pw, ph) in zip(widths, sizes)]
        step = min(each, (room - heights[-1]) / max(1, len(photos) - 1)) if len(photos) > 1 else 0
        if len(photos) == 1:
            y += (room - heights[0]) / 2
        for i, (x, wd) in enumerate(zip(photos, widths)):
            lx = (1080 - wd) / 2 if len(photos) == 1 else (24 if i % 2 == 0 else 1056 - wd)
            turn = (-3, 2.5, -1.5)[i]
            pt = a + .12 + i * min(.45, (b - a) / 6)
            self.js.append(f"tl.set('#{sid} .ph{i}',{{opacity:0}},0);")
            self.js.append(f"tl.fromTo('#{sid} .ph{i}',{{opacity:1,scale:1.6,rotation:{turn + 12}}},{{opacity:1,scale:1,rotation:{turn},duration:.24,ease:'steps(4)',immediateRender:false}},{pt:.3f});")
            self.js.append(f"tl.fromTo('#{sid} .ph{i} img',{{scale:1}},{{scale:1.12,duration:{max(.3, b - pt):.3f},ease:'none',immediateRender:false}},{pt:.3f});")
            pics.append(f'<div class="ph ph{i}" style="left:{lx:.0f}px;top:{y + i * step - 950:.0f}px;width:{wd:.0f}px;height:{heights[i]:.0f}px"><img src="{x}"></div>')
        return f'<div class="lower">{"".join(pics)}</div>'

    # ── tiempos ──
    def find(self, phrase, after):
        """Instante en que se dice la frase (desde `after`), o None."""
        keys = [norm(x) for x in str(phrase or "").split() if norm(x)]
        if not keys:
            return None
        said = [norm(w["w"]) for w in self.words]
        for i in range(len(said) - len(keys) + 1):
            t = self.words[i]["s"] + OFF
            if t >= after - 0.01 and all(said[i + k].startswith(keys[k]) if k == len(keys) - 1 else said[i + k] == keys[k] for k in range(len(keys))):
                return round(t, 2)
        return None

    def cue(self, phrase, a, b, i=0, n=1):
        """Tiempo de un elemento dentro de la escena [a, b]; sin frase válida se reparte."""
        t = self.find(phrase, a) if phrase else None
        return t if t is not None and t < b else round(a + 0.15 + (b - a - 0.4) * i / max(1, n), 2)

    # ── utilidades de animación ──
    def pop(self, sel, t, d=.34, stagger=0, y=60):
        self.js.append(f"tl.set('{sel}',{{opacity:0}},0);")
        self.js.append(f"tl.fromTo('{sel}',{{y:{y},opacity:0,scale:.9}},{{y:0,opacity:1,scale:1,duration:{d},ease:'back.out(1.6)',stagger:{stagger},immediateRender:false}},{t:.3f});")

    def img(self, name):
        f = self.images.get(str(name))
        return f"assets/img/{f}" if f and not f.endswith(".mp4") else None

    def video(self, name):
        f = self.images.get(str(name))
        return f"assets/img/{f}" if f and f.endswith(".mp4") else None

    def shape(self, name):
        return "tall" if str(name) in self.spec.get("tall", []) else "wide"

    def logo(self, cls):
        """Logo subido o, si no hay, el nombre de la marca."""
        f = self.spec.get("logo")
        if f:
            return f'<div class="logo {cls} pic"><img src="assets/img/{e(f, 40)}"></div>'
        return f'<div class="logo {cls}">{e(self.brand.get("name", ""), 14)}</div>'

    def s_photo(self, sid, s, a, b):
        src = self.img(s.get("image"))
        if not src:
            return self.s_brand(sid, {}, a, b)
        self.js.append(f"tl.fromTo('#{sid} .media img',{{scale:1}},{{scale:1.14,duration:{b - a:.2f},ease:'none',immediateRender:false}},{a:.3f});")
        return f'<div class="media {self.shape(s.get("image"))} in"><img src="{src}"></div>'

    def s_lamina(self, sid, s, a, b):
        """Ilustración completa sobre papel, con un acercamiento muy leve (o un video corto del usuario)."""
        clip = self.video(s.get("video"))
        if clip:
            length = min(20, round(b - a, 2) - .02)
            return (f'<div class="lam {self.shape(s.get("video"))}"><video id="{sid}v" src="{clip}" data-start="{a:.2f}" data-duration="{length:.2f}" '
                    'data-track-index="2" muted playsinline></video></div>')
        src = self.img(s.get("image"))
        if not src:
            return ""
        self.js.append(f"tl.fromTo('#{sid} .lam img',{{scale:1}},{{scale:1.05,duration:{b - a:.2f},ease:'none',immediateRender:false}},{a:.3f});")
        return f'<div class="lam {self.shape(s.get("image"))}"><img src="{src}"></div>'

    def phrases(self):
        """Subtítulos sobrios: una frase completa por vez."""
        sentences, cur = [], []
        for w in self.words:
            cur.append(w)
            if w["w"][-1:] in ".?!…":
                sentences.append(cur)
                cur = []
        if cur:
            sentences.append(cur)
        # Una frase larga se parte en trozos parejos (mejor en una coma), sin dejar palabras sueltas.
        groups = []
        size = lambda ws: sum(len(x["w"]) + 1 for x in ws)
        while sentences:
            g = sentences.pop(0)
            if size(g) <= 92 or len(g) < 4:
                groups.append(g)
                continue
            cut = min(range(2, len(g) - 1), key=lambda i: abs(size(g[:i]) - size(g) / 2) - (14 if g[i - 1]["w"][-1:] in ",;:" else 0))
            sentences[:0] = [g[:cut], g[cut:]]
        out = []
        for i, g in enumerate(groups):
            out.append(f'<div class="cap" id="c{i}"><span class="w">{e(" ".join(x["w"] for x in g), 140)}</span></div>')
            a = max(0, g[0]["s"] + OFF - .05)
            b = groups[i + 1][0]["s"] + OFF - .05 if i + 1 < len(groups) else g[-1]["e"] + OFF + .4
            self.js.append(f"tl.set('#c{i}',{{opacity:1}},{a:.3f});tl.set('#c{i}',{{opacity:0}},{min(b, g[-1]['e'] + OFF + .5):.3f});")
        return out

    def s_clip(self, sid, s, a, b):
        src = self.video(s.get("video"))
        if not src:
            return self.s_brand(sid, {}, a, b)
        length = min(20, round(b - a, 2) - .02)
        return (f'<div class="media {self.shape(s.get("video"))} in"><video id="{sid}v" src="{src}" data-start="{a:.2f}" data-duration="{length:.2f}" '
                'data-track-index="2" muted playsinline></video></div>')

    # ── tipos de escena: (sid, escena, a, b) -> html ──
    def s_brand(self, sid, s, a, b):
        self.pop(f"#{sid} .logo", a + .1, .5)
        chips = [e(c, 18) for c in s.get("chips", [])][:3]
        if chips:
            self.pop(f"#{sid} .pill", a + (b - a) * .45, stagger=.18)
        return self.logo("big") + '<div class="pills">' + "".join(f'<div class="pill">{c}</div>' for c in chips) + "</div>"

    def s_desktop(self, sid, s, a, b):
        src = self.img(s.get("image"))
        if not src:
            return self.s_brand(sid, {}, a, b)
        W, Ht = 1020, 1040
        keys = [(a, 640, 400, 1.3)]
        focus = [f for f in s.get("focus", []) if isinstance(f, dict)][:3]
        for i, f in enumerate(focus):
            t = self.cue(f.get("at"), a, b, i + 1, len(focus) + 1)
            keys.append((max(t - .1, keys[-1][0] + .1), min(1280, max(0, float(f.get("x", 640)))), min(800, max(0, float(f.get("y", 400)))), min(2.4, max(1.25, float(f.get("zoom", 1.8))))))

        def cam(x, y, z):
            tx = min(0, max(W - 1280 * z, W / 2 - x * z))
            ty = min(0, max(Ht - 44 - 800 * z, (Ht - 44) / 2 - y * z))
            return f"{{x:{tx:.1f},y:{ty:.1f},scale:{z:.3f}}}"

        self.js.append(f"tl.set('#{sid} .cam',{cam(*keys[0][1:])},{a:.3f});")
        for prev, k in zip(keys, keys[1:]):
            self.js.append(f"tl.fromTo('#{sid} .cam',{cam(*prev[1:])},{{...{cam(*k[1:])},duration:.7,ease:'power3.inOut',immediateRender:false}},{k[0]:.3f});")
        return f'<div class="win in"><div class="bar"><i></i><i></i><i></i></div><div class="view"><img class="cam" src="{src}"></div></div>'

    def s_phone(self, sid, s, a, b):
        srcs = [x for x in (self.img(n) for n in s.get("images", [])) if x][:2]
        if not srcs:
            return self.s_brand(sid, {}, a, b)
        out = f'<div class="phone in"><img src="{srcs[0]}"></div>'
        if len(srcs) > 1:
            self.pop(f"#{sid} .p2", self.cue(s.get("swap_at"), a, b, 1, 2), .45)
            out += f'<div class="phone p2"><img src="{srcs[1]}"></div>'
        return out

    def s_records(self, sid, s, a, b):
        rows = [r for r in s.get("rows", []) if isinstance(r, list) and len(r) == 3][:4]
        for i, _ in enumerate(rows):
            self.pop(f"#{sid} .r{i}", self.cue(None, a, b - .8, i, len(rows)))
        self.pop(f"#{sid} .node.end", self.cue(None, a, b, 3, 4))
        return (f'<div class="node in">{e(s.get("root", ""), 26)}</div><div class="stem in"></div><div class="table">' +
                "".join(f'<div class="row r{i}"><b>{e(r[0], 8)}</b><span>{e(r[1], 18)}</span><em>{e(r[2], 24)}</em></div>' for i, r in enumerate(rows)) +
                f'</div><div class="stem in low"></div><div class="node end">{e(s.get("end", ""), 26)}</div>')

    def s_steps(self, sid, s, a, b):
        items = [x for x in s.get("items", []) if isinstance(x, dict)][:3]
        out = []
        for n, it in enumerate(items):
            t = self.cue(it.get("at"), a, b, n, len(items))
            out.append(f'<div class="step in" id="{sid}p{n}"><div class="dot">{n + 1}</div><div><b>{e(it.get("title", ""), 24)}</b><span>{e(it.get("text", ""), 32)}</span></div></div>')
            self.js.append(f"tl.fromTo('#{sid}p{n}',{{borderColor:'#2a2c30',backgroundColor:'#161719'}},{{borderColor:'var(--accent)',backgroundColor:'var(--soft)',duration:.3,immediateRender:false}},{t:.3f});")
        return '<div class="flow">' + "".join(out) + "</div>"

    def s_chat(self, sid, s, a, b):
        self.pop(f"#{sid} .me", a + .15)
        self.pop(f"#{sid} .bot", a + (b - a) * .35)
        self.pop(f"#{sid} .site", a + (b - a) * .55, .45)
        return (f'<div class="chat"><div class="bubble me">{e(s.get("me", ""), 34)}</div><div class="bubble bot">{e(s.get("bot", ""), 34)}</div>'
                f'<div class="site"><div class="bar"><i></i><i></i><i></i></div><div class="hero">{e(s.get("site", ""), 22)}</div><div class="cols"><u></u><u></u><u></u></div></div></div>')

    def s_stack(self, sid, s, a, b):
        items = [e(x, 12) for x in s.get("items", [])][:4]
        self.pop(f"#{sid} .box", a + .2, .4, round(min(.3, (b - a) / 8), 2), -260)
        colors = ["var(--accent)", "#7dd3fc", "#fcd34d", "#f9a8d4"]
        return '<div class="stack">' + "".join(f'<div class="box" style="border-color:{colors[i]};color:{colors[i]}">{n}<small>{e(s.get("label", ""), 16)}</small></div>' for i, n in enumerate(items)) + "</div>"

    def s_counter(self, sid, s, a, b):
        vals = [e(v, 8) for v in s.get("values", [])][:8] or ["1"]
        step = min(.17, (b - a - .4) / len(vals))
        for n in range(len(vals)):
            self.js.append(f"tl.set('#{sid}v{n}',{{opacity:1}},{a + .15 + n * step:.3f});")
            if n:
                self.js.append(f"tl.set('#{sid}v{n - 1}',{{opacity:0}},{a + .15 + n * step:.3f});")
        self.pop(f"#{sid} .disk", a + .2, .3, .17, -90)
        return ('<div class="counter in">' + "".join(f'<span id="{sid}v{n}">{v}</span>' for n, v in enumerate(vals)) +
                '</div><div class="disks">' + '<div class="disk"></div>' * 6 + f'</div><div class="note in">{e(s.get("note", ""), 44)}</div>')

    def s_network(self, sid, s, a, b):
        apps = [x for x in s.get("apps", []) if isinstance(x, str)][:2]
        people = [e(x, 6) for x in s.get("people", [])][:3]
        self.pop(f"#{sid} .app", self.cue(s.get("apps_at"), a, b, 0, 3), stagger=.35)
        self.pop(f"#{sid} .hub", self.cue(s.get("hub_at"), a, b, 1, 3))
        self.pop(f"#{sid} .person", self.cue(s.get("people_at"), a, b, 2, 3), stagger=.15)
        colors = ["#25d366", "#2aabee"]
        pc = ["#f9a8d4", "#7dd3fc", "#fcd34d"]
        return ('<div class="apps">' + "".join(f'<div class="app" style="background:{colors[i]}">{e(x, 10)}</div>' for i, x in enumerate(apps)) + "</div>"
                '<svg class="wires in" viewBox="0 0 1080 560"><path d="M300 0 L540 190 L780 0 M540 190 L220 450 M540 190 L540 450 M540 190 L860 450" fill="none" stroke="#3a3d42" stroke-width="7" stroke-dasharray="16 14"/></svg>'
                f'<div class="hub">{e(s.get("hub", ""), 14)}</div><div class="people">' + "".join(f'<div class="person" style="background:{pc[i]}">{n}</div>' for i, n in enumerate(people)) + "</div>")

    def s_grow(self, sid, s, a, b):
        when = self.cue(s.get("grow_at"), a, b, 1, 2)
        self.js.append(f"tl.fromTo('#{sid} .one',{{scale:1,y:0}},{{scale:.55,y:-260,duration:.6,ease:'power3.inOut',immediateRender:false}},{when - .2:.3f});")
        self.pop(f"#{sid} .part", when + .1, .35, .14)
        return (f'<div class="one in"><div class="bar"><i></i><i></i><i></i></div><div class="hero">{e(s.get("from", ""), 20)}</div></div><div class="parts">' +
                "".join(f'<div class="part">{e(t, 16)}</div>' for t in s.get("parts", [])[:6]) + "</div>")

    def s_bars(self, sid, s, a, b):
        items = [x for x in s.get("items", []) if isinstance(x, dict)][:3]
        out = []
        for n, it in enumerate(items):
            t = self.cue(it.get("at"), a, b, n, len(items))
            self.js.append(f"tl.fromTo('#{sid}k{n}',{{width:90}},{{width:{520 + 190 * n},duration:.6,ease:'back.out(1.4)',immediateRender:false}},{t:.3f});")
            out.append(f'<div class="kbar in"><div id="{sid}k{n}" class="fill"></div><b>{e(it.get("label", ""), 18)}</b></div>')
        return '<div class="bars">' + "".join(out) + "</div>"

    def s_wall(self, sid, s, a, b):
        srcs = [x for x in (self.img(n) for n in s.get("images", [])) if x][:8]
        if not srcs:
            return self.s_brand(sid, {}, a, b)
        self.pop(f"#{sid} .tile", a, .3, .12)
        self.js.append(f"tl.fromTo('#{sid} .wall',{{y:0}},{{y:-90,duration:{b - a:.2f},ease:'none',immediateRender:false}},{a:.3f});")
        return '<div class="wall">' + "".join(f'<div class="tile"><img src="{x}"></div>' for x in srcs) + "</div>"

    def s_end(self, sid, s, a, b):
        self.pop(f"#{sid} .claim", a + .1, .45)
        t = self.cue(s.get("cta_at"), a, b, 1, 2)
        self.pop(f"#{sid} .ask", t, .4)
        self.pop(f"#{sid} .url", t + .5)
        mark = str(s.get("highlight", ""))
        claim = e(s.get("claim", ""), 40)
        if mark:
            claim = claim.replace(e(mark, 20), f"<em>{e(mark, 20)}</em>")
        return (self.logo("end in") + f'<div class="claim">{claim}</div>'
                f'<div class="ask">{e(s.get("cta", ""), 22)}</div><div class="url">{e(self.brand.get("url", ""), 34)}</div>')

    # ── subtítulos ──
    def captions(self):
        say = [norm(x) for x in str(self.brand.get("say", "")).split() if norm(x)]
        toks, i = [], 0
        while i < len(self.words):
            w = self.words[i]
            chunk = self.words[i:i + len(say)]
            if say and len(chunk) == len(say) and [norm(x["w"]) for x in chunk] == say:
                tail = re.sub(r"^[^.,;:?!]*", "", chunk[-1]["w"])
                name = self.brand.get("name", "")
                toks.append({"html": f'<span class="brand">{e(name, 14)}</span>{e(tail, 3)}', "text": name + tail, "s": w["s"], "e": chunk[-1]["e"]})
                i += len(say)
            else:
                toks.append({"html": e(w["w"], 30), "text": w["w"], "s": w["s"], "e": w["e"]})
                i += 1
        groups, cur = [], []
        for w in toks:
            cur.append(w)
            if w["text"][-1:] in ".,?!" or len(cur) == 3 or sum(len(x["text"]) for x in cur) >= 14:
                groups.append(cur)
                cur = []
        if cur:
            groups.append(cur)
        out = []
        for i, g in enumerate(groups):
            out.append(f'<div class="cap" id="c{i}">' + "".join(f'<span class="w" id="w{i}_{j}">{w["html"]}</span>' for j, w in enumerate(g)) + "</div>")
            a = max(0, g[0]["s"] + OFF - .05)
            b = groups[i + 1][0]["s"] + OFF - .05 if i + 1 < len(groups) else g[-1]["e"] + OFF + .4
            self.js.append(f"tl.set('#c{i}',{{opacity:1}},{a:.3f});tl.set('#c{i}',{{opacity:0}},{b:.3f});tl.fromTo('#c{i}',{{scale:.9}},{{scale:1,duration:.14,immediateRender:false}},{a:.3f});")
            for j, w in enumerate(g):
                self.js.append(f"tl.set('#w{i}_{j}',{{color:'{self.cap_on[0]}',backgroundColor:'{self.cap_on[1]}'}},{w['s'] + OFF:.3f});")
                if j < len(g) - 1:
                    self.js.append(f"tl.set('#w{i}_{j}',{{color:'{self.cap_off[0]}',backgroundColor:'{self.cap_off[1]}'}},{w['e'] + OFF:.3f});")
        return out

    def timeline(self):
        """Inicio de cada escena: su frase si se encuentra en orden; si no, repartido."""
        scenes = [s for s in self.spec.get("scenes", []) if isinstance(s, dict) and hasattr(self, "s_" + str(s.get("type")))][:30]
        if not scenes:
            raise SystemExit("El guion gráfico no tiene escenas válidas.")
        starts, last = [0.0], 0.0
        for s in scenes[1:]:
            t = self.find(s.get("at"), last + .8)
            if t is not None:
                t = max(last + .8, round(t - .1, 2))
                last = t
            starts.append(t)
        for i, t in enumerate(starts):
            if t is None:
                j = next((k for k in range(i, len(starts)) if starts[k] is not None), None)
                end = starts[j] if j is not None else self.total
                starts[i] = round(starts[i - 1] + (end - starts[i - 1]) / ((j if j is not None else len(starts)) - i + 1), 2)
        return list(zip(scenes, starts, starts[1:] + [self.total + 1]))

    def sound(self, name, t, db=-16):
        """Efecto de sonido en el instante t (se omite si el video va sin efectos)."""
        if self.sfx_on:
            self.sfx.append((round(max(0, t), 2), name, db))

    def heading(self, sid, s, a):
        return f'<div class="title in">{e(s["title"], 34)}</div>' if s.get("title") and s["type"] not in ("brand", "end") else ""

    def enter(self, sid, i, s, a, b):
        """Entrada de la escena y marca en la parte alta."""
        if not self.lamina:
            self.pop(f"#{sid} > .in", a, stagger=.08)
            if i:
                self.sound("pop", a)
        if not self.lamina and s["type"] not in ("brand", "end"):
            self.js.append(f"tl.set('.brandtag',{{opacity:1}},{a:.3f});")
        else:
            self.js.append(f"tl.set('.brandtag',{{opacity:0}},{a:.3f});")

    def build(self):
        tl = self.timeline()
        for i, (s, a, b) in enumerate(tl):
            sid = f"s{i}"
            inner = getattr(self, "s_" + s["type"])(sid, s, a, min(b, self.total))
            title = self.heading(sid, s, a)
            scene = f'<div class="scene" id="{sid}">{title}{inner}</div>'
            if self.split and s["type"] != "split":
                # El estilo se dibuja igual y se encoge arriba; las fotos van en su propia capa, abajo.
                end = min(b, self.total)
                scene = f'<div class="stage">{scene}</div><div class="half" id="h{i}">{self.collage(f"h{i}", self.bottom_photos(s, i), a, end)}</div>'
                self.js.append(f"tl.set('#h{i}',{{opacity:1}},{a:.3f});tl.set('#h{i}',{{opacity:0}},{b:.3f});")
            self.scenes.append(scene)
            self.js.append(f"tl.set('#{sid}',{{opacity:1}},{a:.3f});tl.set('#{sid}',{{opacity:0}},{b:.3f});")
            self.enter(sid, i, s, a, min(b, self.total))
        self.music_at = [(a, min(b, self.total)) for s, a, b in tl if s.get("music") is True] or [tl[-1][1:]]
        self.music_at[-1] = (self.music_at[-1][0], min(self.total, self.music_at[-1][1]))
        if self.card:
            t = self.words[-1]["e"] + OFF + .6
            self.scenes.append(f'<div class="card" id="card"><b>{e(self.card[0], 20)}</b><span>{e(self.card[1], 40)}</span></div>')
            self.js.append(f"tl.fromTo('#card',{{opacity:0}},{{opacity:1,duration:.8,immediateRender:false}},{t:.3f});")
        return self.page(self.phrases() if self.lamina else self.captions())

    def tag(self):
        f = self.spec.get("logo")
        return f'<img src="assets/img/{e(f, 40)}">' if f else e(self.brand.get("name", ""), 14)

    def page(self, caps):
        accent = self.brand.get("accent", "#6ee7b7")
        if not re.fullmatch(r"#[0-9a-fA-F]{6}", str(accent)):
            accent = "#6ee7b7"
        r, g, b = (int(accent[i:i + 2], 16) for i in (1, 3, 5))
        soft = "#%02x%02x%02x" % (int(r * .17), int(g * .22), int(b * .2))
        font = "Scream" if self.brand.get("font") == "scream" else "Urbanist"
        faces = "".join(f"@font-face{{font-family:'Urbanist';font-weight:{w};font-display:block;src:url('assets/fonts/urbanist-{w}-latin{x}.woff2') format('woff2');unicode-range:{u}}}"
                        for w in (300, 900) for x, u in (("", "U+0000-00FF,U+2000-206F,U+2191-2193,U+20AC"), ("-ext", "U+0100-02BA,U+1E00-1EFF")))
        css = (ENGINE / "style.css").read_text()
        if self.look in LOOKS:
            css += (ENGINE.parent / "styles" / self.look / "style.css").read_text()
        return f'''<!doctype html><html lang="es"><head><meta charset="UTF-8" /><meta name="viewport" content="width=1080, height=1920" />
<script src="https://cdn.jsdelivr.net/npm/gsap@3.14.2/dist/gsap.min.js"></script><style>
{faces}
:root{{--accent:{accent};--soft:{soft};--brandfont:'{font}'}}
{css}</style></head><body>
<div id="root" class="{self.look if self.look == "lamina" or self.look in LOOKS else ""}{" split" if self.split else ""}" data-composition-id="main" data-start="0" data-duration="{self.total}" data-width="1080" data-height="1920">
<div class="brandtag">{self.tag()}</div>
{"".join(self.scenes)}
{"".join(caps)}
<audio id="mezcla" src="assets/mezcla.mp3" data-start="0" data-duration="{self.total - .02:.2f}" data-track-index="1"></audio>
</div><script>
window.__timelines = window.__timelines || {{}};
const tl = gsap.timeline({{paused:true}});
{chr(10).join(self.js)}
tl.set({{}},{{}},{self.total});
window.__timelines['main'] = tl; tl.seek(0);
</script></body></html>
'''


def mix(job, b):
    """Voz + música atenuada + efecto en cada cambio de escena."""
    total, music = b.total, b.spec.get("music")
    if str(music or "").startswith("gen:"):
        generated = job / "assets/musica-generada.wav"
        subprocess.run(["nice", "python3", str(ENGINE / "music.py"), music[4:], str(total), str(generated)], check=True, timeout=300)
        music = str(generated)
    fm = "aformat=sample_fmts=fltp:sample_rates=48000:channel_layouts=stereo"
    cmd = ["nice", "ffmpeg", "-v", "error", "-y", "-i", str(job / "assets/voz.mp3")]
    for _, name, _db in b.sfx:
        cmd += ["-i", str(ENGINE / f"sfx/{name}.mp3")]
    f = f"[0:a]loudnorm=I=-15:TP=-1.5:LRA=11,{fm},adelay={int(OFF * 1000)}:all=1,apad=whole_dur={total}[voice];"
    f += "".join(f"[{i + 1}:a]{fm},volume={db}dB,adelay={int(t * 1000)}:all=1[p{i}];" for i, (t, _name, db) in enumerate(b.sfx))
    base = "[voice]"
    if music and b.lamina:
        # Música muy pocas veces: solo en las láminas marcadas, con entrada y salida suaves.
        parts = ""
        for k, (a, z) in enumerate(b.music_at):
            cmd += ["-stream_loop", "-1", "-i", music]
            d = max(1.0, z - a)
            f += (f"[{k + 1}:a]atrim=0:{d:.2f},{fm},volume=-12dB,afade=t=in:d=0.6,afade=t=out:st={max(0, d - 1):.2f}:d=1,"
                  f"adelay={int(a * 1000)}:all=1[m{k}];")
            parts += f"[m{k}]"
        inputs, count = "[voice]" + parts, 1 + len(b.music_at)
        f += f"{inputs}amix=inputs={count}:normalize=0:duration=longest,alimiter=limit=0.84:level=false"
        subprocess.run(cmd + ["-filter_complex", f, "-t", str(total), "-b:a", "192k", str(job / "assets/mezcla.mp3")], check=True, timeout=300)
        return
    start = getattr(b, "music_from", None)
    if music and start is not None:
        # La música entra recién aquí y va creciendo hasta el final.
        cmd += ["-stream_loop", "-1", "-i", music]
        d = total - start
        f += f"[{len(b.sfx) + 1}:a]atrim=0:{d:.2f},{fm},volume=volume='pow(10,(-17+11*min(t/{d:.2f},1))/20)':eval=frame"
        f += f",afade=t=out:st={max(0, d - .6):.2f}:d=0.6,adelay={int(start * 1000)}:all=1[d];"
        base = "[voice][d]"
    elif music:
        cmd += ["-stream_loop", "-1", "-i", music]
        n = len(b.sfx) + 1
        f += (f"[{n}:a]atrim=0:{total},{fm},volume=-18dB,afade=t=in:d=0.4,afade=t=out:st={total - 2.5:.2f}:d=2.5[m];"
              "[voice]asplit=2[v][k];[m][k]sidechaincompress=threshold=0.02:ratio=6:attack=60:release=500[d];")
        base = "[d][v]"
    inputs = base + "".join(f"[p{i}]" for i in range(len(b.sfx)))
    count = (2 if music else 1) + len(b.sfx)
    f += f"{inputs}amix=inputs={count}:normalize=0:duration=longest,alimiter=limit=0.84:level=false"
    subprocess.run(cmd + ["-filter_complex", f, "-t", str(total), "-b:a", "192k", str(job / "assets/mezcla.mp3")], check=True, timeout=300)


def load(look):
    """Clase que dibuja el estilo: la base o la de styles/<estilo>/look.py."""
    if look not in LOOKS:
        return Build
    sys.path.insert(0, str(ENGINE))
    found = importlib.util.spec_from_file_location("look_" + look, ENGINE.parent / "styles" / look / "look.py")
    module = importlib.util.module_from_spec(found)
    found.loader.exec_module(module)
    return module.make(sys.modules[__name__])


def main():
    job = pathlib.Path(sys.argv[1])
    spec = json.loads((job / "spec.json").read_text())
    b = load(spec.get("look"))(spec)
    shutil.copytree(ENGINE / "fonts", job / "assets/fonts", dirs_exist_ok=True)
    b.job = job
    (job / "index.html").write_text(b.build())
    mix(job, b)
    (job / "meta.json").write_text('{"id":"video","name":"video"}')
    print(json.dumps({"duration": b.total, "scenes": len(b.scenes)}))


if __name__ == "__main__":
    main()
