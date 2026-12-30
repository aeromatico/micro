"""Monigote: un personaje propio de palitos («Tito», cabeza redonda y un rulo) actúa lo que dice la voz."""
import math

from doodles import svg
from lion import lion

HEAD = "M200 62 C258 58 296 98 294 152 C292 208 252 242 198 242 C142 242 104 206 106 150 C108 96 146 64 200 62"
CURL = "M204 62 C196 30 222 12 240 26 C252 40 232 54 224 40"
LEGS = "M200 400 L152 540 L122 544 M200 400 L250 540 L280 544"
EYES = "M163 138 L164 150 M236 138 L237 150"
# pose: brazos, piernas, ojos y cejas, boca cerrada
POSES = {
    "parado": ("M200 290 L140 370 M200 290 L262 368", LEGS, EYES, "M172 196 C190 208 214 208 230 194"),
    "feliz": ("M200 290 L126 342 M200 290 L276 338", LEGS, "M154 146 C160 132 172 132 178 146 M224 146 C230 132 242 132 248 146", "M164 188 C176 226 226 226 238 186"),
    "triste": ("M200 292 L162 392 M200 292 L238 394", LEGS, EYES + " M146 126 L178 114 M254 126 L222 114", "M170 210 C188 190 214 190 232 212"),
    "pensando": ("M200 290 L142 372 M200 292 L270 330 L222 246", LEGS, "M164 130 L165 142 M238 130 L239 142 M146 116 L178 118 M222 104 L254 98", "M176 206 L224 200"),
    "sorprendido": ("M200 290 L120 258 M200 290 L282 256", LEGS, "M163 132 C180 132 180 162 163 160 C148 158 148 134 163 132 M237 132 C254 132 254 162 237 160 C222 158 222 134 237 132", "M200 190 C218 190 218 220 200 220 C182 220 182 190 200 190"),
    "enojado": ("M200 292 L134 330 L168 376 M200 292 L268 328 L234 376", LEGS, EYES + " M144 112 L180 130 M256 112 L220 130", "M172 208 L228 204"),
    "senalando": ("M200 290 L140 372 M200 288 L300 250 L352 214", LEGS, EYES, "M170 194 C186 212 216 212 232 192"),
    "celebrando": ("M200 288 L96 262 L72 170 M200 288 L304 262 L330 168", "M200 400 L140 520 L108 510 M200 400 L262 522 L294 508", "M154 146 C160 132 172 132 178 146 M224 146 C230 132 242 132 248 146", "M162 186 C176 232 228 232 240 184"),
    "corriendo": ("M200 290 L132 320 L112 268 M200 290 L272 342 L322 306", "M200 400 L150 470 L84 470 M200 400 L272 462 L266 548", EYES + " M146 118 L178 126 M254 118 L222 126", "M176 204 C190 212 212 212 226 202"),
    "cansado": ("M200 310 L156 420 M200 310 L244 420", "M200 400 L120 470 L130 544 M200 400 L278 470 L270 544", "M148 146 L178 146 M222 146 L252 146", "M174 208 C188 200 212 200 228 210"),
}
SOUND = {"feliz": "ping", "celebrando": "sparkle", "triste": "error", "sorprendido": "ping", "enojado": "error"}


