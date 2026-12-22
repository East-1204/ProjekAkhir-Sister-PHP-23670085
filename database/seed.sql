-- Seed data awal (data contoh, bukan data produksi)
INSERT INTO kos (nama, alamat, kecamatan, tipe, harga_per_bulan, jumlah_kamar_tersedia, fasilitas, status, created_at, updated_at) VALUES
('Kos Melati Tembalang',   'Jl. Banjarsari Barat No. 12',   'Tembalang',       'putri',  850000, 5, '["WiFi","AC","Kamar mandi dalam"]',          'tersedia', '2026-12-01T08:00:00+07:00', '2026-12-01T08:00:00+07:00'),
('Kos Garuda Putra',       'Jl. Ngesrep Timur V No. 7',     'Banyumanik',      'putra',  700000, 3, '["WiFi","Parkir motor"]',                    'tersedia', '2026-12-01T08:00:00+07:00', '2026-12-01T08:00:00+07:00'),
('Kos Anggrek Residence',  'Jl. Pandanaran II No. 21',      'Semarang Tengah', 'campur', 1500000, 2, '["WiFi","AC","Kamar mandi dalam","Laundry"]','tersedia', '2026-12-01T08:00:00+07:00', '2026-12-01T08:00:00+07:00'),
('Kos Sakura Gajahmungkur','Jl. Sampangan Raya No. 5',      'Gajahmungkur',    'putri',  950000, 0, '["WiFi","Dapur bersama"]',                   'penuh',    '2026-12-01T08:00:00+07:00', '2026-12-01T08:00:00+07:00'),
('Kos Bintang Tembalang',  'Jl. Sumurboto Raya No. 33',     'Banyumanik',      'putra',  650000, 8, '["WiFi","Parkir motor","Kipas angin"]',      'tersedia', '2026-12-01T08:00:00+07:00', '2026-12-01T08:00:00+07:00'),
('Kos Dahlia Candisari',   'Jl. Teuku Umar No. 18',         'Candisari',       'putri', 1100000, 4, '["WiFi","AC","Kamar mandi dalam"]',          'tersedia', '2026-12-01T08:00:00+07:00', '2026-12-01T08:00:00+07:00'),
('Kos Mawar Tembalang',    'Jl. Tirto Agung No. 9',         'Tembalang',       'putri',  800000, 6, '["WiFi","Kamar mandi dalam"]',               'tersedia', '2026-12-01T08:00:00+07:00', '2026-12-01T08:00:00+07:00'),
('Kos Cempaka Semarang Selatan','Jl. Dr. Cipto No. 44',     'Semarang Selatan','campur', 1250000, 1, '["WiFi","AC","Laundry","Dapur bersama"]','tersedia', '2026-12-01T08:00:00+07:00', '2026-12-01T08:00:00+07:00');
