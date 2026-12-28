<?php
/**
 * Master Katalog Merek, Seri, dan Model Handphone Avega Pro.
 * Digunakan oleh:
 *  - Owner di modal "Tambah Stok Baru" (pemilihan merek → seri → tipe cepat)
 *  - Kasir & Owner di tab "Katalog Tipe HP" (cek referensi model + ketersediaan stok live)
 */

function get_hp_catalog_tree(): array {
    // Helper untuk memperluas varian agar ringkas & rapi
    $expand = function (array $bases, string $prefix, array $variants): array {
        $out = [];
        foreach ($bases as $b) {
            $out[] = trim("$prefix $b");
            foreach ($variants as $v) {
                $out[] = trim("$prefix $b $v");
            }
        }
        return $out;
    };

    $samsungS = [];
    foreach (['S20', 'S21', 'S22', 'S23', 'S24', 'S25', 'S26'] as $s) {
        $samsungS[] = "Samsung Galaxy $s";
        $samsungS[] = "Samsung Galaxy $s Plus";
        $samsungS[] = "Samsung Galaxy $s Ultra";
        $samsungS[] = "Samsung Galaxy $s FE";
        if ($s === 'S25') {
            $samsungS[] = 'Samsung Galaxy S25 Edge';
        }
    }

    $oppoReno = [];
    foreach (['Reno', 'Reno2', 'Reno3', 'Reno4', 'Reno5', 'Reno6', 'Reno7', 'Reno8', 'Reno8T', 'Reno10', 'Reno11', 'Reno12', 'Reno13', 'Reno14', 'Reno15', 'Reno16'] as $r) {
        $oppoReno[] = "Oppo $r";
        if ($r !== 'Reno' && $r !== 'Reno8T') {
            $oppoReno[] = "Oppo {$r} F";
            $oppoReno[] = "Oppo {$r} Pro";
        }
    }

    $vivoV = $expand(
        ['V5', 'V7', 'V9', 'V11', 'V15', 'V17', 'V19', 'V20', 'V21', 'V23', 'V25', 'V27', 'V29', 'V30', 'V40', 'V50', 'V60', 'V70', 'V80'],
        'Vivo',
        ['Lite', 'FE', 'Pro']
    );

    $redmiNote = $expand(
        ['4', '5', '5A', '7', '8', '9', '10', '11', '12', '13', '14', '15', '17'],
        'Redmi Note',
        ['4G', '5G', 'Pro', 'Pro+']
    );

    $realmeAngka = $expand(
        ['1', '2', '3', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14', '15', '16'],
        'Realme',
        ['i', 'Pro', 'Pro+', 'T']
    );

    return [
        'Apple iPhone' => [
            'iPhone X Series' => [
                'iPhone X', 'iPhone XR', 'iPhone XS', 'iPhone XS Max',
            ],
            'iPhone 11 Series' => [
                'iPhone 11', 'iPhone 11 Pro', 'iPhone 11 Pro Max',
            ],
            'iPhone 12 Series' => [
                'iPhone 12 mini', 'iPhone 12', 'iPhone 12 Pro', 'iPhone 12 Pro Max',
            ],
            'iPhone 13 Series' => [
                'iPhone 13 mini', 'iPhone 13', 'iPhone 13 Pro', 'iPhone 13 Pro Max',
            ],
            'iPhone 14 Series' => [
                'iPhone 14', 'iPhone 14 Plus', 'iPhone 14 Pro', 'iPhone 14 Pro Max',
            ],
            'iPhone 15 Series' => [
                'iPhone 15', 'iPhone 15 Plus', 'iPhone 15 Pro', 'iPhone 15 Pro Max',
            ],
            'iPhone 16 Series' => [
                'iPhone 16', 'iPhone 16 Plus', 'iPhone 16 Pro', 'iPhone 16 Pro Max', 'iPhone 16e',
            ],
            'iPhone 17 Series' => [
                'iPhone 17', 'iPhone 17 Pro', 'iPhone 17 Pro Max', 'iPhone 17e', 'iPhone Air',
            ],
            'Terbaru (2026)' => [
                'iPhone 18 Pro', 'iPhone 18 Pro Max', 'iPhone Duo (Model Lipat)',
            ],
        ],

        'Samsung' => [
            'Galaxy S' => $samsungS,
            'Galaxy Z Fold' => [
                'Samsung Galaxy Z Fold2', 'Samsung Galaxy Z Fold3', 'Samsung Galaxy Z Fold4',
                'Samsung Galaxy Z Fold5', 'Samsung Galaxy Z Fold6', 'Samsung Galaxy Z Fold7',
                'Samsung Galaxy Z Fold8', 'Samsung Galaxy Z Fold8 Ultra',
            ],
            'Galaxy Z Flip' => [
                'Samsung Galaxy Z Flip', 'Samsung Galaxy Z Flip3', 'Samsung Galaxy Z Flip4',
                'Samsung Galaxy Z Flip5', 'Samsung Galaxy Z Flip6', 'Samsung Galaxy Z Flip7',
                'Samsung Galaxy Z Flip8',
            ],
            'Galaxy Note' => [
                'Samsung Galaxy Note 8', 'Samsung Galaxy Note 9', 'Samsung Galaxy Note 10',
                'Samsung Galaxy Note 10+', 'Samsung Galaxy Note 10 Lite',
                'Samsung Galaxy Note 20', 'Samsung Galaxy Note 20 Ultra',
            ],
            'Galaxy A0x' => [
                'Samsung Galaxy A01', 'Samsung Galaxy A02', 'Samsung Galaxy A02s',
                'Samsung Galaxy A03', 'Samsung Galaxy A03s', 'Samsung Galaxy A03 Core',
                'Samsung Galaxy A04', 'Samsung Galaxy A04e', 'Samsung Galaxy A04s',
                'Samsung Galaxy A05', 'Samsung Galaxy A05s', 'Samsung Galaxy A06',
                'Samsung Galaxy A07', 'Samsung Galaxy A07s', 'Samsung Galaxy A08',
            ],
            'Galaxy A1x' => [
                'Samsung Galaxy A10', 'Samsung Galaxy A10s', 'Samsung Galaxy A11',
                'Samsung Galaxy A12', 'Samsung Galaxy A13', 'Samsung Galaxy A14',
                'Samsung Galaxy A15', 'Samsung Galaxy A16', 'Samsung Galaxy A17',
                'Samsung Galaxy A18',
            ],
            'Galaxy A2x' => [
                'Samsung Galaxy A20', 'Samsung Galaxy A20s', 'Samsung Galaxy A21s',
                'Samsung Galaxy A22', 'Samsung Galaxy A23', 'Samsung Galaxy A24',
                'Samsung Galaxy A25', 'Samsung Galaxy A26', 'Samsung Galaxy A27',
            ],
            'Galaxy A3x' => [
                'Samsung Galaxy A30', 'Samsung Galaxy A30s', 'Samsung Galaxy A31',
                'Samsung Galaxy A32', 'Samsung Galaxy A33', 'Samsung Galaxy A34',
                'Samsung Galaxy A35', 'Samsung Galaxy A36', 'Samsung Galaxy A37',
            ],
            'Galaxy A5x / A7x' => [
                'Samsung Galaxy A50', 'Samsung Galaxy A50s', 'Samsung Galaxy A51',
                'Samsung Galaxy A52', 'Samsung Galaxy A52s', 'Samsung Galaxy A53',
                'Samsung Galaxy A54', 'Samsung Galaxy A55', 'Samsung Galaxy A56',
                'Samsung Galaxy A57', 'Samsung Galaxy A70', 'Samsung Galaxy A71',
                'Samsung Galaxy A72', 'Samsung Galaxy A73',
            ],
            'Galaxy M' => [
                'Samsung Galaxy M10', 'Samsung Galaxy M11', 'Samsung Galaxy M12',
                'Samsung Galaxy M14', 'Samsung Galaxy M15', 'Samsung Galaxy M20',
                'Samsung Galaxy M21', 'Samsung Galaxy M22', 'Samsung Galaxy M23',
                'Samsung Galaxy M30s', 'Samsung Galaxy M31', 'Samsung Galaxy M32',
                'Samsung Galaxy M33', 'Samsung Galaxy M34', 'Samsung Galaxy M35',
                'Samsung Galaxy M51', 'Samsung Galaxy M52', 'Samsung Galaxy M53',
                'Samsung Galaxy M54', 'Samsung Galaxy M55', 'Samsung Galaxy M62',
            ],
        ],

        'Vivo' => [
            'Y Lama' => [
                'Vivo Y12', 'Vivo Y12s', 'Vivo Y15', 'Vivo Y15s', 'Vivo Y17', 'Vivo Y17s',
                'Vivo Y19', 'Vivo Y20', 'Vivo Y20s', 'Vivo Y21', 'Vivo Y22', 'Vivo Y27',
                'Vivo Y30', 'Vivo Y33s', 'Vivo Y35', 'Vivo Y36', 'Vivo Y50', 'Vivo Y51',
                'Vivo Y91', 'Vivo Y93', 'Vivo Y95', 'Vivo Y100',
            ],
            'Y Baru' => [
                'Vivo Y03t', 'Vivo Y05', 'Vivo Y05e', 'Vivo Y11d', 'Vivo Y19s',
                'Vivo Y19s Pro', 'Vivo Y19sGT', 'Vivo Y21d', 'Vivo Y28', 'Vivo Y29',
                'Vivo Y31d', 'Vivo Y31d Pro', 'Vivo Y500',
            ],
            'V Series' => $vivoV,
            'X Series' => [
                'Vivo X50', 'Vivo X60', 'Vivo X70', 'Vivo X80', 'Vivo X90',
                'Vivo X100', 'Vivo X200', 'Vivo X300', 'Vivo X300 Ultra',
                'Vivo X Fold3 Pro', 'Vivo X Fold5', 'Vivo X Fold6',
            ],
            'S dan T Series' => [
                'Vivo S1', 'Vivo S1 Pro', 'Vivo T1', 'Vivo T5', 'Vivo T5 Pro',
            ],
            'iQOO (Sub-Merek)' => [
                'iQOO Z10 Lite', 'iQOO Z10R', 'iQOO Z11', 'iQOO Z11x',
                'iQOO Neo 10', 'iQOO 15', 'iQOO 15R', 'iQOO 16', 'iQOO 16s',
            ],
        ],

        'Oppo' => [
            'A Lama' => [
                'Oppo A1k', 'Oppo A3s', 'Oppo A5s', 'Oppo A5 2020', 'Oppo A9 2020',
                'Oppo A11k', 'Oppo A12', 'Oppo A15', 'Oppo A15s', 'Oppo A16',
                'Oppo A17', 'Oppo A17k', 'Oppo A31', 'Oppo A33', 'Oppo A52',
                'Oppo A53', 'Oppo A54', 'Oppo A55', 'Oppo A74', 'Oppo A91',
                'Oppo A92', 'Oppo A94', 'Oppo A95',
            ],
            'A Menengah' => [
                'Oppo A18', 'Oppo A36', 'Oppo A38', 'Oppo A57', 'Oppo A58',
                'Oppo A60', 'Oppo A76', 'Oppo A77s', 'Oppo A78', 'Oppo A79',
                'Oppo A96', 'Oppo A98',
            ],
            'A Baru' => [
                'Oppo A3', 'Oppo A3x', 'Oppo A5', 'Oppo A5i', 'Oppo A5x', 'Oppo A5 Pro',
                'Oppo A6', 'Oppo A6c', 'Oppo A6s', 'Oppo A6t', 'Oppo A6t Pro',
                'Oppo A6x', 'Oppo A6 Pro', 'Oppo A7 Pro', 'Oppo A7 Pro Max',
            ],
            'Reno Series' => $oppoReno,
            'Find Series' => [
                'Oppo Find X', 'Oppo Find X2', 'Oppo Find X3 Pro', 'Oppo Find X5 Pro',
                'Oppo Find X8', 'Oppo Find X9', 'Oppo Find X9s', 'Oppo Find X9 Ultra',
                'Oppo Find X10', 'Oppo Find N2 Flip', 'Oppo Find N3',
                'Oppo Find N3 Flip', 'Oppo Find N5',
            ],
            'F Series' => [
                'Oppo F1', 'Oppo F3', 'Oppo F5', 'Oppo F7', 'Oppo F9', 'Oppo F11', 'Oppo F11 Pro',
            ],
        ],

        'Xiaomi / Redmi / POCO' => [
            'Xiaomi Flagship' => [
                'Xiaomi Mi 8', 'Xiaomi Mi 9', 'Xiaomi Mi 10', 'Xiaomi Mi 10T',
                'Xiaomi 11', 'Xiaomi 11T', 'Xiaomi 12', 'Xiaomi 12T',
                'Xiaomi 13', 'Xiaomi 13T', 'Xiaomi 14', 'Xiaomi 14T',
                'Xiaomi 15', 'Xiaomi 15T', 'Xiaomi 17', 'Xiaomi 17T', 'Xiaomi 17 Ultra',
            ],
            'Redmi Angka' => [
                'Redmi 4A', 'Redmi 4X', 'Redmi 5', 'Redmi 5A', 'Redmi 5 Plus',
                'Redmi 6', 'Redmi 6A', 'Redmi 7', 'Redmi 7A', 'Redmi 8', 'Redmi 8A',
                'Redmi 9', 'Redmi 9A', 'Redmi 9C', 'Redmi 9T',
                'Redmi 10', 'Redmi 10A', 'Redmi 10C', 'Redmi 12', 'Redmi 12C',
                'Redmi 13', 'Redmi 13C', 'Redmi 14C', 'Redmi 15', 'Redmi 15C', 'Redmi 17',
            ],
            'Redmi A' => [
                'Redmi A1', 'Redmi A2', 'Redmi A3', 'Redmi A5', 'Redmi A7 Pro',
            ],
            'Redmi Note' => $redmiNote,
            'POCO F' => [
                'POCO F1', 'POCO F2 Pro', 'POCO F3', 'POCO F4', 'POCO F5',
                'POCO F6', 'POCO F7', 'POCO F8 Pro', 'POCO F8 Ultra',
                'POCO F9 Pro', 'POCO F9 Ultra',
            ],
            'POCO X' => [
                'POCO X3', 'POCO X4', 'POCO X5', 'POCO X6', 'POCO X7',
                'POCO X8 Pro', 'POCO X8 Pro Max',
            ],
            'POCO M' => [
                'POCO M3', 'POCO M4', 'POCO M5', 'POCO M6', 'POCO M7', 'POCO M8 Pro',
            ],
            'POCO C' => [
                'POCO C3', 'POCO C31', 'POCO C40', 'POCO C51', 'POCO C55',
                'POCO C65', 'POCO C71', 'POCO C75', 'POCO C81 Pro', 'POCO C85', 'POCO C95 Pro',
            ],
        ],

        'Realme' => [
            'Realme Angka' => $realmeAngka,
            'Realme C Lama' => [
                'Realme C1', 'Realme C2', 'Realme C3', 'Realme C11', 'Realme C12',
                'Realme C15', 'Realme C17', 'Realme C20', 'Realme C21', 'Realme C21Y',
                'Realme C25', 'Realme C25s', 'Realme C25Y', 'Realme C30', 'Realme C30s',
                'Realme C31', 'Realme C33', 'Realme C35',
            ],
            'Realme C Baru' => [
                'Realme C01', 'Realme C51', 'Realme C53', 'Realme C55', 'Realme C61',
                'Realme C63', 'Realme C65', 'Realme C67', 'Realme C71', 'Realme C75',
                'Realme C75x', 'Realme C85', 'Realme C85 Pro', 'Realme C100',
                'Realme C100i', 'Realme C100x',
            ],
            'Realme Note' => [
                'Realme Note 50', 'Realme Note 60', 'Realme Note 60x',
                'Realme Note 70', 'Realme Note 80',
            ],
            'Realme P' => [
                'Realme P3', 'Realme P3 Lite', 'Realme P3 Ultra',
                'Realme P4', 'Realme P4 Lite', 'Realme P4x',
            ],
            'Realme GT' => [
                'Realme GT Master Edition', 'Realme GT Neo 2', 'Realme GT Neo 3',
                'Realme GT 2 Pro', 'Realme GT 6', 'Realme GT 7', 'Realme GT 7T',
            ],
            'Realme Narzo' => [
                'Realme Narzo 20', 'Realme Narzo 30A', 'Realme Narzo 50', 'Realme Narzo 50A',
            ],
        ],
    ];
}

/**
 * Daftar flat seluruh model HP untuk pencarian cepat & pencocokan stok.
 */
function get_hp_catalog_flat(): array {
    $tree = get_hp_catalog_tree();
    $flat = [];
    foreach ($tree as $brand => $seriesMap) {
        foreach ($seriesMap as $series => $models) {
            foreach ($models as $model) {
                $flat[] = [
                    'brand'  => $brand,
                    'series' => $series,
                    'model'  => $model,
                ];
            }
        }
    }
    return $flat;
}

/**
 * Hitung total model dalam katalog.
 */
function get_hp_catalog_count(): int {
    return count(get_hp_catalog_flat());
}

