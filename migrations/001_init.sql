-- The cockpit's first schema. MySQL 8 and MariaDB 10.6+ both run it: JSON is
-- kept in LONGTEXT (MariaDB's JSON is an alias of it), and no TEXT column
-- has a default.

CREATE TABLE projects (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(64) NOT NULL,
  name VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  repo VARCHAR(255) NOT NULL,
  ticket_prefix VARCHAR(32) NOT NULL,
  next_number INT UNSIGNED NOT NULL,
  facts LONGTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY projects_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A seat is one party that talks to the cockpit: a person's desktop app (a
-- manager) or an agent working in a project. Its token is kept as a sha256.
CREATE TABLE seats (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NULL,
  name VARCHAR(100) NOT NULL,
  role VARCHAR(16) NOT NULL,
  host VARCHAR(40) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  last_seen_at DATETIME NULL,
  revoked_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY seats_token (token_hash),
  UNIQUE KEY seats_name (name),
  KEY seats_project (project_id),
  CONSTRAINT seats_project_fk FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tickets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NOT NULL,
  number INT UNSIGNED NOT NULL,
  ticket_key VARCHAR(64) NOT NULL,
  title VARCHAR(255) NOT NULL,
  status VARCHAR(16) NOT NULL,
  type VARCHAR(32) NOT NULL,
  priority SMALLINT NOT NULL,
  body MEDIUMTEXT NOT NULL,
  extra LONGTEXT NOT NULL,
  assignee_seat_id INT UNSIGNED NULL,
  claimed_at DATETIME NULL,
  created_by_seat_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY tickets_key (project_id, ticket_key),
  KEY tickets_queue (project_id, status, priority, number),
  KEY tickets_assignee (assignee_seat_id),
  CONSTRAINT tickets_project_fk FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE,
  CONSTRAINT tickets_assignee_fk FOREIGN KEY (assignee_seat_id) REFERENCES seats (id) ON DELETE SET NULL,
  CONSTRAINT tickets_creator_fk FOREIGN KEY (created_by_seat_id) REFERENCES seats (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What happened to a ticket: a move, a comment, a claim, an edit. Never
-- rewritten.
CREATE TABLE ticket_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id INT UNSIGNED NOT NULL,
  seat_id INT UNSIGNED NULL,
  actor VARCHAR(100) NOT NULL,
  kind VARCHAR(16) NOT NULL,
  from_status VARCHAR(16) NULL,
  to_status VARCHAR(16) NULL,
  body TEXT NOT NULL,
  at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ticket_log_ticket (ticket_id, id),
  CONSTRAINT ticket_log_ticket_fk FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE,
  CONSTRAINT ticket_log_seat_fk FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Run events as droost relays them (droost.run-event/1), once each by
-- event_id within a project.
CREATE TABLE events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NOT NULL,
  seat_id INT UNSIGNED NULL,
  event_id VARCHAR(64) NOT NULL,
  seq BIGINT UNSIGNED NOT NULL,
  run_id VARCHAR(100) NOT NULL,
  work_item_id VARCHAR(64) NULL,
  type VARCHAR(64) NOT NULL,
  at VARCHAR(40) NOT NULL,
  payload LONGTEXT NOT NULL,
  received_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY events_event (project_id, event_id),
  KEY events_run (project_id, run_id, id),
  KEY events_item (project_id, work_item_id, id),
  CONSTRAINT events_project_fk FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE,
  CONSTRAINT events_seat_fk FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A run as its events describe it. Derived: every column can be rebuilt
-- from the events table.
CREATE TABLE runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NOT NULL,
  run_id VARCHAR(100) NOT NULL,
  kind VARCHAR(16) NOT NULL,
  ticket_key VARCHAR(64) NULL,
  seat_id INT UNSIGNED NULL,
  status VARCHAR(16) NOT NULL,
  phase VARCHAR(64) NOT NULL,
  attempts INT UNSIGNED NOT NULL,
  failing LONGTEXT NOT NULL,
  levers LONGTEXT NOT NULL,
  outcome LONGTEXT NOT NULL,
  started_at VARCHAR(40) NOT NULL,
  ended_at VARCHAR(40) NULL,
  last_event_at VARCHAR(40) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY runs_run (project_id, run_id),
  KEY runs_status (project_id, status),
  KEY runs_ticket (project_id, ticket_key),
  CONSTRAINT runs_project_fk FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE,
  CONSTRAINT runs_seat_fk FOREIGN KEY (seat_id) REFERENCES seats (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What an agent asked its human, and the answer. The answer goes back to
-- the project through GET /answers, and delivered_at says it arrived.
CREATE TABLE questions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NOT NULL,
  run_id VARCHAR(100) NOT NULL,
  kind VARCHAR(16) NOT NULL,
  question_ref VARCHAR(190) NOT NULL,
  question TEXT NOT NULL,
  options LONGTEXT NOT NULL,
  recommended INT NULL,
  status VARCHAR(16) NOT NULL,
  answer TEXT NULL,
  answered_by VARCHAR(100) NULL,
  answered_via VARCHAR(16) NULL,
  asked_at VARCHAR(40) NOT NULL,
  answered_at DATETIME NULL,
  delivered_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY questions_ref (project_id, run_id, question_ref),
  KEY questions_status (project_id, status),
  CONSTRAINT questions_project_fk FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What the seats know, shared: a fact, a decision, a runbook, a note. For
-- one project or, with no project, for all of them.
CREATE TABLE knowledge (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NULL,
  kind VARCHAR(16) NOT NULL,
  title VARCHAR(255) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  tags VARCHAR(255) NOT NULL,
  author VARCHAR(100) NOT NULL,
  superseded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY knowledge_project (project_id, kind),
  FULLTEXT KEY knowledge_text (title, body, tags),
  CONSTRAINT knowledge_project_fk FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A project's own documents as it last sent them: AGENTS.md, its droost
-- wiki, its lever file.
CREATE TABLE documents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NOT NULL,
  path VARCHAR(255) NOT NULL,
  sha CHAR(64) NOT NULL,
  bytes INT UNSIGNED NOT NULL,
  body MEDIUMTEXT NOT NULL,
  synced_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY documents_path (project_id, path),
  FULLTEXT KEY documents_text (path, body),
  CONSTRAINT documents_project_fk FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
