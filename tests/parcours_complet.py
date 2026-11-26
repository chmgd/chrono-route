#!/usr/bin/env python3
"""Parcours fonctionnel complet de l'application Chrono Route (test local)."""
import datetime
import http.cookiejar
import json
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = "http://127.0.0.1:8098"
RACINE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
JOURNAL = os.path.join(RACINE, "tests", "mail.log")
cj = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
ok_count = 0


def get(path):
    with opener.open(BASE + path) as r:
        return r.status, r.geturl(), r.read().decode("utf-8")


def post(path, data):
    paires = list(data.items()) if isinstance(data, dict) else data
    body = urllib.parse.urlencode(paires, doseq=True).encode()
    with opener.open(BASE + path, data=body) as r:
        return r.status, r.geturl(), r.read().decode("utf-8")


def post_json(path, obj, headers=None):
    body = json.dumps(obj, ensure_ascii=False).encode("utf-8")
    h = {"Content-Type": "application/json"}
    if headers:
        h.update(headers)
    req = urllib.request.Request(BASE + path, data=body, headers=h, method="POST")
    try:
        with opener.open(req) as r:
            return r.status, json.loads(r.read().decode("utf-8"))
    except urllib.error.HTTPError as e:
        try:
            data = json.loads(e.read().decode("utf-8"))
        except Exception:
            data = {}
        return e.code, data


def csrf_of(html):
    m = re.search(r'name="csrf_token" value="([0-9a-f]{64})"', html)
    assert m, "csrf_token introuvable"
    return m.group(1)


def csrf_js(html):
    m = re.search(r'const CSRF = "([0-9a-f]{64})"', html)
    assert m, "CSRF JavaScript introuvable"
    return m.group(1)


def check(label, cond):
    global ok_count
    if not cond:
        print(f"ECHEC : {label}")
        sys.exit(1)
    ok_count += 1
    print(f"ok  : {label}")


# 0. Journal des mails propre
if os.path.exists(JOURNAL):
    os.remove(JOURNAL)

# 1. Première configuration
st, _, html = get("/setup.php")
check("setup.php accessible au premier lancement", st == 200 and "Première configuration" in html)
tok = csrf_of(html)
st, _, html = post("/setup.php", {
    "csrf_token": tok,
    "prenom": "Christophe", "identifiant": "99999",
    "code": "123456", "code2": "123456",
})
check("setup.php crée l'admin et renvoie vers la connexion", st == 200 and "Se connecter" in html)
check("la connexion demande identifiant et code", "Identifiant (5 chiffres)" in html and "Code personnel (6 chiffres)" in html)

# 2. Connexion admin
st, _, html = get("/login.php")
tok = csrf_of(html)
st, url, html = post("/login.php", {"csrf_token": tok, "identifiant": "99999", "code": "123456"})
check("connexion admin", st == 200 and "Tableau de bord" in html)

# 3. Dépôts
st, _, html = get("/admin/depots.php")
tok = csrf_of(html)
st, _, html = post("/admin/depots.php", {"csrf_token": tok, "action": "ajouter", "nom": "Tours"})
check("création du dépôt de Tours", st == 200 and "Tours" in html)
tok = csrf_of(html)
st, _, html = post("/admin/depots.php", {"csrf_token": tok, "action": "ajouter", "nom": "Blois"})
check("création du dépôt de Blois", st == 200 and "Blois" in html)

# 4. Point automatique du dépôt 1, puis points manuels
st, _, html = get("/admin/points.php?depot=1")
check("point automatique du dépôt créé", st == 200 and "Dépôt Tours" in html)
tok = csrf_of(html)
for nom, typ in [("Terminus Ligne 3", "terminus"), ("Station Total Nord", "station")]:
    st, _, html = post("/admin/points.php", {
        "csrf_token": tok, "action": "ajouter", "depot_id": "1",
        "nom": nom, "type": typ, "adresse": "", "lat": "", "lng": "",
    })
    tok = csrf_of(html)
check("création des points du dépôt", st == 200 and "Terminus Ligne 3" in html and "Station Total Nord" in html)

# 5. Trajets du dépôt 1
st, _, html = get("/admin/trajets.php?depot=1")
tok = csrf_of(html)
st, _, html = post("/admin/trajets.php", {
    "csrf_token": tok, "action": "ajouter", "depot_id": "1",
    "point_depart_id": "3", "point_arrivee_id": "1",
    "libelle": "Terminus Ligne 3 vers dépôt",
})
tok = csrf_of(html)
st, _, html = post("/admin/trajets.php", {
    "csrf_token": tok, "action": "ajouter", "depot_id": "1",
    "point_depart_id": "1", "point_arrivee_id": "3",
    "libelle": "Dépôt vers Terminus Ligne 3",
})
check("création des deux trajets", st == 200 and "Terminus Ligne 3 vers dépôt" in html
      and "Dépôt vers Terminus Ligne 3" in html)

