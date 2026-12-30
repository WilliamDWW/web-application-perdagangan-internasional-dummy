-- ============================================================================
-- 5 QUERY SQL SESUAI BAGIAN 1.B TECHNICAL TEST
-- ============================================================================

-- 1. Mengidentifikasi data yang berpotensi duplikat
-- (Mencari kombinasi bisnis + sumber + nilai yang sama, atau tercatat pada audit_logs sebagai duplicate_blocked,
--  serta mendeteksi pengajuan ulang identik dalam tabel versi)
SELECT
    rep.name AS reporter,
    par.name AS partner,
    p.hs_code,
    tr.year,
    tr.trade_type,
    ds.name AS source,
    v.value_usd,
    COUNT(*) AS occurrence_count
FROM trade_record_versions v
INNER JOIN trade_records tr ON tr.id = v.trade_record_id
INNER JOIN countries rep ON rep.id = tr.reporter_country_id
INNER JOIN countries par ON par.id = tr.partner_country_id
INNER JOIN products p ON p.id = tr.product_id
INNER JOIN data_sources ds ON ds.id = tr.data_source_id
GROUP BY rep.name, par.name, p.hs_code, tr.year, tr.trade_type, ds.name, v.value_usd
HAVING COUNT(*) > 1;

-- 2. Menampilkan data yang memiliki perbedaan nilai dari dua sumber atau lebih
SELECT
    rep.name AS reporter,
    par.name AS partner,
    p.hs_code,
    tr.year,
    tr.trade_type,
    COUNT(DISTINCT tr.data_source_id) AS total_sources,
    MIN(v.value_usd) AS min_value_usd,
    MAX(v.value_usd) AS max_value_usd,
    GROUP_CONCAT(CONCAT(ds.name, ': ', v.value_usd) ORDER BY ds.priority SEPARATOR ' | ') AS breakdown_by_source
FROM trade_records tr
INNER JOIN trade_record_versions v ON v.id = tr.current_approved_version_id
INNER JOIN countries rep ON rep.id = tr.reporter_country_id
INNER JOIN countries par ON par.id = tr.partner_country_id
INNER JOIN products p ON p.id = tr.product_id
INNER JOIN data_sources ds ON ds.id = tr.data_source_id
WHERE tr.current_approved_version_id IS NOT NULL
GROUP BY rep.name, par.name, p.hs_code, tr.year, tr.trade_type
HAVING COUNT(DISTINCT tr.data_source_id) >= 2
   AND MIN(v.value_usd) <> MAX(v.value_usd);

-- 3. Menampilkan tiga produk dengan pertumbuhan nilai ekspor tertinggi pada tahun 2024 dibandingkan tahun 2023
-- (Menggunakan satu sumber prioritas tertinggi dan versi terakhir yang telah diverifikasi agar tidak double-counting)
WITH deduped_export AS (
    SELECT
        tr.product_id,
        tr.year,
        v.value_usd,
        ROW_NUMBER() OVER (
            PARTITION BY tr.reporter_country_id, tr.partner_country_id, tr.product_id, tr.year, tr.trade_type
            ORDER BY ds.priority ASC, tr.id ASC
        ) AS rn
    FROM trade_records tr
    INNER JOIN trade_record_versions v ON v.id = tr.current_approved_version_id
    INNER JOIN data_sources ds ON ds.id = tr.data_source_id
    WHERE tr.current_approved_version_id IS NOT NULL
      AND tr.trade_type = 'Export'
      AND tr.year IN (2023, 2024)
)
SELECT
    p.hs_code,
    p.name AS product_name,
    SUM(CASE WHEN d.year = 2023 THEN d.value_usd ELSE 0 END) AS export_2023,
    SUM(CASE WHEN d.year = 2024 THEN d.value_usd ELSE 0 END) AS export_2024,
    (SUM(CASE WHEN d.year = 2024 THEN d.value_usd ELSE 0 END) - SUM(CASE WHEN d.year = 2023 THEN d.value_usd ELSE 0 END)) AS growth_usd,
    ROUND(
        ((SUM(CASE WHEN d.year = 2024 THEN d.value_usd ELSE 0 END) - SUM(CASE WHEN d.year = 2023 THEN d.value_usd ELSE 0 END))
        / NULLIF(SUM(CASE WHEN d.year = 2023 THEN d.value_usd ELSE 0 END), 0)) * 100,
        2
    ) AS growth_pct
FROM deduped_export d
INNER JOIN products p ON p.id = d.product_id
WHERE d.rn = 1
GROUP BY p.id, p.hs_code, p.name
HAVING export_2023 > 0 AND export_2024 > 0
ORDER BY growth_pct DESC
LIMIT 3;

-- 4. Menampilkan neraca perdagangan Indonesia berdasarkan negara mitra
WITH deduped_trade AS (
    SELECT
        tr.partner_country_id,
        tr.trade_type,
        v.value_usd,
        ROW_NUMBER() OVER (
            PARTITION BY tr.reporter_country_id, tr.partner_country_id, tr.product_id, tr.year, tr.trade_type
            ORDER BY ds.priority ASC, tr.id ASC
        ) AS rn
    FROM trade_records tr
    INNER JOIN trade_record_versions v ON v.id = tr.current_approved_version_id
    INNER JOIN data_sources ds ON ds.id = tr.data_source_id
    INNER JOIN countries rep ON rep.id = tr.reporter_country_id
    WHERE tr.current_approved_version_id IS NOT NULL
      AND rep.name = 'Indonesia'
)
SELECT
    par.name AS partner_country,
    SUM(CASE WHEN d.trade_type = 'Export' THEN d.value_usd ELSE 0 END) AS total_export_usd,
    SUM(CASE WHEN d.trade_type = 'Import' THEN d.value_usd ELSE 0 END) AS total_import_usd,
    SUM(CASE WHEN d.trade_type = 'Export' THEN d.value_usd ELSE -d.value_usd END) AS trade_balance_usd
FROM deduped_trade d
INNER JOIN countries par ON par.id = d.partner_country_id
WHERE d.rn = 1
GROUP BY par.id, par.name
ORDER BY trade_balance_usd DESC;

-- 5. Menampilkan riwayat perubahan nilai perdagangan berdasarkan produk, negara, tahun, dan sumber tertentu
SELECT
    rep.name AS reporter,
    par.name AS partner,
    p.hs_code,
    tr.year,
    tr.trade_type,
    ds.name AS source,
    v.version_number,
    v.change_type,
    v.value_usd,
    v.status,
    sub.name AS submitted_by,
    ver.name AS verified_by,
    v.rejection_reason,
    v.created_at,
    v.verified_at
FROM trade_record_versions v
INNER JOIN trade_records tr ON tr.id = v.trade_record_id
INNER JOIN countries rep ON rep.id = tr.reporter_country_id
INNER JOIN countries par ON par.id = tr.partner_country_id
INNER JOIN products p ON p.id = tr.product_id
INNER JOIN data_sources ds ON ds.id = tr.data_source_id
INNER JOIN users sub ON sub.id = v.submitted_by
LEFT JOIN users ver ON ver.id = v.verified_by
WHERE p.hs_code = '1511'
  AND par.name = 'China'
  AND tr.year = 2024
  AND ds.name = 'Trade Map'
ORDER BY v.version_number ASC;
