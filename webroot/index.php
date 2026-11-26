<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/chrono.php';

if (!site_ouvert()) {
    http_response_code(503);
    exit('Le service est temporairement fermé.');
}

$user = exiger_utilisateur_chrono();
$trajets = trajets_pour_utilisateur($user);
$mes_depots = depots_pour_utilisateur((int)$user['id']);
$noms_depots = array_map(function ($d) { return $d['nom']; }, $mes_depots);
$depots_label = empty($noms_depots) ? 'Aucun dépôt rattaché' : implode(', ', $noms_depots);

$trajets_js = [];
foreach ($trajets as $t) {
    $trajets_js[(int)$t['id']] = [
        'id' => (int)$t['id'],
        'libelle' => $t['libelle'],
        'depot' => $t['depot_nom'],
        'depart' => $t['depart_nom'],
        'arrivee' => $t['arrivee_nom'],
    ];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Chrono Route</title>
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="assets/icon-192.png">
<meta name="theme-color" content="#1e1e2e">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header>
  <div class="brand">Chrono Route</div>
  <div class="header-actions">
    <?php if ($user['role'] === 'admin'): ?><a class="logout" href="admin/index.php">Administration</a><?php endif; ?>
    <a class="logout" href="mes-trajets.php">Mes trajets</a>
    <a class="logout" href="mon-code.php">Mon code</a>
    <a class="logout" href="deconnexion.php">Déconnexion</a>
  </div>
</header>

<main class="home">
  <h1>Bonjour <?= h($user['prenom']) ?></h1>
  <p class="sub"><?= h($depots_label) ?></p>

  <p class="notice"><strong>Utilisation à l'arrêt uniquement.</strong> Ne manipulez jamais l'application en conduisant.</p>

  <div id="flash"></div>

  <section id="active-box" class="chrono-box" hidden>
    <div class="label">Trajet en cours</div>
    <p class="chrono-since" style="color:#fcd34d;">Ne manipulez pas l'écran en conduisant. Terminez le trajet une fois stationné.</p>
    <div class="trajet" id="active-trajet"></div>
    <div class="path" id="active-path"></div>
    <div class="chrono-time" id="chrono-time">00:00</div>
    <div class="chrono-since" id="chrono-since"></div>
    <label style="text-align:left;margin-top:12px;">Commentaire (facultatif)
      <textarea id="commentaire" maxlength="2000" placeholder="Trafic, déviation, incident..."></textarea>
    </label>
    <div id="geo-status" class="chrono-since"></div>
    <div class="chrono-actions">
      <button id="btn-arrivee" class="btn red" type="button">Arrivée</button>
      <button id="btn-annuler" class="btn ghost" type="button">Annuler</button>
    </div>
  </section>

  <section id="pending-box" class="pending-box" hidden>
    <strong id="pending-titre"></strong>
    <ul id="pending-liste"></ul>
    <button id="btn-envoyer" class="btn small primary" type="button">Envoyer maintenant</button>
  </section>

  <h2 class="section-title">Trajets disponibles</h2>

  <?php if (empty($trajets)): ?>
    <div class="empty">
      Aucun trajet actif pour votre dépôt.<br>
      Demandez à l'administrateur de configurer les points et les trajets.
    </div>
  <?php else: ?>
    <input class="search" id="search" type="search" placeholder="Rechercher un terminus…" autocomplete="off">
    <p class="muted" id="aucun" hidden style="margin:10px 0;">Aucun trajet ne correspond.</p>
    <ul class="route-list">
      <?php foreach ($trajets as $t): ?>
      <li class="route-item" data-recherche="<?= h($t['libelle'] . ' ' . $t['depart_nom'] . ' ' . $t['arrivee_nom'] . ' ' . $t['depot_nom']) ?>">
        <div class="route-main">
          <div class="route-name"><?= h($t['libelle']) ?> <span class="badge neutral"><?= h($t['depot_nom']) ?></span></div>
          <div class="route-path"><?= h($t['depart_nom']) ?> vers <?= h($t['arrivee_nom']) ?></div>
        </div>
        <button class="btn green small btn-demarrer" type="button" data-route-id="<?= (int)$t['id'] ?>">Démarrer</button>
      </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <p class="footnote">
    Le chrono enregistre l'heure de départ et d'arrivée, et la position aux deux extrémités si vous l'autorisez.
    Sans réseau, le trajet est gardé sur le téléphone et envoyé dès le retour de la connexion.
  </p>
</main>

<script>
const ROUTES = <?= json_encode($trajets_js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const CSRF = <?= json_encode(csrf_token()) ?>;
const API = 'api/trajet.php';
const CLE_ACTIVE = 'chrono_active';
const CLE_FILE = 'chrono_file';

const flashEl = document.getElementById('flash');
const activeBox = document.getElementById('active-box');
const pendingBox = document.getElementById('pending-box');
const chronoEl = document.getElementById('chrono-time');
const sinceEl = document.getElementById('chrono-since');
const geoStatus = document.getElementById('geo-status');
const commentaireEl = document.getElementById('commentaire');
let timer = null;
let envoiEnCours = false;

function lire(cle, defaut) {
  try {
    const v = localStorage.getItem(cle);
    return v ? JSON.parse(v) : defaut;
  } catch (e) {
    return defaut;
  }
}
function ecrire(cle, valeur) {
  localStorage.setItem(cle, JSON.stringify(valeur));
}
function uuid() {
  if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
    const r = Math.random() * 16 | 0;
    const v = c === 'x' ? r : (r & 0x3 | 0x8);
    return v.toString(16);
  });
}
function flash(message, type) {
  flashEl.innerHTML = '';
  if (!message) return;
  const p = document.createElement('p');
  p.className = type === 'err' ? 'err' : (type === 'notice' ? 'notice' : 'ok');
  p.textContent = message;
  flashEl.appendChild(p);
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
function heureCourte(iso) {
  const d = new Date(iso);
  return d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
}
function dureeHorloge(ms) {
  let s = Math.max(0, Math.floor(ms / 1000));
  const h = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  const sec = s % 60;
  const deux = (n) => String(n).padStart(2, '0');
  return h > 0 ? h + ':' + deux(m) + ':' + deux(sec) : deux(m) + ':' + deux(sec);
}

function position() {
  return new Promise(function (resolve) {
    if (!navigator.geolocation) return resolve(null);
    navigator.geolocation.getCurrentPosition(
      (p) => resolve({ lat: p.coords.latitude, lng: p.coords.longitude }),
      () => resolve(null),
      { enableHighAccuracy: true, timeout: 8000, maximumAge: 30000 }
    );
  });
}

function afficherActif() {
  const a = lire(CLE_ACTIVE, null);
  if (!a) {
    activeBox.hidden = true;
    if (timer) { clearInterval(timer); timer = null; }
    document.querySelectorAll('.btn-demarrer').forEach(function (b) { b.disabled = false; });
    return;
  }
  document.querySelectorAll('.btn-demarrer').forEach(function (b) { b.disabled = true; });
  const r = ROUTES[a.route_id];
  document.getElementById('active-trajet').textContent = r ? r.libelle : 'Trajet';
  document.getElementById('active-path').textContent = r ? (r.depot + ' · ' + r.depart + ' vers ' + r.arrivee) : '';
  if (document.activeElement !== commentaireEl) {
    commentaireEl.value = a.commentaire || '';
  }
  activeBox.hidden = false;

  const maj = function () {
    chronoEl.textContent = dureeHorloge(Date.now() - new Date(a.started_at).getTime());
    sinceEl.textContent = 'Départ à ' + heureCourte(a.started_at);
  };
  maj();
  if (timer) clearInterval(timer);
  timer = setInterval(maj, 1000);
}

function afficherFile() {
  const file = lire(CLE_FILE, []);
  if (!file.length) {
    pendingBox.hidden = true;
    return;
  }
  pendingBox.hidden = false;
  document.getElementById('pending-titre').textContent =
    file.length + ' trajet' + (file.length > 1 ? 's' : '') + ' en attente d\'envoi';
  const ul = document.getElementById('pending-liste');
  ul.innerHTML = '';
  file.forEach(function (t, index) {
    const r = ROUTES[t.route_id];
    const li = document.createElement('li');
    const texte = document.createElement('span');
    texte.textContent = (r ? r.libelle : 'Trajet') + ' - départ ' + heureCourte(t.started_at)
      + (t.derniere_erreur ? ' (' + t.derniere_erreur + ')' : '');
    const bouton = document.createElement('button');
    bouton.type = 'button';
    bouton.className = 'btn small ghost';
    bouton.textContent = 'Retirer';
    bouton.style.marginLeft = '8px';
    bouton.addEventListener('click', function () { retirerDeLaFile(index); });
    li.appendChild(texte);
    li.appendChild(bouton);
    ul.appendChild(li);
  });
}

function retirerDeLaFile(index) {
  if (!confirm('Retirer ce trajet de la file d\'attente ? Il ne sera pas enregistré.')) return;
  const file = lire(CLE_FILE, []);
  file.splice(index, 1);
  ecrire(CLE_FILE, file);
  afficherFile();
}

function demarrer(routeId) {
  if (!confirm('Utilisation à l\'arrêt uniquement. Confirmez-vous être stationné, jamais en conduisant ?')) return;
  const a = lire(CLE_ACTIVE, null);
  if (a) {
    flash('Un trajet est déjà en cours. Terminez-le ou annulez-le avant d\'en démarrer un autre.', 'err');
    return;
  }
  const actif = {
    uuid: uuid(),
    route_id: routeId,
    started_at: new Date().toISOString(),
    start_lat: null,
    start_lng: null,
    commentaire: ''
  };
  ecrire(CLE_ACTIVE, actif);
  flash('');
  afficherActif();
  geoStatus.textContent = '';
  position().then(function (p) {
    const courant = lire(CLE_ACTIVE, null);
    if (courant && courant.uuid === actif.uuid && p) {
      courant.start_lat = p.lat;
      courant.start_lng = p.lng;
      ecrire(CLE_ACTIVE, courant);
      geoStatus.textContent = 'Position de départ enregistrée.';
    } else if (courant && courant.uuid === actif.uuid) {
      geoStatus.textContent = 'Position de départ indisponible.';
    }
  });
}

async function arriver() {
  if (!confirm('Utilisation à l\'arrêt uniquement. Confirmez-vous être stationné, jamais en conduisant ?')) return;
  const a = lire(CLE_ACTIVE, null);
  if (!a) return;
  const btn = document.getElementById('btn-arrivee');
  btn.disabled = true;
  btn.textContent = 'Arrivée...';
  const p = await position();
  const fin = new Date().toISOString();
  const trajet = {
    client_uuid: a.uuid,
    route_id: a.route_id,
    started_at: a.started_at,
    ended_at: fin,
    start_lat: a.start_lat,
    start_lng: a.start_lng,
    end_lat: p ? p.lat : null,
    end_lng: p ? p.lng : null,
    commentaire: (commentaireEl.value || '').trim()
  };
  const file = lire(CLE_FILE, []);
  file.push(trajet);
  ecrire(CLE_FILE, file);
  localStorage.removeItem(CLE_ACTIVE);
  btn.disabled = false;
  btn.textContent = 'Arrivée';
  afficherActif();
  afficherFile();
  flash('Trajet terminé. Envoi du compte rendu...');
  await envoyerFile(false);
}

function annuler() {
  if (!confirm('Annuler ce trajet sans l\'enregistrer ?')) return;
  localStorage.removeItem(CLE_ACTIVE);
  afficherActif();
  flash('Trajet annulé.', 'notice');
}

async function envoyerFile(manuel) {
  if (envoiEnCours) return;
  const file = lire(CLE_FILE, []);
  if (!file.length) {
    if (manuel) flash('Aucun trajet en attente.', 'notice');
    return;
  }
  envoiEnCours = true;
  const btn = document.getElementById('btn-envoyer');
  if (btn) btn.disabled = true;
  let envoyes = 0;
  let dernierStatut = '';
  let reste = [];
  let sessionExpiree = false;
  let derniereErreur = '';

  for (const t of file) {
    try {
      const reponse = await fetch(API, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
        body: JSON.stringify(t)
      });
      if (reponse.status === 401 || reponse.status === 403) {
        sessionExpiree = true;
        reste.push(t);
        continue;
      }
      const data = await reponse.json().catch(function () { return {}; });
      if (reponse.ok && data.ok) {
        envoyes++;
        dernierStatut = data.mail_status || '';
      } else if (reponse.ok && data.erreur) {
        t.derniere_erreur = data.erreur;
        derniereErreur = data.erreur;
        reste.push(t);
      } else {
        reste.push(t);
      }
    } catch (e) {
      reste.push(t);
    }
  }

  ecrire(CLE_FILE, reste);
  envoiEnCours = false;
  if (btn) btn.disabled = false;
  afficherFile();

  if (sessionExpiree) {
    flash('Session expirée : reconnectez-vous pour envoyer les trajets en attente.', 'err');
    return;
  }
  if (envoyes > 0) {
    if (dernierStatut === 'envoye') {
      flash(envoyes + ' trajet' + (envoyes > 1 ? 's' : '') + ' enregistré' + (envoyes > 1 ? 's' : '') + ' et compte rendu envoyé.');
    } else if (dernierStatut === 'sans_destinataire') {
      flash(envoyes + ' trajet' + (envoyes > 1 ? 's' : '') + ' enregistré' + (envoyes > 1 ? 's' : '') + '. Aucun destinataire configuré pour ce dépôt.', 'err');
    } else if (dernierStatut === 'echec') {
      flash(envoyes + ' trajet' + (envoyes > 1 ? 's' : '') + ' enregistré' + (envoyes > 1 ? 's' : '') + ', mais l\'email n\'a pas pu être envoyé.', 'err');
    } else {
      flash(envoyes + ' trajet' + (envoyes > 1 ? 's' : '') + ' envoyé' + (envoyes > 1 ? 's' : '') + '.');
    }
  } else if (derniereErreur) {
    flash('Trajet non enregistré : ' + derniereErreur, 'err');
  } else if (reste.length > 0) {
    flash('Pas de réseau : ' + reste.length + ' trajet' + (reste.length > 1 ? 's' : '') + ' gardé' + (reste.length > 1 ? 's' : '') + ' sur le téléphone. Envoi automatique dès le retour du réseau.', 'notice');
  }
}

