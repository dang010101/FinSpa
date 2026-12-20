-- FinSpaPHP: extend the original evening defaults to 22:00.
-- Select the existing application database and back it up before importing.
-- This is an explicit configuration update, not a database replacement.
-- Custom hours, closed days, date overrides and assigned shifts are preserved.
SET NAMES utf8mb4;
START TRANSACTION;

-- Use the same scheduling mutex as booking and catalog updates.
INSERT INTO spa_mutex (id) VALUES (1) ON DUPLICATE KEY UPDATE id=id;

UPDATE ca_lam_viec
SET gio_ket_thuc='22:00:00', updated_at=UTC_TIMESTAMP(6)
WHERE ten='Ca tối'
  AND gio_bat_dau='17:00:00' AND gio_ket_thuc='20:00:00'
  AND dang_hoat_dong=1;

UPDATE gio_hoat_dong
SET khung_gio=JSON_SET(khung_gio, '$[1].den', '22:00'),
    updated_at=UTC_TIMESTAMP(6)
WHERE khoa_ngay IN ('MON','TUE','WED','THU','FRI','SAT','SUN')
  AND dong_cua=0
  AND khung_gio=JSON_ARRAY(
      JSON_OBJECT('tu','08:00','den','12:00'),
      JSON_OBJECT('tu','13:00','den','20:00')
  );

COMMIT;
