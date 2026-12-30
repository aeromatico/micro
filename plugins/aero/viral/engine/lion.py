"""León propio para el remate: melena en puntas, ceño y rugido."""
import math


def _star(points, outer, inner, turn=0.0):
    out = []
    for i in range(points * 2):
        r = outer if i % 2 == 0 else inner
        a = math.pi * i / points + turn
        out.append(f"{250 + r * math.cos(a):.0f},{250 + r * math.sin(a):.0f}")
    return " ".join(out)


def lion(cls=""):
    k = 'stroke="#1a0d05" stroke-width="9" stroke-linejoin="round" stroke-linecap="round"'
    return (f'<svg class="{cls}" viewBox="0 0 500 500">'
            f'<polygon points="{_star(19, 246, 186)}" fill="#c2410c" {k}/><polygon points="{_star(17, 205, 158, .18)}" fill="#f59e0b" {k}/>'
            f'<circle cx="152" cy="150" r="36" fill="#fbbf24" {k}/><circle cx="348" cy="150" r="36" fill="#fbbf24" {k}/>'
            f'<path d="M250 118 C338 118 376 180 370 262 C364 352 312 398 250 398 C188 398 136 352 130 262 C124 180 162 118 250 118Z" fill="#fbbf24" {k}/>'
            f'<path d="M160 195 L232 232 M340 195 L268 232" fill="none" stroke="#1a0d05" stroke-width="17" stroke-linecap="round"/>'
            '<circle cx="204" cy="240" r="14" fill="#1a0d05"/><circle cx="296" cy="240" r="14" fill="#1a0d05"/>'
            f'<path d="M222 268 L278 268 L250 298Z" fill="#1a0d05" {k}/>'
            f'<path d="M184 312 C214 292 286 292 316 312 C316 366 286 392 250 392 C214 392 184 366 184 312Z" fill="#7f1d1d" {k}/>'
            '<path d="M202 308 L216 344 L232 303Z M298 308 L284 344 L268 303Z M222 385 L234 358 L244 390Z M278 385 L266 358 L256 390Z" fill="#fff"/>'
            '</svg>')
