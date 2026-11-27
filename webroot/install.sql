-- ============================================================
-- PWA "Chrono Route" - Structure MySQL
-- À exécuter dans phpMyAdmin (o2switch)
-- ============================================================

-- Utilisateurs : identifiant Keolis à 5 chiffres et code personnel à 6 chiffres.
-- Les comptes sont créés par l'administrateur, jamais par le conducteur.
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  identifiant CHAR(5) NOT NULL UNIQUE,
  code_hash VARCHAR(255) NOT NULL,
  prenom VARCHAR(100) NOT NULL,
  role ENUM('admin','conducteur','responsable') NOT NULL DEFAULT 'conducteur',
  depot_id INT DEFAULT NULL, -- ancienne affectation unique, remplacée par user_depots
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_role (role, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sessions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash VARCHAR(64) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  identifiant VARCHAR(5) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ip (ip, success, attempted_at),
  KEY idx_identifiant (identifiant, success, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  cle VARCHAR(50) PRIMARY KEY,
  valeur VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Dépôts
CREATE TABLE IF NOT EXISTS depots (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(150) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Affectation multiple d'un utilisateur à des dépôts
CREATE TABLE IF NOT EXISTS user_depots (
  user_id INT NOT NULL,
  depot_id INT NOT NULL,
  PRIMARY KEY (user_id, depot_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (depot_id) REFERENCES depots(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Points : dépôt, terminus, station, autre
CREATE TABLE IF NOT EXISTS points (
  id INT AUTO_INCREMENT PRIMARY KEY,
  depot_id INT NOT NULL,
  nom VARCHAR(150) NOT NULL,
  type ENUM('depot','terminus','station','autre') NOT NULL DEFAULT 'autre',
  adresse VARCHAR(255) DEFAULT NULL,
  lat DECIMAL(10,7) DEFAULT NULL,
  lng DECIMAL(10,7) DEFAULT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (depot_id) REFERENCES depots(id) ON DELETE CASCADE,
  KEY idx_depot (depot_id, actif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Trajets : point de départ vers point d'arrivée, dans un dépôt
CREATE TABLE IF NOT EXISTS routes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  depot_id INT NOT NULL,
  libelle VARCHAR(160) NOT NULL,
  point_depart_id INT NOT NULL,
  point_arrivee_id INT NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (depot_id) REFERENCES depots(id) ON DELETE CASCADE,
  FOREIGN KEY (point_depart_id) REFERENCES points(id) ON DELETE CASCADE,
  FOREIGN KEY (point_arrivee_id) REFERENCES points(id) ON DELETE CASCADE,
  KEY idx_depot (depot_id, actif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Destinataires des comptes rendus, par dépôt
CREATE TABLE IF NOT EXISTS recipients (
  id INT AUTO_INCREMENT PRIMARY KEY,
  depot_id INT NOT NULL,
  nom VARCHAR(150) NOT NULL,
  email VARCHAR(255) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (depot_id) REFERENCES depots(id) ON DELETE CASCADE,
  KEY idx_depot (depot_id, actif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Trajets mesurés
CREATE TABLE IF NOT EXISTS trips (
  id INT AUTO_INCREMENT PRIMARY KEY,
  client_uuid CHAR(36) NOT NULL UNIQUE,
  user_id INT NOT NULL,
  route_id INT NOT NULL,
  started_at DATETIME NOT NULL,
  ended_at DATETIME NOT NULL,
  duration_s INT UNSIGNED NOT NULL,
  start_lat DECIMAL(10,7) DEFAULT NULL,
  start_lng DECIMAL(10,7) DEFAULT NULL,
  end_lat DECIMAL(10,7) DEFAULT NULL,
  end_lng DECIMAL(10,7) DEFAULT NULL,
  commentaire TEXT DEFAULT NULL,
  mail_status ENUM('envoye','echec','sans_destinataire') DEFAULT NULL,
  mail_sent_at DATETIME DEFAULT NULL,
  deleted_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
  KEY idx_user_date (user_id, started_at),
  KEY idx_route_date (route_id, started_at),
  KEY idx_date (started_at),
  KEY idx_deleted (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO settings (cle, valeur) VALUES ('site_ouvert', '1')
  ON DUPLICATE KEY UPDATE cle = cle;
