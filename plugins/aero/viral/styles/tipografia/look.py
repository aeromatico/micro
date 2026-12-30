"""Tipografía en movimiento: las palabras son la imagen; cada una golpea cuando se dice."""
from doodles import svg

TONES = {"oscuro": ("#101114", "#ffffff"), "claro": ("#f3efe6", "#101114"), "acento": ("var(--accent)", "#101114")}


def make(engine):
    e, OFF, norm = engine.e, engine.OFF, engine.norm

    class Look(engine.Build):
        def heading(self, sid, s, a):
            return ""

        def enter(self, sid, i, s, a, b):
            bg, ink = TONES.get(str(s.get("tone")), TONES["oscuro"])
            end = s["type"] == "cierre"
            self.js.append(f"tl.set('#root',{{background:'{bg}',color:'{ink}'}},{a:.3f});tl.set('.brandtag',{{opacity:{0 if end else .7}}},{a:.3f});")
            self.js.append(f"tl.set('.cap',{{display:'{'none' if end else 'flex'}'}},{a:.3f});")
            if i:
                self.sound("pop", a, -14)

        def s_tono(self, sid, s, a, b):
            if not s.get("icon"):
                return ""
            self.pop(f"#{sid} .mark", a + .1, .35, y=-80)
            return f'<div class="mark">{svg(s["icon"], size=300, width=12)}</div>'

        def s_cierre(self, sid, s, a, b):
            self.pop(f"#{sid} .claim", a + .05, .35, y=160)
            t = self.cue(s.get("cta_at"), a, b, 1, 2)
            self.pop(f"#{sid} .ask", t, .35)
            self.sound("chime", t, -18)
            return (self.logo("end") + f'<div class="claim">{e(s.get("claim", ""), 40)}</div><div class="ask">{e(s.get("cta", ""), 22)}</div>'
                    f'<div class="url">{e(self.brand.get("url", ""), 34)}</div>')

        def captions(self):
            """Frases de hasta 3 palabras, gigantes; cada palabra entra en su momento."""
            strong = {norm(w) for s in self.spec.get("scenes", []) if isinstance(s, dict) for w in s.get("highlight", []) if isinstance(w, str)}
            groups, cur = [], []
            for w in self.words:
                cur.append(w)
                if w["w"][-1:] in ".,:;?!…" or len(cur) == 3 or sum(len(x["w"]) for x in cur) >= 15:
                    groups.append(cur)
                    cur = []
            if cur:
                groups.append(cur)
            out = []
            for i, g in enumerate(groups):
                spans = []
                for j, w in enumerate(g):
                    text = w["w"].strip("—.,;:")
                    hot = " hot" if norm(text) in strong else ""
                    size = min(230, int(1750 / max(6, len(text))))
                    spans.append(f'<span class="k{hot}" id="k{i}_{j}" style="font-size:{size}px">{e(text, 24)}</span>')
                    t = w["s"] + OFF
                    self.js.append(f"tl.set('#k{i}_{j}',{{opacity:0}},0);")
                    self.js.append(f"tl.fromTo('#k{i}_{j}',{{opacity:1,scale:{1.9 if hot else 1.45},y:{0 if j % 2 else 40}}},{{opacity:1,scale:1,y:0,duration:.16,ease:'power4.out',immediateRender:false}},{t:.3f});")
                a = max(0, g[0]["s"] + OFF - .02)
                b = groups[i + 1][0]["s"] + OFF - .02 if i + 1 < len(groups) else g[-1]["e"] + OFF + .5
                out.append(f'<div class="cap" id="c{i}">{"".join(spans)}</div>')
                self.js.append(f"tl.set('#c{i}',{{opacity:1}},{a:.3f});tl.set('#c{i}',{{opacity:0}},{b:.3f});")
            return out

    return Look