def make(engine):
    e, OFF = engine.e, engine.OFF

    class Look(engine.Build):
        cap_on = ("#ffffff", "var(--accent)")
        cap_off = ("#16171a", "#ffffff")

        def __init__(self, spec):
            super().__init__(spec)
            self.outro = any(isinstance(s, dict) and s.get("outro") == "leon" for s in spec.get("scenes", []))
            if self.outro:  # tiempo para el león después de la última palabra
                self.total = round(self.total + 1.5, 2)

        def s_split(self, sid, s, a, b):
            """Pantalla dividida: arriba tu dibujo, abajo un collage de fotos."""
            src = self.img(s.get("image"))
            if not src:
                return ""
            w, h = self.size(src)
            k = min(1040 / w, 850 / h)
            left, top = (1080 - w * k) / 2, 90 + (850 - h * k)
            art = f'<img src="{src}">'

            def part(cls, box):
                """Tapa un trozo del dibujo y devuelve ese mismo trozo suelto, para moverlo."""
                x, y, x2, y2 = box
                pos = f"left:{x * k:.0f}px;top:{y * k:.0f}px;width:{(x2 - x) * k:.0f}px;height:{(y2 - y) * k:.0f}px"
                return (f'<div class="patch" style="{pos}"></div>',
                        f'<div class="cut {cls}" style="{pos};background-image:url({src});background-size:{w * k:.0f}px {h * k:.0f}px;'
                        f'background-position:{-x * k:.0f}px {-y * k:.0f}px"></div>')

            def move(sel, frm, to, at, d, ease="power2.out"):
                self.js.append(f"tl.fromTo('#{sid} {sel}',{frm},{{...{to},duration:{d:.3f},ease:'{ease}',immediateRender:false}},{at:.3f});")

            fx = s.get("fx")
            if fx == "podium":
                move(".art", "{y:-900,scale:1}", "{y:0,scale:1}", a, .35, "power4.in")
                self.sound("pop", a + .35, -8)
            else:
                move(".art", "{scale:1.45,y:0}", "{scale:1,y:0}", a, .28, "back.out(2)")
                self.sound("pop", a, -12)
            move(".zoom", "{scale:1}", "{scale:1.07}", a + .3, max(.2, b - a - .3), "none")
            # sacudidas enérgicas cada tanto
            t = a + .45
            while t < b - .3:
                for n, (dx, dr) in enumerate(((-16, -1.6), (13, 1.3), (-8, -.8), (0, 0))):
                    self.js.append(f"tl.set('#{sid} .shake',{{x:{dx},rotation:{dr}}},{t + n * .055:.3f});")
                t += 1.15
            if fx == "orbit":
                cover = part("none", (420, 0, w, 505))[0]
                art += cover
                cx, cy, r = 668, 262, 172
                heads = ((540, 25, 740, 210), (668, 262, 912, 462), (428, 262, 592, 452))
                art += (f'<svg class="ring" viewBox="0 0 {w} {h}" style="width:{w * k:.0f}px;height:{h * k:.0f}px">'
                        f'<circle cx="{cx}" cy="{cy}" r="{r}" fill="none" stroke="#111" stroke-width="14" stroke-dasharray="270 90"/></svg>')
                self.js.append(f"tl.fromTo('#{sid} .ring circle',{{strokeDashoffset:0}},{{strokeDashoffset:-{int(2 * math.pi * r * 2)},duration:{b - a:.2f},ease:'none',immediateRender:false}},{a:.3f});")
                for i, box in enumerate(heads):
                    piece = part(f"h{i}", box)[1]
                    art += piece
                    hx, hy = (box[0] + box[2]) / 2, (box[1] + box[3]) / 2
                    steps = int((b - a) / .1) + 1
                    for n in range(steps):
                        ang = -math.pi / 2 + i * 2 * math.pi / 3 + n * .1 * 2 * math.pi / 2.4
                        self.js.append(f"tl.set('#{sid} .h{i}',{{x:{(cx + r * math.cos(ang) - hx) * k:.1f},y:{(cy + r * math.sin(ang) - hy) * k:.1f},scale:.82}},{a + n * .1:.3f});")
            elif fx == "run":
                # contorno de los tres que corren: esquiva el pelo del protagonista e incluye la mano en la puerta
                poly = ((395, 95), (752, 95), (752, 255), (826, 255), (826, 298), (754, 318), (754, 480),
                        (318, 480), (318, 395), (345, 350), (380, 340), (382, 200), (378, 130))
                clip = "clip-path:polygon(" + ",".join(f"{x * k:.1f}px {y * k:.1f}px" for x, y in poly) + ")"
                size = f"left:0;top:0;width:{w * k:.0f}px;height:{h * k:.0f}px;{clip}"
                art += (f'<div class="patch" style="{size}"></div>'
                        f'<div class="cut runners" style="{size};background-image:url({src});background-size:100% 100%"></div>')
                move(".runners", f"{{x:{-35 * k:.0f}}}", "{x:0}", a + .1, .9, "power2.out")
                t, n = a + .1, 0
                while t < b:
                    self.js.append(f"tl.set('#{sid} .runners',{{y:{-10 if n % 2 else 0}}},{t:.3f});")
                    t, n = t + .12, n + 1
            elif fx == "rise":
                at = self.cue(s.get("fx_at"), a, b, 1, 2)
                for i, (x, y) in enumerate(((880, 620), (965, 520), (905, 400))):  # flechas que suben sin parar
                    art_up = f'<div class="up u{i}" style="left:{x - left:.0f}px;top:{y - top:.0f}px">▲</div>'
                    art += art_up
                    self.js.append(f"tl.set('#{sid} .u{i}',{{opacity:0}},0);")
                    t, n = at + i * .16, 0
                    while t < b - .3:
                        move(f".u{i}", "{y:80,opacity:1,scale:.6}", "{y:-220,opacity:0,scale:1.25}", t, .55, "power1.out")
                        t += .6
                self.sound("ping", at, -10)

            out = (f'<div class="upper"><div class="shake"><div class="zoom"><div class="art" style="left:{left:.0f}px;top:{top:.0f}px;width:{w * k:.0f}px;height:{h * k:.0f}px">{art}</div></div></div></div>'
                   + self.collage(sid, s.get("fotos", []), a, b))
            if s.get("outro") == "leon":
                out += self.leon(sid, b)
            return out

        def leon(self, sid, b):
            """Remate: desde «¡Es la marcha del león!» entra el león y ruge cada vez más fuerte."""
            end = self.total
            clean = [w["w"].lower().strip("¡!¿?.,…\"«» ") for w in self.words]
            calls = [i for i, w in enumerate(clean) if w == "marcha"]  # cada vez que se dice la frase
            if calls:
                t = self.words[max(0, calls[0] - 2)]["s"] + OFF - .1
                hits = [self.words[min(len(clean) - 1, i + 2)]["s"] + OFF for i in calls]
            else:
                t = self.words[-1]["e"] + 1.7
                hits = [t + .1]
            hits.append(min(self.words[-1]["e"] + OFF + .15, end - 1.2))  # rugido final
            self.music_from = t
            self.js.append(f"tl.set('#leon',{{display:'none'}},0);tl.set('#leon',{{display:'block'}},{t:.3f});")
            self.js.append(f"tl.fromTo('#leon .beast',{{scale:.05,rotation:-25}},{{scale:.62,rotation:0,duration:.4,ease:'back.out(2.2)',immediateRender:false}},{t:.3f});")
            self.js.append(f"tl.fromTo('#leon .rays',{{rotation:0}},{{rotation:150,duration:{end - t:.2f},ease:'power1.in',immediateRender:false}},{t:.3f});")
            for n, at in enumerate(hits):
                k = (n + 1) / len(hits)
                self.sound("roar", at, round(-17 + 15 * k, 1))
                big = .62 + .5 * k
                self.js.append(f"tl.to('#leon .beast',{{scale:{big:.2f},duration:.18,ease:'back.out(3)'}},{max(at, t + .4):.3f});")
                self.js.append(f"tl.fromTo('#leon .shout',{{scale:{.6 + .3 * k:.2f}}},{{scale:{.8 + .35 * k:.2f},duration:.2,ease:'back.out(3)',immediateRender:false}},{at:.3f});")
                for j in range(8):  # sacudida del rugido
                    self.js.append(f"tl.set('#leon .quake',{{x:{(-1) ** j * 34 * k:.0f},y:{(-1) ** (j // 2) * 18 * k:.0f}}},{at + .2 + j * .06:.3f});")
                self.js.append(f"tl.set('#leon .quake',{{x:0,y:0}},{at + .7:.3f});")
            return (f'<div id="leon"><div class="rays"></div><div class="quake">{lion("beast")}</div>'
                    '<div class="shout">¡ES LA MARCHA<br>DEL LEÓN!</div></div>')

        def figure(self, uid, pose, a, b, cls="", talk=True):
            """El monigote en una pose; respira, parpadea y mueve la boca mientras se habla."""
            arms, legs, eyes, mouth = POSES.get(str(pose), POSES["parado"])
            body = "M200 242 L200 400" if pose != "cansado" else "M202 242 C214 300 212 350 200 400"
            out = (f'<svg id="{uid}" class="tito {cls}" viewBox="60 0 320 570" fill="none" stroke="#16171a" stroke-width="11" stroke-linecap="round" stroke-linejoin="round">'
                   f'<path d="{HEAD}" fill="#fff"/><path d="{CURL}"/><path d="{body} {arms} {legs}"/><path class="eyes" d="{eyes}"/>'
                   f'<path class="shut" d="{mouth}"/><ellipse class="open" cx="200" cy="203" rx="24" ry="20" fill="#16171a"/></svg>')
            t = a + 1.3
            while t < b - .2:
                self.js.append(f"tl.set('#{uid} .eyes',{{opacity:0}},{t:.3f});tl.set('#{uid} .eyes',{{opacity:1}},{t + .12:.3f});")
                t += 2.7
            if talk:
                for w in self.words:
                    s, f = w["s"] + OFF, w["e"] + OFF
                    if a <= s < b:
                        mid = s + max(.08, min(.2, (f - s) * .6))
                        self.js.append(f"tl.set('#{uid} .open',{{opacity:1}},{s:.3f});tl.set('#{uid} .shut',{{opacity:0}},{s:.3f});")
                        self.js.append(f"tl.set('#{uid} .open',{{opacity:0}},{mid:.3f});tl.set('#{uid} .shut',{{opacity:1}},{mid:.3f});")
            t = a
            while t < b:
                self.js.append(f"tl.to('#{uid}',{{y:-10,duration:.45,ease:'sine.inOut'}},{t:.3f});tl.to('#{uid}',{{y:0,duration:.45,ease:'sine.inOut'}},{t + .45:.3f});")
                t += .9
            return out

        def bubble(self, sid, key, text, t, cls=""):
            if not text:
                return ""
            self.pop(f"#{sid} .{key}", t, .3, y=30)
            return f'<div class="say {key} {cls}">{e(text, 40)}</div>'

        def prop(self, sid, name, t):
            if not name:
                return ""
            self.pop(f"#{sid} .prop", t, .35)
            return f'<div class="prop">{svg(name, size=260, width=10)}</div>'

        def heading(self, sid, s, a):
            if not s.get("title") or s["type"] in ("cierre", "split"):
                return ""
            self.pop(f"#{sid} .head", a + .05, .3, y=-40)
            return f'<div class="head">{e(s["title"], 30)}</div>'

        def enter(self, sid, i, s, a, b):
            self.js.append(f"tl.set('.brandtag',{{opacity:{0 if s['type'] == 'cierre' else 1}}},{a:.3f});")
            if s["type"] == "split":
                return
            if s.get("pose") in SOUND:
                self.sound(SOUND[s["pose"]], a + .05, -20)
            elif i:
                self.sound("pop", a)

        def s_escena(self, sid, s, a, b):
            fig = self.figure(sid + "f", s.get("pose", "parado"), a, b, "solo" + (" with-prop" if s.get("prop") else ""))
            label = ""
            if s.get("label"):
                self.pop(f"#{sid} .tag", self.cue(s.get("label_at"), a, b, 1, 2), .35)
                label = f'<div class="tag">{e(s["label"], 26)}</div>'
            return (self.bubble(sid, "b1", s.get("say"), self.cue(s.get("say_at"), a, b, 0, 2), "top") + fig
                    + self.prop(sid, s.get("prop"), self.cue(s.get("prop_at"), a, b, 1, 3)) + label + '<div class="floor"></div>')

        def s_dos(self, sid, s, a, b):
            out = []
            for k, key in enumerate(("left", "right")):
                side = s.get(key) if isinstance(s.get(key), dict) else {}
                t = a + .15 if k == 0 else self.cue(s.get("right_at"), a, b, 1, 2)
                out.append(self.figure(f"{sid}f{k}", side.get("pose", "parado"), t if k else a, b, f"duo d{k}", talk=k == 0))
                if k:
                    self.pop(f"#{sid}f{k}", t, .35)
                out.append(self.bubble(sid, f"b{k}", side.get("say"), t + .2, f"d{k}"))
            return "".join(out) + '<div class="floor"></div>'

        def s_reaccion(self, sid, s, a, b):
            """Primer plano de la cara, para el remate."""
            self.js.append(f"tl.fromTo('#{sid}f',{{scale:1}},{{scale:1.14,duration:{b - a:.2f},ease:'none',immediateRender:false}},{a:.3f});")
            self.pop(f"#{sid} .shout", a + .25, .3)
            fig = self.figure(sid + "f", s.get("pose", "sorprendido"), a, b, "close")
            return f'<div class="shout">{e(s.get("text", ""), 24)}</div>{fig}'

        def s_cifra(self, sid, s, a, b):
            self.pop(f"#{sid} .num", a + .2, .4)
            self.pop(f"#{sid} .tag", a + .7, .35)
            return (f'<div class="num">{e(s.get("value", ""), 9)}</div><div class="tag high">{e(s.get("label", ""), 26)}</div>'
                    + self.figure(sid + "f", s.get("pose", "senalando"), a, b, "small") + '<div class="floor"></div>')

        def s_foto(self, sid, s, a, b):
            src = self.img(s.get("image"))
            if not src:
                return self.s_escena(sid, {"pose": "senalando", "label": s.get("note", "")}, a, b)
            self.pop(f"#{sid} .frame", a + .1, .35)
            return (f'<div class="frame"><img src="{src}"></div>' + self.figure(sid + "f", "senalando", a, b, "tiny")
                    + self.bubble(sid, "b1", s.get("note"), a + .6, "low") + '<div class="floor"></div>')

        def s_cierre(self, sid, s, a, b):
            self.pop(f"#{sid} .claim", a + .1, .4)
            t = self.cue(s.get("cta_at"), a, b, 1, 2)
            self.pop(f"#{sid} .ask", t, .35)
            self.sound("chime", t, -18)
            return (self.logo("end") + f'<div class="claim">{e(s.get("claim", ""), 40)}</div><div class="ask">{e(s.get("cta", ""), 22)}</div>'
                    f'<div class="url">{e(self.brand.get("url", ""), 34)}</div>' + self.figure(sid + "f", "celebrando", a, b, "tiny end", talk=False))

    return Look