document.querySelectorAll('.btn-demarrer').forEach(function (b) {
  b.addEventListener('click', function () { demarrer(Number(b.dataset.routeId)); });
});
document.getElementById('btn-arrivee').addEventListener('click', arriver);
document.getElementById('btn-annuler').addEventListener('click', annuler);
document.getElementById('btn-envoyer').addEventListener('click', function () { envoyerFile(true); });
commentaireEl.addEventListener('input', function () {
  const a = lire(CLE_ACTIVE, null);
  if (a) {
    a.commentaire = commentaireEl.value;
    ecrire(CLE_ACTIVE, a);
  }
});
window.addEventListener('online', function () { envoyerFile(false); });

const recherche = document.getElementById('search');
if (recherche) {
  const items = Array.from(document.querySelectorAll('.route-item'));
  const aucun = document.getElementById('aucun');
  const normaliser = function (s) {
    return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  };
  recherche.addEventListener('input', function () {
    const q = normaliser(recherche.value.trim());
    let visibles = 0;
    items.forEach(function (li) {
      const ok = q === '' || normaliser(li.dataset.recherche || '').includes(q);
      li.style.display = ok ? '' : 'none';
      if (ok) visibles++;
    });
    if (aucun) aucun.hidden = visibles > 0;
  });
}

afficherActif();
afficherFile();
envoyerFile(false);
</script>
</body>
</html>
