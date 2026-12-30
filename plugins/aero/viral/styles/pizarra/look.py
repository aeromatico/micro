"""Pizarra: todo se escribe y se dibuja a marcador mientras la voz lo explica."""
from doodles import svg


def make(engine):
    e, OFF = engine.e, engine.OFF

    class Look(engine.Build):
        cap_on = ("#fdfcf8", "var(--accent)")
        cap_off = ("#1b1d21", "#ffffff")

        def write(self, sel, t, d=.5):
            """El texto aparece de izquierda a derecha, como si se escribiera."""
            self.js.append(f"tl.set('{sel}',{{clipPath:'inset(-20% 102% -20% -5%)'}},0);")
            self.js.append(f"tl.to('{sel}',{{clipPath:'inset(-20% -5% -20% -5%)',duration:{d},ease:'none'}},{t:.3f});")

        def draw(self, sel, t, d=.45, stagger=.12):
            self.js.append(f"tl.to('{sel} .draw',{{strokeDashoffset:0,duration:{d},ease:'power1.inOut',stagger:{stagger}}},{t:.3f});")
            self.sound("click-soft", t, -14)

        def icon(self, sid, key, name, size, t, cls=""):
            self.draw(f"#{sid}{key}", t)
            return svg(name, cls, size, uid=sid + key, draw=True)

        def heading(self, sid, s, a):
            if not s.get("title") or s["type"] in ("titulo", "cierre"):
                return ""
            self.write(f"#{sid} .head span", a + .05)
            self.draw(f"#{sid} .under", a + .45, .3)
            return (f'<div class="head"><span>{e(s["title"], 30)}</span><svg class="under" viewBox="0 0 600 30" width="600" height="30">'
                    '<path class="draw" pathLength="1" d="M8 20 C150 6 330 24 592 9"/></svg></div>')

        def enter(self, sid, i, s, a, b):
            self.js.append(f"tl.set('.brandtag',{{opacity:{0 if s['type'] == 'cierre' else 1}}},{a:.3f});")
            if i:  # borrado de la pizarra entre escenas
                self.js.append(f"tl.fromTo('#{sid}',{{x:90}},{{x:0,duration:.22,ease:'power2.out',immediateRender:false}},{a:.3f});")

        def s_titulo(self, sid, s, a, b):
            self.write(f"#{sid} .big", a + .1, .8)
            art = self.icon(sid, "i", s.get("icon", "idea"), 520, a + .7, "hero")
            return f'<div class="big">{e(s.get("text", s.get("title", "")), 48)}</div>{art}'

        def s_idea(self, sid, s, a, b):
            art = self.icon(sid, "i", s.get("icon"), 560, a + .3, "mid")
            t = self.cue(s.get("label_at"), a, b, 1, 3)
            self.write(f"#{sid} .label", t)
            self.write(f"#{sid} .note", t + .7)
            self.draw(f"#{sid} .ring", t + .4, .6)
            ring = ('<svg class="ring" viewBox="0 0 900 200" width="900" height="200"><path class="draw" pathLength="1" '
                    'd="M450 12 C760 6 892 50 884 102 C874 168 650 192 440 188 C210 186 18 160 20 96 C24 40 200 14 500 20"/></svg>')
            return f'{art}{ring}<div class="label">{e(s.get("label", ""), 22)}</div><div class="note">{e(s.get("note", ""), 44)}</div>'

        def s_flujo(self, sid, s, a, b):
            items = [x for x in s.get("items", []) if isinstance(x, dict)][:4]
            out, n = [], max(1, len(items))
            gap = min(330, 1000 // n)
            for i, it in enumerate(items):
                t = self.cue(it.get("at"), a, b, i, n)
                top = 440 + i * gap
                out.append(f'<div class="pnode" style="top:{top}px">{self.icon(sid, f"i{i}", it.get("icon"), 190, t)}<b id="{sid}t{i}">{e(it.get("label", ""), 20)}</b></div>')
                self.write(f"#{sid}t{i}", t + .3)
                if i:
                    self.draw(f"#{sid}a{i}", t - .25, .25)
                    out.append(f'<svg id="{sid}a{i}" class="arrow" style="top:{top - gap + 190}px;height:{gap - 190}px" viewBox="0 0 60 100" preserveAspectRatio="none">'
                               '<path class="draw" pathLength="1" d="M30 4 C22 34 38 60 30 92"/><path class="draw" pathLength="1" d="M10 70 L30 96 L50 70"/></svg>')
            return "".join(out)

        def s_comparar(self, sid, s, a, b):
            out = []
            self.draw(f"#{sid} .split", a + .2, .5)
            for k, key in enumerate(("left", "right")):
                side = s.get(key) if isinstance(s.get(key), dict) else {}
                t = a + .3 if k == 0 else self.cue(s.get("right_at"), a, b, 1, 2)
                art = self.icon(sid, f"i{k}", side.get("icon", "equis" if k == 0 else "check"), 250, t)
                rows = "".join(f'<li id="{sid}l{k}{i}">{e(x, 18)}</li>' for i, x in enumerate(list(side.get("items", []))[:3]))
                self.write(f"#{sid} .c{k} h3", t + .2)
                for i in range(len(list(side.get("items", []))[:3])):
                    self.write(f"#{sid}l{k}{i}", t + .7 + i * .45, .35)
                out.append(f'<div class="col c{k}">{art}<h3>{e(side.get("label", ""), 14)}</h3><ul>{rows}</ul></div>')
            return '<svg class="split" viewBox="0 0 20 900" width="20" height="900"><path class="draw" pathLength="1" d="M10 6 C2 260 18 620 9 894"/></svg>' + "".join(out)

        def s_lista(self, sid, s, a, b):
            items = [x for x in s.get("items", []) if isinstance(x, dict)][:4]
            out = []
            for i, it in enumerate(items):
                t = self.cue(it.get("at"), a, b, i, len(items))
                out.append(f'<div class="item">{self.icon(sid, f"c{i}", "check", 110, t + .35, "tick")}<b id="{sid}t{i}">{e(it.get("text", ""), 26)}</b></div>')
                self.write(f"#{sid}t{i}", t)
            return '<div class="list">' + "".join(out) + "</div>"

        def s_cifra(self, sid, s, a, b):
            self.write(f"#{sid} .num", a + .25, .6)
            self.draw(f"#{sid} .ring", a + .8, .6)
            self.write(f"#{sid} .label", a + 1.2)
            art = self.icon(sid, "i", s["icon"], 300, a + 1.4, "low") if s.get("icon") else ""
            return ('<svg class="ring num-ring" viewBox="0 0 900 480" width="900" height="480"><path class="draw" pathLength="1" '
                    'd="M470 14 C740 20 890 120 884 250 C878 390 670 466 430 462 C190 458 14 372 18 232 C24 96 230 8 560 30"/></svg>'
                    f'<div class="num">{e(s.get("value", ""), 9)}</div><div class="label">{e(s.get("label", ""), 30)}</div>{art}')

        def s_foto(self, sid, s, a, b):
            src = self.img(s.get("image"))
            if not src:
                return self.s_idea(sid, {"icon": s.get("icon", "idea"), "label": s.get("note", "")}, a, b)
            self.pop(f"#{sid} .pin", a + .1, .3)
            self.write(f"#{sid} .note", a + .7)
            self.sound("click", a + .1)
            return f'<div class="pin {self.shape(s.get("image"))}"><i></i><img src="{src}"></div><div class="note">{e(s.get("note", ""), 40)}</div>'

        def s_cierre(self, sid, s, a, b):
            self.write(f"#{sid} .claim", a + .15, .8)
            t = self.cue(s.get("cta_at"), a, b, 1, 2)
            self.pop(f"#{sid} .ask", t, .4)
            self.draw(f"#{sid} .under", t + .3, .4)
            self.sound("chime", t, -18)
            claim = e(s.get("claim", ""), 40)
            mark = e(s.get("highlight", ""), 20)
            if mark:
                claim = claim.replace(mark, f"<em>{mark}</em>")
            return (self.logo("end") + f'<div class="claim">{claim}</div><div class="ask">{e(s.get("cta", ""), 22)}</div>'
                    '<svg class="under end" viewBox="0 0 600 30" width="600" height="30"><path class="draw" pathLength="1" d="M8 20 C150 6 330 24 592 9"/></svg>'
                    f'<div class="url">{e(self.brand.get("url", ""), 34)}</div>')

    return Look
