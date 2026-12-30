#!/usr/bin/env python3
"""Generador propio de música de fondo (sin licencias ni costo). Sale de videos/pago-qr-explicado/musica.py.
Uso: python3 music.py ESTADO SEGUNDOS salida.wav    (ESTADO: calma | alegre | suspenso | energia | 8bit | marcha)"""
import array
import math
import random
import sys
import wave

SR = 32000
NOTE = lambda m: 440 * 2 ** ((m - 69) / 12)
#          bpm, acordes (MIDI), arpegio (-1 = silencio), pad, arpegio, caída, bombo, platillo
MOODS = {
    "calma": (84, [[48, 52, 55, 59], [45, 48, 52, 55], [41, 45, 48, 52], [43, 47, 50, 52]], [0, 2, 1, 3, 2, 1, 3, 2], .035, .11, 4.5, 0, 0),
    "alegre": (112, [[48, 52, 55, 60], [43, 47, 50, 55], [45, 48, 52, 57], [41, 45, 48, 53]], [0, 1, 2, 3, 2, 1, 2, -1], .018, .14, 8, .16, .035),
    "suspenso": (70, [[45, 48, 52, 57], [45, 48, 53, 57], [43, 46, 50, 55], [44, 47, 52, 56]], [0, -1, -1, 2, -1, -1, 1, -1], .05, .08, 2.5, .12, 0),
    "energia": (124, [[45, 52, 57, 60], [41, 48, 53, 57], [48, 55, 60, 64], [43, 50, 55, 59]], [0, 2, 1, 2, 3, 2, 1, 2], .016, .13, 9, .24, .05),
}


def chiptune(seconds, out):
    """Sonido de consola de 8 bits: melodía en onda cuadrada, bajo triangular y percusión de ruido."""
    bpm, total = 132, int(seconds * SR)
    bar = 4 * 60 / bpm
    chords = [[48, 52, 55], [43, 47, 50], [45, 48, 52], [41, 45, 48]]
    lead = [0, 1, 2, 1, -1, 2, 1, 0]
    buf = array.array("f", [0.0]) * total
    rnd = random.Random(7)

    def add(start, length, fn):
        first = int(start * SR)
        for i in range(first, min(first + int(length * SR), total)):
            buf[i] += fn((i - first) / SR)

    square = lambda f, t, duty=.5: 1.0 if (t * f) % 1 < duty else -1.0
    for b in range(int(seconds / bar) + 1):
        chord, t0 = chords[b % 4], b * bar
        for k, step in enumerate(lead):
            if step >= 0:
                f = NOTE(chord[step] + (24 if b % 8 >= 4 else 12))
                add(t0 + k * bar / 8, bar / 9, lambda t, f=f: .06 * math.exp(-t * 5) * square(f, t, .25))
        for k in range(8):
            f = NOTE(chord[0] - 12 + (12 if k % 2 else 0))
            add(t0 + k * bar / 8, bar / 9, lambda t, f=f: .16 * (4 * abs((t * f) % 1 - .5) - 1))
        for beat in range(4):
            add(t0 + beat * bar / 4, .06, lambda t, snare=beat % 2: (.09 if snare else .04) * math.exp(-t * 60) * rnd.choice((-1, 1)))
    save(buf, out)


def save(buf, out):
    peak = max(abs(x) for x in buf) or 1
    with wave.open(str(out), "wb") as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(SR)
        w.writeframes(array.array("h", [int(x / peak * 20000) for x in buf]).tobytes())


