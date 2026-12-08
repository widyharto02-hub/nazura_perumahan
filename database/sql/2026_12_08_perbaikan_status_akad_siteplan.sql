-- Jalankan di database aplikasi hosting setelah mengunggah perbaikan kode.
-- Hanya customer aktif yang cocok dengan unit, nama, lokasi dan catatan hadir akad.
START TRANSACTION;

UPDATE customer AS c
INNER JOIN kavling_peta AS k ON k.id = c.id_kavling AND k.id_lokasi = c.id_lokasi
INNER JOIN progres_list_penjualan AS p ON p.id = 3 AND p.status_progres = 'Akad'
SET c.id_status_progres = p.id
WHERE c.stt_arsip = 0
  AND c.id_lokasi = 1
  AND c.id_status_progres = 4
  AND (
      (k.kode_kavling = 'B-05' AND c.nama_lengkap = 'YOPIE ARDIAN')
      OR (k.kode_kavling = 'C-02' AND c.nama_lengkap = 'KHALIIA SAFA ANJANI')
      OR (k.kode_kavling = 'C-12' AND c.nama_lengkap = 'IBNU ABBAS')
  )
  AND EXISTS (
      SELECT 1 FROM detail_akad AS d
      INNER JOIN akad AS a ON a.id = d.id_akad
      WHERE d.id_customer = c.id AND d.status = 2
  );

SELECT ROW_COUNT() AS jumlah_customer_diperbaiki;

SELECT k.kode_kavling, c.nama_lengkap, c.id_status_progres, p.status_progres
FROM customer AS c
INNER JOIN kavling_peta AS k ON k.id = c.id_kavling AND k.id_lokasi = c.id_lokasi
LEFT JOIN progres_list_penjualan AS p ON p.id = c.id_status_progres
WHERE c.id_lokasi = 1 AND c.stt_arsip = 0
  AND (
      (k.kode_kavling = 'B-05' AND c.nama_lengkap = 'YOPIE ARDIAN')
      OR (k.kode_kavling = 'C-02' AND c.nama_lengkap = 'KHALIIA SAFA ANJANI')
      OR (k.kode_kavling = 'C-12' AND c.nama_lengkap = 'IBNU ABBAS')
  )
ORDER BY k.kode_kavling;

COMMIT;
