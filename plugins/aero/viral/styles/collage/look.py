"""Collage: recortes de papel que caen y se pegan a tirones (stop motion) sobre una mesa de trabajo."""
import random
import subprocess

from doodles import svg

PAPERS = ["#fdf6e3", "#ffd23f", "#ef6f5e", "#7cc6b2", "#a9b7f0"]


def make(engine):
    e = engine.e

    class Look(engine.Build):
        cap_on = ("#141414", "#ffd23f")
        cap_off = ("#141414", "#fdf6e3")

        def stick(self, sel, t, turn=0, sound="pop"):
            """Pega un recorte: aparece grande y torcido y se asienta en tres saltos."""
            self.js.append(f"tl.set('{sel}',{{opacity:0}},0);")
            self.js.append(f"tl.fromTo('{sel}',{{opacity:1,scale:1.35,rotation:{turn + 9}}},{{opacity:1,scale:1,rotation:{turn},duration:.24,ease:'steps(3)',immediateRender:false}},{t:.3f});")
            self.sound(sound, t, -15)

        def cutout(self, src):
            """¿La imagen trae fondo transparente? Entonces se recorta por su silueta."""
            r = subprocess.run(["ffprobe", "-v", "error", "-select_streams", "v:0", "-show_entries", "stream=pix_fmt", "-of", "csv=p=0",
                                str(self.job / src)], capture_output=True, text=True, timeout=30)
            return any(x in r.stdout for x in ("rgba", "bgra", "yuva", "pal8", "ya8"))

        def strip(self, sid, key, text, t, limit=26, color=0, turn=None, cls=""):
            turn = random.Random(sid + key).uniform(-4, 4) if turn is None else turn
            self.stick(f"#{sid}{key}", t, round(turn, 1))
            return f'<div id="{sid}{key}" class="strip {cls}" style="background:{PAPERS[color % 5]}">{e(text, limit)}</div>'

        def heading(self, sid, s, a):
            if not s.get("title") or s["type"] in ("titular", "cierre"):
                return ""
            return '<div class="head">' + self.strip(sid, "h", s["title"], a, 24, 1) + "</div>"

        def enter(self, sid, i, s, a, b):
            self.js.append(f"tl.set('.brandtag',{{opacity:{0 if s['type'] == 'cierre' else 1}}},{a:.3f});")
            rnd, t = random.Random(i + 11), a
            while t < b:  # temblor de stop motion, siempre igual en cada render
                self.js.append(f"tl.set('#{sid}',{{x:{rnd.uniform(-4, 4):.1f},y:{rnd.uniform(-4, 4):.1f},rotation:{rnd.uniform(-.25, .25):.2f}}},{t:.3f});")
                t += .25

        def s_titular(self, sid, s, a, b):
            words = str(s.get("text", s.get("title", ""))).split()[:6]
            out = [self.strip(sid, f"w{i}", w, a + .1 + i * .18, 12, i, cls="huge") for i, w in enumerate(words)]
            art = ""
            if s.get("icon"):
                self.stick(f"#{sid}ic", a + .2 + len(words) * .18, -6)
                art = f'<div id="{sid}ic" class="badge">{svg(s["icon"], size=250, width=9)}</div>'
            return '<div class="ransom">' + "".join(out) + "</div>" + art

        def s_recorte(self, sid, s, a, b):
            src = self.img(s.get("image"))
            t = self.cue(s.get("caption_at"), a, b, 1, 2)
            cap = self.strip(sid, "c", s.get("caption", ""), t, 28, 0, cls="foot") if s.get("caption") else ""
            self.stick(f"#{sid}p", a + .1, -2.5)
            if not src:
                return f'<div id="{sid}p" class="card-ico">{svg(s.get("icon"), size=520, width=9)}</div>{cap}'
            if self.cutout(src):
                return f'<img id="{sid}p" class="silhouette" src="{src}">{cap}'
            return f'<div id="{sid}p" class="photo {self.shape(s.get("image"))}"><i></i><img src="{src}"></div>{cap}'

        def s_mosaico(self, sid, s, a, b):
            srcs = [x for x in (self.img(n) for n in s.get("images", [])) if x][:4]
            out, names = [], list(s.get("labels", []))[:4]
            items = srcs or list(s.get("icons", ["idea", "persona", "estrella"]))[:4]
            for i, item in enumerate(items):
                t = self.cue(None, a, b - .6, i, len(items))
                self.stick(f"#{sid}m{i}", t, (-5, 4, 3, -4)[i])
                inner = f'<img src="{item}">' if srcs else svg(item, size=240, width=9)
                label = f"<span>{e(names[i], 14)}</span>" if i < len(names) else ""
                out.append(f'<div id="{sid}m{i}" class="tile t{i}" style="background:{PAPERS[(i + 0) % 5]}">{inner}{label}</div>')
            return "".join(out)

        def s_dato(self, sid, s, a, b):
            self.stick(f"#{sid}v", a + .15, -3, "click")
            t = self.cue(s.get("label_at"), a, b, 1, 2)
            return (f'<div id="{sid}v" class="stat">{e(s.get("value", ""), 9)}</div>'
                    + self.strip(sid, "l", s.get("label", ""), t, 30, 1, 2, "foot"))

        def s_lista(self, sid, s, a, b):
            items = [x for x in s.get("items", []) if isinstance(x, dict)][:4]
            out = [self.strip(sid, f"i{i}", it.get("text", ""), self.cue(it.get("at"), a, b, i, len(items)), 24, i + 2, cls="line") for i, it in enumerate(items)]
            return '<div class="rows">' + "".join(out) + "</div>"

        def s_cita(self, sid, s, a, b):
            self.stick(f"#{sid}n", a + .1, -2)
            self.sound("typing", a + .2, -20)
            who = f"<small>— {e(s['who'], 24)}</small>" if s.get("who") else ""
            return f'<div id="{sid}n" class="memo"><i></i><p>{e(s.get("text", ""), 110)}</p>{who}</div>'

        def s_cierre(self, sid, s, a, b):
            self.stick(f"#{sid}c", a + .15, -2)
            t = self.cue(s.get("cta_at"), a, b, 1, 2)
            self.stick(f"#{sid}k", t, 3, "chime")
            return (self.logo("end") + f'<div id="{sid}c" class="claim">{e(s.get("claim", ""), 40)}</div>'
                    f'<div id="{sid}k" class="ask">{e(s.get("cta", ""), 22)}</div><div class="url">{e(self.brand.get("url", ""), 34)}</div>')

    return Look
