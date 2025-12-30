<?php
date_default_timezone_set("Asia/Jakarta");

$HEADERS = [
    "no","link produk","nama produk","harga","stock",
    "terjual bulanan","terjual semua","komisi %","komisi rp","rating"
];

function rupiah($n){
    return "Rp " . number_format(round($n), 0, ",", ".");
}

$result = null;
$error = null;

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_FILES["file"])) {

    if ($_FILES["file"]["error"] !== 0) {
        $error = "Gagal upload file";
    } else {

        $minTerjual  = (float)($_POST["min_terjual"] ?? 0);
        $minKomisi   = (float)($_POST["min_komisi"] ?? 0);
        $minKomisiRp = (float)($_POST["min_komisi_rp"] ?? 0);

        $raw = file_get_contents($_FILES["file"]["tmp_name"]);
        $lines = array_values(array_filter(array_map("trim", explode("\n", $raw))));

        $allData = [];

        foreach ($lines as $line) {
            $values = explode("\t", $line);
            if (count($values) < 3) continue;

            $row = [];

            foreach ($HEADERS as $i => $h) {
                $v = $values[$i] ?? "";
                if (in_array($h, ["harga","stock","terjual bulanan","terjual semua","komisi rp","rating"])) {
                    $row[$h] = floatval(str_replace([".",","], ["","."], $v));
                } elseif ($h === "komisi %") {
                    $row[$h] = floatval(str_replace(["%",","], ["","."], $v));
                } else {
                    $row[$h] = trim($v);
                }
            }

            if (preg_match("/product\/(\d+)\//", $row["link produk"], $m)) {
                $row["shopid"] = $m[1];
            } else {
                $row["shopid"] = "UNKNOWN";
            }

            $allData[] = $row;
        }

        $filtered = array_filter($allData, function ($d) use ($minTerjual, $minKomisi, $minKomisiRp) {
            return $d["terjual bulanan"] >= $minTerjual
                && $d["komisi %"] >= $minKomisi
                && $d["komisi rp"] >= $minKomisiRp;
        });

        /* ===== SAVE OUTPUT ===== */
        if (!is_dir("hasil_filter")) mkdir("hasil_filter");

        $time = time();
        $csvFile = "hasil_filter/hasil_$time.csv";
        $txtFile = "hasil_filter/summary_$time.txt";

        $csv = "No;ShopID;Link;Nama;Harga;Stock;Terjual Bulanan;Terjual Semua;Komisi %;Komisi Rp;Rating\n";
        $i = 1;

        foreach ($filtered as $d) {
            $csv .= implode(";", [
                $i++,
                $d["shopid"],
                $d["link produk"],
                '"' . str_replace('"','""',$d["nama produk"]) . '"',
                $d["harga"],
                $d["stock"],
                $d["terjual bulanan"],
                $d["terjual semua"],
                $d["komisi %"],
                $d["komisi rp"],
                $d["rating"]
            ]) . "\n";
        }
        file_put_contents($csvFile, $csv);

        $totalOmset = 0;
        $totalKomisi = 0;
        $shopMap = [];

        foreach ($filtered as $d) {
            $omset = $d["harga"] * $d["terjual bulanan"];
            $komisi = $d["komisi rp"] * $d["terjual bulanan"];

            $totalOmset += $omset;
            $totalKomisi += $komisi;

            if (!isset($shopMap[$d["shopid"]])) {
                $shopMap[$d["shopid"]] = ["produk"=>0,"omset"=>0,"komisi"=>0];
            }

            $shopMap[$d["shopid"]]["produk"]++;
            $shopMap[$d["shopid"]]["omset"] += $omset;
            $shopMap[$d["shopid"]]["komisi"] += $komisi;
        }

        $txt  = "Total Data Awal : ".count($allData)."\n";
        $txt .= "Data Lolos Filter : ".count($filtered)."\n";
        $txt .= "Jumlah ShopID : ".count($shopMap)."\n\n";
        $txt .= "Total Omset : ".rupiah($totalOmset)."\n";
        $txt .= "Total Komisi : ".rupiah($totalKomisi)."\n\nDETAIL PER SHOPID:\n\n";

        foreach ($shopMap as $id => $v) {
            $txt .= "ShopID: $id\n";
            $txt .= "Jumlah Produk: {$v['produk']}\n";
            $txt .= "Total Omset: ".rupiah($v["omset"])."\n";
            $txt .= "Total Komisi: ".rupiah($v["komisi"])."\n\n";
        }

        file_put_contents($txtFile, $txt);

        $result = compact(
            "allData","filtered","totalOmset","totalKomisi",
            "csvFile","txtFile","shopMap"
        );
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Filter Data Shopee - Analisis Produk</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome for Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }
        .container {
            max-width: 1200px;
        }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            margin-bottom: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%);
            color: white;
            text-align: center;
            padding: 20px;
            font-size: 1.5rem;
            font-weight: bold;
        }
        .card-body {
            padding: 30px;
        }
        .form-label {
            font-weight: 600;
            color: #333;
        }
        .form-control {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            transition: border-color 0.3s;
        }
        .form-control:focus {
            border-color: #ff6b6b;
            box-shadow: 0 0 0 0.2rem rgba(255, 107, 107, 0.25);
        }
        .btn-primary {
            background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%);
            border: none;
            border-radius: 10px;
            padding: 12px;
            font-weight: bold;
            transition: transform 0.2s;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            background: linear-gradient(135deg, #ee5a24 0%, #ff6b6b 100%);
        }
        .alert {
            border-radius: 10px;
        }
        .stats {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
        }
        .stats h5 {
            color: #ff6b6b;
            margin-bottom: 15px;
        }
        .stats p {
            margin-bottom: 10px;
            font-size: 1.1rem;
        }
        .download-links a {
            color: #ff6b6b;
            text-decoration: none;
            font-weight: bold;
            margin: 0 10px;
        }
        .download-links a:hover {
            text-decoration: underline;
        }
        .icon {
            margin-right: 10px;
        }
        .table-responsive {
            margin-top: 20px;
        }
        .table thead th {
            background-color: #ff6b6b;
            color: white;
            border: none;
        }
        .table tbody tr:hover {
            background-color: #f8f9fa;
        }
    </style>
