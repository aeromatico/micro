"""Chat: la historia se cuenta como una conversación que aparece mensaje a mensaje (diseño propio)."""
from doodles import svg


def make(engine):
    e = engine.e

    class Look(engine.Build):
        cap_on = ("#ffffff", "var(--accent)")
        cap_off = ("#15171c", "#ffffff")

        def heading(self, sid, s, a):
            return ""

        def enter(self, sid, i, s, a, b):
            self.js.append(f"tl.set('.brandtag',{{opacity:0}},{a:.3f});")

        def s_hilo(self, sid, s, a, b):
            """Mensajes que se acumulan; los viejos suben y salen por arriba."""
            items = [x for x in s.get("items", []) if isinstance(x, dict)][:12]
            out, t = [], a
            for i, it in enumerate(items):
                mine = str(it.get("from", "")) == "yo"
                t = max(t + .35, self.cue(it.get("at"), a, b, i, len(items)))
                self.js.append(f"tl.set('#{sid}m{i}',{{display:'none'}},0);tl.set('#{sid}m{i}',{{display:'block'}},{t:.3f});")
                self.js.append(f"tl.fromTo('#{sid}m{i}',{{scale:.6,opacity:0}},{{scale:1,opacity:1,duration:.22,ease:'back.out(1.8)',immediateRender:false}},{t:.3f});")
                if not mine and t - a > .7:  # «escribiendo…» antes de lo que llega
                    self.js.append(f"tl.set('#{sid}w{i}',{{display:'none'}},0);tl.set('#{sid}w{i}',{{display:'flex'}},{t - .55:.3f});tl.set('#{sid}w{i}',{{display:'none'}},{t:.3f});")
                    for d in range(3):
                        self.js.append(f"tl.fromTo('#{sid}w{i} i:nth-child({d + 1})',{{y:0}},{{y:-12,duration:.14,yoyo:true,repeat:1,immediateRender:false}},{t - .5 + d * .09:.3f});")
                    out.append(f'<div class="typing" id="{sid}w{i}"><i></i><i></i><i></i></div>')
                self.sound("click-soft" if mine else "pop", t, -12 if mine else -16)
                icon = svg(it["icon"], size=130, width=10) if it.get("icon") else ""
                photo = self.img(it.get("image"))
                pic = f'<img src="{photo}">' if photo else ""
                out.append(f'<div class="msg {"mine" if mine else "theirs"}" id="{sid}m{i}">{pic}{icon}<p>{e(it.get("text", ""), 70)}</p></div>')
            who = str(s.get("name") or "Cliente")
            head = f'<div class="top"><b>{e(who[:1].upper(), 1)}</b><div><strong>{e(who, 22)}</strong><small>en línea</small></div></div>'
            return head + '<div class="thread">' + "".join(out) + "</div>"

        def s_cierre(self, sid, s, a, b):
            self.pop(f"#{sid} .claim", a + .1, .4)
            t = self.cue(s.get("cta_at"), a, b, 1, 2)
            self.pop(f"#{sid} .ask", t, .35)
            self.sound("chime", t, -18)
            return (self.logo("end") + f'<div class="claim">{e(s.get("claim", ""), 40)}</div><div class="ask">{e(s.get("cta", ""), 22)}</div>'
                    f'<div class="url">{e(self.brand.get("url", ""), 34)}</div>')

    return Look
