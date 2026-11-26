#!/usr/bin/env python3
"""Génère les icônes PWA Chrono Route : un chronomètre sur une route."""
from PIL import Image, ImageDraw

FOND = (30, 30, 46, 255)       # #1e1e2e
CARTE = (39, 39, 58, 255)      # #27273a
ACCENT = (91, 91, 214, 255)    # #5b5bd6
CLAIR = (232, 232, 239, 255)   # #e8e8ef
ROUTE = (58, 58, 82, 255)      # #3a3a52
BLANC = (255, 255, 255, 255)


def faire_icone(taille, chemin):
    img = Image.new("RGBA", (taille, taille), FOND)
    d = ImageDraw.Draw(img)

    marge = int(taille * 0.08)
    rayon = int(taille * 0.12)
    d.rounded_rectangle([marge, marge, taille - marge, taille - marge],
                        radius=rayon, fill=CARTE)

    # Route horizontale en bas
    route_y = int(taille * 0.76)
    route_h = int(taille * 0.10)
    d.rectangle([marge, route_y, taille - marge, route_y + route_h], fill=ROUTE)
    tiret_l = int(taille * 0.09)
    tiret_gap = int(taille * 0.06)
    x = marge + int(taille * 0.04)
    while x + tiret_l < taille - marge:
        d.rectangle([x, route_y + route_h // 2 - max(1, int(taille * 0.008)),
                     x + tiret_l, route_y + route_h // 2 + max(1, int(taille * 0.008))],
                    fill=CLAIR)
        x += tiret_l + tiret_gap

    # Chronomètre
    cx, cy = taille // 2, int(taille * 0.44)
    r = int(taille * 0.21)
    ep = int(taille * 0.035)

    # Couronne et bouton
    couronne_w = int(taille * 0.10)
    couronne_h = int(taille * 0.07)
    d.rounded_rectangle([cx - couronne_w // 2, cy - r - int(taille * 0.10),
                         cx + couronne_w // 2, cy - r + int(taille * 0.01)],
                        radius=int(taille * 0.015), fill=ACCENT)
    d.rounded_rectangle([cx + int(r * 0.55), cy - r - int(taille * 0.02),
                         cx + int(r * 0.55) + int(taille * 0.06), cy - r + int(taille * 0.04)],
                        radius=int(taille * 0.012), fill=ACCENT)

    # Cadran
    d.ellipse([cx - r, cy - r, cx + r, cy + r], fill=ACCENT)
    d.ellipse([cx - r + ep, cy - r + ep, cx + r - ep, cy + r - ep], fill=CARTE)

    # Aiguille
    d.line([cx, cy, cx, cy - int(r * 0.68)], fill=BLANC, width=max(2, int(taille * 0.018)))
    d.line([cx, cy, cx + int(r * 0.45), cy], fill=BLANC, width=max(2, int(taille * 0.014)))
    d.ellipse([cx - int(taille * 0.018), cy - int(taille * 0.018),
               cx + int(taille * 0.018), cy + int(taille * 0.018)], fill=BLANC)

    img.save(chemin, "PNG")
    print("OK", chemin, img.size)


faire_icone(512, "webroot/assets/icon-512.png")
faire_icone(192, "webroot/assets/icon-192.png")
