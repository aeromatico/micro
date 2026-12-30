"""Top 3: cuenta regresiva con una tarjeta grande por puesto."""
from doodles import svg


def make(engine):
    e = engine.e

    class Look(engine.Build):
        cap_on = ("#14132b", "var(--accent)")
        cap_off = ("#ffffff", "#2a2850")

        def heading(self, sid, s, a):
            return ""

        def enter(self, sid, i, s, a, b):
            self.js.append(f"tl.set('.brandtag',{{opacity:{0 if s['type'] == 'cierre' else 1}}},{a:.3f});")

        def s_portada(self, sid, s, a, b):
            self.pop(f"#{sid} .big", a + .05, .4)
            self.pop(f"#{sid} .num", a + .3, .45, y=200)
            self.pop(f"#{sid} .hook", a + .9, .35)
            self.sound("pop", a + .3)
            return (f'<div class="big">TOP</div><div class="num">{e(s.get("count", 3), 2)}</div>'
                    f'<div class="hook">{e(s.get("text", ""), 48)}</div>')

        def s_puesto(self, sid, s, a, b):
            done = int(s["rank"]) if str(s.get("rank", "")).isdigit() else 1
            self.js.append(f"tl.fromTo('#{sid} .rank',{{scale:3,opacity:0}},{{scale:1,opacity:1,duration:.3,ease:'power4.in',immediateRender:false}},{a:.3f});")
            self.js.append(f"tl.fromTo('#{sid} .card3',{{x:1100}},{{x:0,duration:.4,ease:'back.out(1.3)',immediateRender:false}},{a + .25:.3f});")
            self.pop(f"#{sid} .why", self.cue(s.get("note_at"), a, b, 1, 2), .35)
            self.sound("ping" if done == 1 else "click", a + .28, -16)
            src = self.img(s.get("image"))
            art = f'<img src="{src}">' if src else svg(s.get("icon"), size=380, width=9)
            total = max(1, min(5, int(self.count)))
            dots = "".join(f'<i class="{"on" if n >= done else ""}"></i>' for n in range(total, 0, -1))
            return (f'<div class="dots">{dots}</div><div class="rank">#{done}</div><div class="card3{" gold" if done == 1 else ""}">{art}'
                    f'<b>{e(s.get("title", ""), 30)}</b></div><div class="why">{e(s.get("note", ""), 60)}</div>')

        def s_cierre(self, sid, s, a, b):
            self.pop(f"#{sid} .claim", a + .1, .4)
            t = self.cue(s.get("cta_at"), a, b, 1, 2)
            self.pop(f"#{sid} .ask", t, .35)
            self.sound("sparkle", t, -18)
            return (self.logo("end") + f'<div class="claim">{e(s.get("claim", ""), 40)}</div><div class="ask">{e(s.get("cta", ""), 22)}</div>'
                    f'<div class="url">{e(self.brand.get("url", ""), 34)}</div>')

        @property
        def count(self):
            return sum(1 for s in self.spec.get("scenes", []) if isinstance(s, dict) and s.get("type") == "puesto") or 3

    return Look