# 6. Conducteur
st, _, html = get("/admin/conducteurs.php")
tok = csrf_of(html)
st, _, html = post("/admin/conducteurs.php", [
    ("csrf_token", tok), ("action", "ajouter"), ("prenom", "Jean"),
    ("identifiant", "12345"), ("code", "654321"),
    ("depot_ids[]", "1"), ("depot_ids[]", "2"),
])
check("création du conducteur Jean sur deux dépôts",
      st == 200 and "Jean" in html and "12345" in html and "Tours" in html and "Blois" in html)

# 7. Destinataire
st, _, html = get("/admin/destinataires.php?depot=1")
tok = csrf_of(html)
st, _, html = post("/admin/destinataires.php", {
    "csrf_token": tok, "action": "ajouter", "depot_id": "1",
    "nom": "Responsable de dépôt", "email": "responsable@example.org",
})
check("création du destinataire", st == 200 and "responsable@example.org" in html)

# 8. Trajet du dépôt 2 (pour le contrôle de cloisonnement)
st, _, html = get("/admin/points.php?depot=2")
check("point automatique du dépôt de Blois créé", st == 200 and "Dépôt Blois" in html)
tok = csrf_of(html)
st, _, html = post("/admin/points.php", {
    "csrf_token": tok, "action": "ajouter", "depot_id": "2",
    "nom": "Terminus Blois", "type": "terminus", "adresse": "", "lat": "", "lng": "",
})
tok = csrf_of(html)
st, _, html = get("/admin/trajets.php?depot=2")
tok = csrf_of(html)
st, _, html = post("/admin/trajets.php", {
    "csrf_token": tok, "action": "ajouter", "depot_id": "2",
    "point_depart_id": "5", "point_arrivee_id": "2", "libelle": "Terminus Blois vers dépôt",
})
check("trajet du dépôt de Blois créé", st == 200 and "Terminus Blois vers dépôt" in html)

# 8b. Troisième dépôt, hors des affectations du conducteur
st, _, html = get("/admin/depots.php")
tok = csrf_of(html)
st, _, html = post("/admin/depots.php", {"csrf_token": tok, "action": "ajouter", "nom": "Amboise"})
check("création du dépôt d'Amboise", st == 200 and "Amboise" in html)
st, _, html = get("/admin/points.php?depot=3")
check("point automatique d'Amboise créé", st == 200 and "Dépôt Amboise" in html)
tok = csrf_of(html)
st, _, html = post("/admin/points.php", {
    "csrf_token": tok, "action": "ajouter", "depot_id": "3",
    "nom": "Terminus Amboise", "type": "terminus", "adresse": "", "lat": "", "lng": "",
})
tok = csrf_of(html)
st, _, html = get("/admin/trajets.php?depot=3")
tok = csrf_of(html)
st, _, html = post("/admin/trajets.php", {
    "csrf_token": tok, "action": "ajouter", "depot_id": "3",
    "point_depart_id": "7", "point_arrivee_id": "6", "libelle": "Terminus Amboise vers dépôt",
})
check("trajet d'Amboise créé", st == 200 and "Terminus Amboise vers dépôt" in html)

# 9. Déconnexion et connexion conducteur
st, _, html = get("/deconnexion.php")
check("déconnexion admin", st == 200 and "Se connecter" in html)
st, _, html = get("/login.php")
tok = csrf_of(html)
st, _, html = post("/login.php", {"csrf_token": tok, "identifiant": "12345", "code": "000000"})
check("code erroné refusé", st == 200 and "incorrect" in html and "Bonjour Jean" not in html)

st, _, html = get("/login.php")
tok = csrf_of(html)
st, _, html = post("/login.php", {"csrf_token": tok, "identifiant": "12345", "code": "654321"})
check("connexion conducteur et trajets de ses deux dépôts", st == 200 and "Bonjour Jean" in html
      and "Terminus Ligne 3 vers dépôt" in html and "Terminus Blois vers dépôt" in html
      and "Terminus Amboise vers dépôt" not in html)
check("recherche de trajets disponible", 'id="search"' in html and 'data-recherche=' in html)
tok = csrf_js(html)

# 10. Enregistrement d'un trajet
maintenant = datetime.datetime.now(datetime.timezone.utc)
debut = (maintenant - datetime.timedelta(hours=1)).strftime("%Y-%m-%dT%H:%M:%SZ")
fin = (maintenant - datetime.timedelta(minutes=30)).strftime("%Y-%m-%dT%H:%M:%SZ")
uuid = "123e4567-e89b-42d3-a456-426614174000"
trajet = {
    "client_uuid": uuid, "route_id": 1,
    "started_at": debut, "ended_at": fin,
    "start_lat": 47.3941, "start_lng": 0.6848,
    "end_lat": 47.3900, "end_lng": 0.6900,
    "commentaire": "Trafic dense",
}
st, data = post_json("/api/trajet.php", trajet, {"X-CSRF-Token": tok})
check("API trajet : enregistrement", st == 200 and data.get("ok") is True)
check("API trajet : mail envoyé", data.get("mail_status") == "envoye")

