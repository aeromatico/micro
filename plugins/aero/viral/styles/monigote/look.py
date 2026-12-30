"""Monigote: un personaje propio de palitos («Tito», cabeza redonda y un rulo) actúa lo que dice la voz."""
from doodles import svg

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
            if not s.get("title") or s["type"] == "cierre":
                return ""
            self.pop(f"#{sid} .head", a + .05, .3, y=-40)
            return f'<div class="head">{e(s["title"], 30)}</div>'

        def enter(self, sid, i, s, a, b):
            self.js.append(f"tl.set('.brandtag',{{opacity:{0 if s['type'] == 'cierre' else 1}}},{a:.3f});")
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