def march(seconds, out, chip=False):
    """Marcha enérgica original: bombo, redoble de caja y metales."""
    bpm, total = 122, int(seconds * SR)
    beat = 60 / bpm
    bar = 4 * beat
    buf = array.array("f", [0.0]) * total
    rnd = random.Random(11)

    def add(start, length, fn):
        first = int(start * SR)
        for i in range(max(first, 0), min(first + int(length * SR), total)):
            buf[i] += fn((i - first) / SR)

    def brass(midi, start, length, vol):
        f = NOTE(midi)
        if chip:  # onda cuadrada, como consola de 8 bits
            add(start, length, lambda t: vol * .9 * min(max((length - t) / .03, 0), 1) * (1 if (f * t) % 1 < .5 else -1))
            return
        add(start, length, lambda t: vol * min(t / .03, 1) * min(max((length - t) / .06, 0), 1) * sum(
            math.sin(6.2832 * f * h * t + .02 * math.sin(31 * t) * h) / h for h in (1, 2, 3, 4, 5)))

    # progresión y fanfarria (nota, pulsos) por compás
    chords = [[45, 52, 57, 60], [41, 48, 53, 57], [43, 50, 55, 59], [40, 47, 52, 56]]
    tune = [[(69, 1.5), (69, .5), (72, 1), (76, 1)], [(77, 1.5), (76, .5), (72, 1), (69, 1)],
            [(71, 1), (74, 1), (79, 1.5), (77, .5)], [(76, 1), (71, .5), (71, .5), (76, 2)]]
    for b in range(int(seconds / bar) + 1):
        t0, chord = b * bar, chords[b % 4]
        at = 0.0
        for midi, beats in tune[b % 4]:
            brass(midi - 12, t0 + at * beat, beats * beat * .9, .055)
            brass(midi, t0 + at * beat, beats * beat * .9, .03)
            at += beats
        for n in range(4):
            for m in chord[1:]:
                brass(m, t0 + n * beat, beat * .35, .018)
            add(t0 + n * beat, .3, lambda t, v=.34 if n % 2 == 0 else .22: v * math.exp(-t * 14) * math.sin(6.2832 * (50 + 80 * math.exp(-t * 28)) * t))
            f = NOTE(chord[0] - 12 + (7 if n % 2 else 0))
            add(t0 + n * beat, beat * .8, lambda t, f=f: .09 * math.exp(-t * 3) * (math.sin(6.2832 * f * t) + .4 * math.sin(12.5664 * f * t)))
        hits = [0, 1, 1.5, 1.75, 2, 3, 3.25, 3.5, 3.75] if b % 2 else [0, .75, 1, 2, 2.5, 3, 3.5]
        for h in hits:
            add(t0 + h * beat, .12, lambda t: .11 * math.exp(-t * 32) * (rnd.uniform(-1, 1) + .5 * math.sin(6.2832 * 190 * t)))
    for start in (0.0, max(0.0, seconds - 3.4)):  # platillo al empezar y en el remate
        add(start, 2.2, lambda t: .13 * math.exp(-t * 2.2) * rnd.uniform(-1, 1))
    if chip:  # menos resolución y muestreo, para el grano de 8 bits
        for i in range(0, total, 3):
            v = round(buf[i] * 24) / 24
            for j in range(i, min(i + 3, total)):
                buf[j] = v
    save(buf, out)


def generate(mood, seconds, out):
    if mood == "marcha8":
        return march(seconds, out, chip=True)
    if mood == "marcha":
        return march(seconds, out)
    if mood == "8bit":
        return chiptune(seconds, out)
    bpm, chords, pattern, pad, arp, decay, kick, hat = MOODS.get(mood, MOODS["calma"])
    bar, total = 4 * 60 / bpm, int(seconds * SR)
    buf = array.array("f", [0.0]) * total
    rnd = random.Random(7)

    def add(start, length, fn):
        first = int(start * SR)
        for i in range(max(first, 0), min(first + int(length * SR), total)):
            buf[i] += fn((i - first) / SR)

    for b in range(int(seconds / bar) + 1):
        chord, t0 = chords[b % len(chords)], b * bar
        for m in chord:
            f = NOTE(m)
            add(t0 - .4, bar + .8, lambda t, f=f: pad * min(t / .8, 1) * min(max((bar + .8 - t) / .8, 0), 1)
                * (math.sin(6.2832 * f * t) + .5 * math.sin(6.2832 * f * 1.004 * t)))
        for k, step in enumerate(pattern):
            if step < 0:
                continue
            f = NOTE(chord[step] + 12)
            add(t0 + k * bar / 8, 1.0 if decay < 6 else .55, lambda t, f=f: arp * math.exp(-t * decay) * (math.sin(6.2832 * f * t) + .3 * math.sin(12.5664 * f * t)))
        for beat in range(4):
            if kick:
                add(t0 + beat * bar / 4, .22, lambda t: kick * math.exp(-t * 18) * math.sin(6.2832 * (48 + 70 * math.exp(-t * 30)) * t))
            if hat:
                add(t0 + (beat + .5) * bar / 4, .05, lambda t: hat * math.exp(-t * 90) * rnd.uniform(-1, 1))
    save(buf, out)


if __name__ == "__main__":
    generate(sys.argv[1], float(sys.argv[2]), sys.argv[3])