</head>
<body>
    <div class="container my-5">
        <div class="card">
            <div class="card-header">
                <i class="fas fa-chart-line icon"></i>Filter Data Shopee - Analisis Produk
            </div>
            <div class="card-body">
                <?php if($error): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="fas fa-exclamation-triangle"></i> <?= $error ?>
                    </div>
                <?php endif ?>

                <form method="post" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label for="file" class="form-label">
                            <i class="fas fa-upload icon"></i>Upload File TXT
                        </label>
                        <input type="file" class="form-control" id="file" name="file" accept=".txt" required>
                    </div>

                    <div class="mb-3">
                        <label for="min_terjual" class="form-label">
                            <i class="fas fa-shopping-cart icon"></i>Minimum Terjual Bulanan
                        </label>
                        <input type="number" class="form-control" id="min_terjual" name="min_terjual" value="0">
                    </div>

                    <div class="mb-3">
                        <label for="min_komisi" class="form-label">
                            <i class="fas fa-percentage icon"></i>Minimum Komisi (%)
                        </label>
                        <input type="number" step="0.1" class="form-control" id="min_komisi" name="min_komisi" value="0">
                    </div>

                    <div class="mb-3">
                        <label for="min_komisi_rp" class="form-label">
                            <i class="fas fa-money-bill-wave icon"></i>Minimum Komisi (Rp)
                        </label>
                        <input type="number" class="form-control" id="min_komisi_rp" name="min_komisi_rp" value="0">
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-rocket icon"></i>Proses Data
                    </button>
                </form>

                <?php if($result): ?>
                    <div class="stats">
                        <h5><i class="fas fa-chart-bar icon"></i>Hasil Analisis</h5>
                        <p><strong>Total Data Awal:</strong> <?= count($result["allData"]) ?></p>
                        <p><strong>Data Lolos Filter:</strong> <?= count($result["filtered"]) ?></p>
                        <p><strong>Total Omset:</strong> <?= rupiah($result["totalOmset"]) ?></p>
                        <p><strong>Total Komisi:</strong> <?= rupiah($result["totalKomisi"]) ?></p>
                        <div class="download-links text-center mt-3">
                            <a href="<?= $result["csvFile"] ?>" target="_blank">
                                <i class="fas fa-download"></i> Download CSV
                            </a> |
                            <a href="<?= $result["txtFile"] ?>" target="_blank">
                                <i class="fas fa-download"></i> Download Summary
                            </a>
                        </div>
                    </div>

                    <div class="card mt-4">
                        <div class="card-header">
                            <i class="fas fa-table icon"></i>Detail Produk yang Lolos Filter
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="resultsTable" class="table table-striped table-bordered">
                                    <thead>
                                        <tr>
                                            <th>No</th>
                                            <th>ShopID</th>
                                            <th>Nama Produk</th>
                                            <th>Harga</th>
                                            <th>Stock</th>
                                            <th>Terjual Bulanan</th>
                                            <th>Terjual Semua</th>
                                            <th>Komisi %</th>
                                            <th>Komisi Rp</th>
                                            <th>Rating</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $i = 1; foreach ($result["filtered"] as $d): ?>
                                            <tr>
                                                <td><?= $i++ ?></td>
                                                <td><?= $d["shopid"] ?></td>
                                                <td><a href="<?= $d["link produk"] ?>" target="_blank"><?= htmlspecialchars($d["nama produk"]) ?></a></td>
                                                <td><?= rupiah($d["harga"]) ?></td>
                                                <td><?= number_format($d["stock"]) ?></td>
                                                <td><?= number_format($d["terjual bulanan"]) ?></td>
                                                <td><?= number_format($d["terjual semua"]) ?></td>
                                                <td><?= number_format($d["komisi %"], 1) ?>%</td>
                                                <td><?= rupiah($d["komisi rp"]) ?></td>
                                                <td><?= number_format($d["rating"], 1) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="card mt-4">
                        <div class="card-header">
                            <i class="fas fa-store icon"></i>Detail per ShopID
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-bordered">
                                    <thead>
                                        <tr>
                                            <th>ShopID</th>
                                            <th>Jumlah Produk</th>
                                            <th>Total Omset</th>
                                            <th>Total Komisi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($result["shopMap"] as $id => $v): ?>
                                            <tr>
                                                <td><?= $id ?></td>
                                                <td><?= $v["produk"] ?></td>
                                                <td><?= rupiah($v["omset"]) ?></td>
                                                <td><?= rupiah($v["komisi"]) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif ?>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- DataTables JS -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#resultsTable').DataTable({
                "pageLength": 10,
                "language": {
                    "url": "//cdn.datatables.net/plug-ins/1.13.4/i18n/id.json"
                }
            });
        });
    </script>
</body>
</html>