# 11. Journal des mails
check("journal des mails écrit", os.path.exists(JOURNAL))
with open(JOURNAL, "r", encoding="utf-8") as f:
    journal = f.read()
check("mail au bon destinataire", "responsable@example.org" in journal)
check("mail avec conducteur, trajet et durée", "Jean" in journal and "Terminus Ligne 3 vers dépôt" in journal
      and "30 min" in journal)
check("mail avec le commentaire", "Trafic dense" in journal)

# 12. Idempotence
st, data2 = post_json("/api/trajet.php", trajet, {"X-CSRF-Token": tok})
check("API trajet : renvoi idempotent", st == 200 and data2.get("ok") is True and data2.get("id") == data.get("id"))
with open(JOURNAL, "r", encoding="utf-8") as f:
    journal = f.read()
check("pas de second mail après renvoi", journal.count("Compte rendu de trajet") == 1)

# 13. Mes trajets
st, _, html = get("/mes-trajets.php")
check("mes trajets : le trajet apparaît une seule fois",
      st == 200 and html.count("Terminus Ligne 3 vers dépôt") == 1)
check("mes trajets : durée et statut", "30 min" in html and "Envoyé" in html)

# 14. Cloisonnement entre dépôts
trajet_autre = dict(trajet)
trajet_autre["client_uuid"] = "223e4567-e89b-42d3-a456-426614174000"
trajet_autre["route_id"] = 4
st, data3 = post_json("/api/trajet.php", trajet_autre, {"X-CSRF-Token": tok})
check("API trajet : trajet d'un autre dépôt refusé", st == 200 and data3.get("ok") is False)

# 15. CSRF
st, data4 = post_json("/api/trajet.php", trajet_autre)
check("API trajet : jeton CSRF exigé", st == 403 and data4.get("ok") is False)

# 16. Un conducteur ne va pas dans l'administration
st, url, html = get("/admin/index.php")
check("conducteur renvoyé hors de l'administration", st == 200 and "Tableau de bord" not in html
      and "Bonjour Jean" in html)

# 17. Méthode non autorisée
try:
    with opener.open(BASE + "/api/trajet.php") as r:
        code = r.status
except urllib.error.HTTPError as e:
    code = e.code
check("API trajet : GET refusé", code == 405)

# 18. Retour admin et statistiques
st, _, html = get("/deconnexion.php")
st, _, html = get("/login.php")
tok = csrf_of(html)
st, _, html = post("/login.php", {"csrf_token": tok, "identifiant": "99999", "code": "123456"})
check("reconnexion admin", st == 200 and "Tableau de bord" in html)

st, _, html = get("/admin/index.php")
check("tableau de bord : trajet récent", "Jean" in html and "30 min" in html and "Envoyé" in html)

st, _, html = get("/admin/statistiques.php")
check("statistiques : global", st == 200 and "Trajets" in html and "30 min" in html)
check("statistiques : par trajet", "Terminus Ligne 3 vers dépôt" in html)
check("statistiques : par conducteur", "Jean" in html)

# 19. L'admin peut consulter l'écran conducteur
st, _, html = get("/mes-trajets.php")
check("admin peut consulter ses trajets", st == 200 and "Mes trajets" in html)

# 20. Changement du code admin
st, _, html = get("/admin/mon-compte.php")
tok = csrf_of(html)
check("page mon compte accessible", st == 200 and "Changer mon code" in html)
st, _, html = post("/admin/mon-compte.php", {
    "csrf_token": tok, "code_actuel": "123456",
    "code_nouveau": "123457", "code_confirme": "123457",
})
check("code admin changé", st == 200 and "Code modifié" in html)
st, _, html = get("/deconnexion.php")
st, _, html = get("/login.php")
tok = csrf_of(html)
st, _, html = post("/login.php", {"csrf_token": tok, "identifiant": "99999", "code": "123457"})
check("connexion avec le nouveau code", st == 200 and "Tableau de bord" in html)

# 21. Un admin peut aussi être conducteur
st, _, html = get("/admin/mon-compte.php")
check("admin mon compte : choix des dépôts", st == 200 and "Dépôts pour le chrono" in html)
tok = csrf_of(html)
st, _, html = post("/admin/mon-compte.php", [
    ("csrf_token", tok), ("action", "depot"),
    ("depot_ids[]", "1"), ("depot_ids[]", "3"),
])
check("admin rattaché à plusieurs dépôts", st == 200 and "Dépôts enregistrés" in html)
st, _, html = get("/index.php")
check("admin peut ouvrir l'écran conducteur", st == 200 and "Bonjour Christophe" in html
      and "Terminus Ligne 3 vers dépôt" in html and "Terminus Amboise vers dépôt" in html
      and "Administration" in html)

print(f"\n{ok_count} vérifications réussies.")
