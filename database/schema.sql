-- Skema SQLite untuk KosSemarang.id REST API (Projek Akhir Sistem Terdistribusi)
PRAGMA foreign_keys = ON;

DROP TABLE IF EXISTS idempotency_keys;
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS pemesanan;
DROP TABLE IF EXISTS kos;

CREATE TABLE kos (
    id                    INTEGER PRIMARY KEY AUTOINCREMENT,
    nama                  TEXT    NOT NULL,
    alamat                TEXT    NOT NULL,
    kecamatan             TEXT    NOT NULL,
    tipe                  TEXT    NOT NULL CHECK (tipe IN ('putra','putri','campur')),
    harga_per_bulan       INTEGER NOT NULL CHECK (harga_per_bulan BETWEEN 100000 AND 20000000),
    jumlah_kamar_tersedia INTEGER NOT NULL CHECK (jumlah_kamar_tersedia >= 0),
    fasilitas             TEXT    NOT NULL DEFAULT '[]',          -- JSON array
    status                TEXT    NOT NULL CHECK (status IN ('tersedia','penuh')),
    created_at            TEXT    NOT NULL,
    updated_at            TEXT    NOT NULL,
    UNIQUE (nama, alamat)
);

CREATE TABLE pemesanan (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    kos_id         INTEGER NOT NULL REFERENCES kos(id) ON DELETE RESTRICT,
    nama_pemesan   TEXT    NOT NULL,
    no_hp          TEXT    NOT NULL,
    tanggal_mulai  TEXT    NOT NULL,
    durasi_bulan   INTEGER NOT NULL CHECK (durasi_bulan BETWEEN 1 AND 12),
    total_harga    INTEGER NOT NULL,
    status         TEXT    NOT NULL DEFAULT 'aktif',
    created_at     TEXT    NOT NULL
);

CREATE TABLE audit_log (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    timestamp       TEXT    NOT NULL,
    request_id      TEXT,
    action          TEXT    NOT NULL,                 -- CREATE | UPDATE | DELETE | READ
    resource        TEXT,                             -- kos | pemesanan | audit-log
    resource_id     INTEGER,
    actor           TEXT    NOT NULL,                 -- admin | reader | anonymous
    key_fingerprint TEXT,                             -- 8 hex pertama SHA-256 dari API key
    http_method     TEXT,
    path            TEXT,
    status_code     INTEGER NOT NULL,
    result          TEXT    NOT NULL CHECK (result IN ('SUCCESS','FAILED')),
    summary         TEXT,                             -- JSON ringkasan perubahan / error
    client_ip       TEXT
);

CREATE TABLE idempotency_keys (
    idem_key      TEXT NOT NULL,
    actor         TEXT NOT NULL,
    request_hash  TEXT NOT NULL,
    status_code   INTEGER NOT NULL,
    response_body TEXT NOT NULL,
    created_at    TEXT NOT NULL,
    PRIMARY KEY (idem_key, actor)
);

CREATE INDEX idx_kos_kecamatan   ON kos(kecamatan);
CREATE INDEX idx_pemesanan_kos   ON pemesanan(kos_id);
CREATE INDEX idx_audit_resource  ON audit_log(resource, resource_id);
