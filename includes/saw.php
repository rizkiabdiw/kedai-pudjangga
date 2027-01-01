<?php

/**
 * Implementasi metode Simple Additive Weighting (SAW).
 *
 * Langkah:
 * 0. Bobot kriteria disimpan dalam PERSEN (total 100); dipakai sebagai Wj = bobot / 100.
 *    Nilai setiap kriteria (skala 1-5) berasal dari dua sisi, ditentukan kolom kriteria.sumber:
 *      - keuntungan (C1), kerugian (C2) : dinilai ADMIN  -> tabel penilaian_kriteria
 *      - tampilan   (C3), rasa     (C4) : ULASAN PELANGGAN di E-Menu -> rata-rata
 *        penilaian.skor_tampilan / penilaian.skor_rasa (dibulatkan 2 desimal)
 * 1. Matriks keputusan X (alternatif = menu, kriteria = tabel kriteria)
 * 2. Normalisasi R:
 *      benefit : Rij = Xij / max(Xj)
 *      cost    : Rij = min(Xj) / Xij
 * 3. Nilai preferensi : Vi = Σ (Wj × Rij)
 * 4. Perangkingan berdasarkan Vi terbesar
 */
require_once __DIR__ . '/functions.php';

function saw_hitung(PDO $pdo, bool $hanyaTersedia = true): array
{
    $kriteria = $pdo->query('SELECT * FROM kriteria ORDER BY kode')->fetchAll();

    $sql = "SELECT m.id, m.nama, m.harga, m.waktu_saji, m.gambar, m.deskripsi, m.kategori_id,
                   COALESCE(k.nama, 'Lainnya') AS kategori, " . sql_rating('m') . ",
                   COALESCE((SELECT SUM(d.qty) FROM transaksi_detail d
                             JOIN transaksi t ON t.id = d.transaksi_id
                             WHERE d.menu_id = m.id AND t.status = 'lunas'), 0) AS terjual
            FROM menu m LEFT JOIN kategori k ON k.id = m.kategori_id"
        . ($hanyaTersedia ? ' WHERE m.tersedia = 1' : '') . ' ORDER BY m.nama';
    $menus = $pdo->query($sql)->fetchAll();

    // Nilai ADMIN per menu per kriteria: $nilai[menu_id][kriteria_id] = 1..5
    $nilai = [];
    foreach ($pdo->query('SELECT menu_id, kriteria_id, nilai FROM penilaian_kriteria')->fetchAll() as $p) {
        $nilai[(int)$p['menu_id']][(int)$p['kriteria_id']] = (int)$p['nilai'];
    }

    // Rata-rata ULASAN PELANGGAN per menu: $ulasan[menu_id]['rasa'|'tampilan'] (0 bila belum ada ulasan)
    $ulasan = [];
    foreach ($pdo->query('SELECT menu_id, AVG(skor_rasa) AS rasa, AVG(skor_tampilan) AS tampilan
                          FROM penilaian GROUP BY menu_id')->fetchAll() as $u) {
        $ulasan[(int)$u['menu_id']] = [
            'rasa' => round((float)$u['rasa'], 2),
            'tampilan' => round((float)$u['tampilan'], 2),
        ];
    }

    $hasil = [
        'kriteria' => $kriteria,
        'alternatif' => [],
        'max' => [],
        'min' => [],
        'bobot_normal' => [],
        'total_bobot' => 0.0,
        'belum_lengkap' => 0,
    ];
    if (!$kriteria || !$menus) return $hasil;

    $total = 0.0;
    foreach ($kriteria as $k) $total += (float)$k['bobot'];
    $hasil['total_bobot'] = $total;
    foreach ($kriteria as $k) {
        $hasil['bobot_normal'][$k['kode']] = $total > 0 ? (float)$k['bobot'] / $total : 0;
    }

    // Matriks X
    $alt = [];
    foreach ($menus as $m) {
        $x = [];
        $lengkap = true;
        foreach ($kriteria as $k) {
            $sumber = $k['sumber'] ?? '';
            if ($sumber === 'rasa' || $sumber === 'tampilan') {
                $v = $ulasan[(int)$m['id']][$sumber] ?? 0;            // sisi pelanggan
            } else {
                $v = $nilai[(int)$m['id']][(int)$k['id']] ?? 0;       // sisi admin
            }
            if ($v < 1) $lengkap = false;
            $x[$k['kode']] = (float)$v;
        }
        $m['x'] = $x;
        $m['lengkap'] = $lengkap;
        if (!$lengkap) $hasil['belum_lengkap']++;
        $alt[] = $m;
    }

    // Max & Min tiap kriteria (nilai 0 = belum dinilai, tidak dihitung sebagai min)
    foreach ($kriteria as $k) {
        $col = array_column(array_column($alt, 'x'), $k['kode']);
        $hasil['max'][$k['kode']] = $col ? max($col) : 0;
        $positif = array_filter($col, fn($v) => $v > 0);
        $hasil['min'][$k['kode']] = $positif ? min($positif) : 0;
    }

    // Normalisasi & nilai preferensi
    foreach ($alt as &$a) {
        $r = [];
        $v = 0.0;
        foreach ($kriteria as $k) {
            $kode = $k['kode'];
            $xij = $a['x'][$kode];
            if ($k['atribut'] === 'benefit') {
                $rij = $hasil['max'][$kode] > 0 ? $xij / $hasil['max'][$kode] : 0;
            } else {
                $rij = $xij > 0 ? $hasil['min'][$kode] / $xij : 0;
            }
            $r[$kode] = $rij;
            $v += $hasil['bobot_normal'][$kode] * $rij;
        }
        $a['r'] = $r;
        $a['v'] = $v;
    }
    unset($a);

    usort($alt, fn($p, $q) => [$q['v'], $p['nama']] <=> [$p['v'], $q['nama']]);
    foreach ($alt as $i => &$a) $a['rank'] = $i + 1;
    unset($a);

    $hasil['alternatif'] = $alt;
    return $hasil;
}
