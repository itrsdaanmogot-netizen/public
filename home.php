<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

// Koneksi database
include 'config/db_login.php';
include 'config/db_data.php';

// ── Ambil & validasi parameter tanggal ──────────────────────────────────────
$start_date = isset($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-01');
$end_date   = isset($_POST['end_date'])   ? $_POST['end_date']   : date('Y-m-d');

function validateDate($date, $format = 'Y-m-d') {
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

if (!validateDate($start_date) || !validateDate($end_date)) {
    $start_date = date('Y-m-01');
    $end_date   = date('Y-m-d');
}

if ($start_date > $end_date) {
    $tmp        = $start_date;
    $start_date = $end_date;
    $end_date   = $tmp;
}

$start_date = $conn_sik->real_escape_string($start_date);
$end_date   = $conn_sik->real_escape_string($end_date);

// ── Fungsi: data kunjungan rawat jalan per poliklinik ────────────────────────
function getData($conn, $start_date, $end_date) {
    $query = "SELECT 
        IFNULL(poliklinik.nm_poli, 'TOTAL KESELURUHAN') AS nama_poliklinik,
        COUNT(CASE WHEN reg_periksa.stts_daftar = 'Baru' THEN 1 END) AS pasien_baru,
        COUNT(CASE WHEN reg_periksa.stts_daftar = 'Lama' THEN 1 END) AS pasien_lama,
        COUNT(reg_periksa.no_rawat) AS jumlah_kunjungan,
        CASE 
            WHEN poliklinik.nm_poli IS NULL THEN 'TOTAL'
            ELSE 'PER POLI' 
        END AS tipe_data
    FROM 
        poliklinik
    LEFT JOIN 
        reg_periksa 
        ON reg_periksa.kd_poli = poliklinik.kd_poli 
        AND reg_periksa.status_lanjut = 'Ralan'
        AND reg_periksa.tgl_registrasi BETWEEN '$start_date' AND '$end_date'
    WHERE
        poliklinik.kd_poli IN (
            'IGDK','U0010','U0018','U0044','U0107',
            'U0020','U0004','U0016','U0009','U0003',
            'U0011','U0005','U0001','U0021','U0012',
            'U0015','U0002','U0006','U0007','U0017',
            'U0053','U0035','U0040','U0068','U0049'
        )
    GROUP BY 
        poliklinik.nm_poli WITH ROLLUP";

    return $conn->query($query);
}

// ── Fungsi: data kunjungan rawat inap (BETWEEN) ──────────────────────────────
function getRanapData($conn, $start_date, $end_date) {
    $query = "SELECT 
        COUNT(*) AS jumlah_kunjungan_ranap,
        SUM(CASE WHEN reg_periksa.stts_daftar = 'Baru' THEN 1 ELSE 0 END) AS pasien_baru,
        SUM(CASE WHEN reg_periksa.stts_daftar = 'Lama' THEN 1 ELSE 0 END) AS pasien_lama,
        SUM(CASE WHEN pasien.jk = 'L' THEN 1 ELSE 0 END) AS laki_laki,
        SUM(CASE WHEN pasien.jk = 'P' THEN 1 ELSE 0 END) AS perempuan
    FROM 
        reg_periksa 
        INNER JOIN kamar_inap ON reg_periksa.no_rawat = kamar_inap.no_rawat
        INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
    WHERE 
        reg_periksa.status_lanjut = 'Ranap'
        AND reg_periksa.stts <> 'Batal'
        AND kamar_inap.stts_pulang <> 'Pindah Kamar'
        AND reg_periksa.tgl_registrasi BETWEEN '$start_date' AND '$end_date'";

    return $conn->query($query);
}

// ── Fungsi: chart jenis bayar ─────────────────────────────────────
function getChartJenisBayar($conn, $start_date, $end_date) {

    $query = "SELECT
        penjab.png_jawab AS jenis_bayar,

        SUM(
            CASE 
                WHEN reg_periksa.status_lanjut = 'Ralan' 
                THEN 1 ELSE 0 
            END
        ) AS rawat_jalan,

        SUM(
            CASE 
                WHEN reg_periksa.status_lanjut = 'Ranap' 
                THEN 1 ELSE 0 
            END
        ) AS rawat_inap

    FROM reg_periksa

    INNER JOIN penjab 
        ON reg_periksa.kd_pj = penjab.kd_pj

    WHERE
        reg_periksa.stts <> 'Batal'
        AND reg_periksa.tgl_registrasi 
            BETWEEN '$start_date' AND '$end_date'

    GROUP BY penjab.png_jawab
    ORDER BY rawat_jalan DESC";

    return $conn->query($query);
}

// ── Fungsi: hitung BOR ─────────────────────────────────────────────
function getBOR($conn, $start_date, $end_date) {

    // Hitung jumlah hari periode
    $start = new DateTime($start_date);
    $end   = new DateTime($end_date);

    $jumlah_hari_periode = $start->diff($end)->days + 1;

    // Total hari rawat
    $query = "SELECT 
        SUM(kamar_inap.lama) AS total_lama
    FROM kamar_inap
    INNER JOIN kamar 
        ON kamar_inap.kd_kamar = kamar.kd_kamar
    WHERE DATE(kamar_inap.tgl_masuk)
        BETWEEN '$start_date' AND '$end_date'";

    $result = $conn->query($query);

    $total_lama_rawat = 0;

    if ($result && $row = $result->fetch_assoc()) {

        $total_lama_rawat = (float)$row['total_lama'];
    }

    // Jumlah tempat tidur / kamar aktif
    $jumlah_kamar = 66;

    // Hindari pembagian nol
    if ($jumlah_hari_periode <= 0 || $jumlah_kamar <= 0) {
        return 0;
    }

    // Rumus BOR
    $bor = (
        $total_lama_rawat /
        ($jumlah_kamar * $jumlah_hari_periode)
    ) * 100;

    return number_format($bor, 1);
}

// ── Fungsi: Top 5 jenis bayar ─────────────────────────────────────
function getTopJenisBayar($conn, $start_date, $end_date, $status_lanjut) {

    $query = "SELECT

        penjab.png_jawab AS jenis_bayar,
        COUNT(reg_periksa.no_rawat) AS total

    FROM reg_periksa

    INNER JOIN penjab
        ON reg_periksa.kd_pj = penjab.kd_pj

    WHERE reg_periksa.stts <> 'Batal'
        AND reg_periksa.status_lanjut = '$status_lanjut'
        AND reg_periksa.tgl_registrasi
            BETWEEN '$start_date' AND '$end_date'

    GROUP BY penjab.png_jawab

    ORDER BY total DESC

    LIMIT 5";

    return $conn->query($query);
}

// ── Fungsi: total pemasukan rawat jalan ──────────────────────────────────────
function getTotalPemasukan($conn, $start_date, $end_date) {
    $query = "SELECT 
        SUM(detail_nota_jalan.besar_bayar) AS total_pemasukan
    FROM 
        nota_jalan
    INNER JOIN 
        reg_periksa ON nota_jalan.no_rawat = reg_periksa.no_rawat
    INNER JOIN 
        pasien ON pasien.no_rkm_medis = reg_periksa.no_rkm_medis
    INNER JOIN 
        detail_nota_jalan ON detail_nota_jalan.no_rawat = reg_periksa.no_rawat
    WHERE 
        DATE(nota_jalan.tanggal) BETWEEN '$start_date' AND '$end_date'";

    $result = $conn->query($query);
    if ($result && $row = $result->fetch_assoc()) {
        return $row['total_pemasukan'] ?? 0;
    }
    return 0;
}

// ── Eksekusi semua query ─────────────────────────────────────────────────────
$queryDataTabel  = getData($conn_sik, $start_date, $end_date);
$queryRanap      = getRanapData($conn_sik, $start_date, $end_date);
$queryJenisBayar = getChartJenisBayar($conn_sik, $start_date, $end_date);
$queryTopRalan = getTopJenisBayar(
    $conn_sik,
    $start_date,
    $end_date,
    'Ralan'
);

$queryTopRanap = getTopJenisBayar(
    $conn_sik,
    $start_date,
    $end_date,
    'Ranap'
);
$bor = getBOR($conn_sik, $start_date, $end_date);
$total_pemasukan = getTotalPemasukan($conn_sik, $start_date, $end_date);

// ── Proses hasil rawat jalan ─────────────────────────────────────────────────
$jumlahPasien    = 0;
$pasienBaru      = 0;
$pasienLama      = 0;
$data_poliklinik = [];
$total_baru      = 0;
$total_lama      = 0;

if ($queryDataTabel) {
    while ($row = $queryDataTabel->fetch_assoc()) {
        if ($row['tipe_data'] === 'TOTAL') {
            $jumlahPasien = (int) $row['jumlah_kunjungan'];
            $pasienBaru   = (int) $row['pasien_baru'];
            $pasienLama   = (int) $row['pasien_lama'];
        } else {
            $data_poliklinik[] = $row;
            $total_baru += (int) $row['pasien_baru'];
            $total_lama += (int) $row['pasien_lama'];
        }
    }
}

// ── Proses hasil rawat inap ──────────────────────────────────────────────────
$jumlahPasienRanap = 0;
$ranapBaru         = 0;
$ranapLama         = 0;
$ranapLakiLaki     = 0;
$ranapPerempuan    = 0;

if ($queryRanap && $rowRanap = $queryRanap->fetch_assoc()) {
    $jumlahPasienRanap = (int) ($rowRanap['jumlah_kunjungan_ranap'] ?? 0);
    $ranapBaru         = (int) ($rowRanap['pasien_baru']            ?? 0);
    $ranapLama         = (int) ($rowRanap['pasien_lama']            ?? 0);
    $ranapLakiLaki     = (int) ($rowRanap['laki_laki']              ?? 0);
    $ranapPerempuan    = (int) ($rowRanap['perempuan']               ?? 0);
}
// ──
//  Data chart jenis bayar ──────────────────────────────────────
$labelJenisBayar = [];
$dataRalan       = [];
$dataRanap       = [];

if ($queryJenisBayar) {
    while ($row = $queryJenisBayar->fetch_assoc()) {

        $labelJenisBayar[] = $row['jenis_bayar'];
        $dataRalan[]       = (int)$row['rawat_jalan'];
        $dataRanap[]       = (int)$row['rawat_inap'];
    }
}
// ── Data distribusi umur (dummy) ─────────────────────────────────────────────
$dataPoints = [
    ["y" => 35, "name" => "0-12 Tahun",  "color" => "#77BEF0"],
    ["y" => 25, "name" => "13-19 Tahun", "color" => "#FFCB61"],
    ["y" => 20, "name" => "20-30 Tahun", "color" => "#FF894F"],
    ["y" => 12, "name" => "31-45 Tahun", "color" => "#EA5B6F"],
    ["y" => 8,  "name" => "46-60 Tahun", "color" => "#F68537"],
    ["y" => 5,  "name" => ">60 Tahun",   "color" => "#4BC0C0"]
];

if (empty($dataPoints)) {
    $dataPoints = [["y" => 1, "name" => "Tidak ada data", "color" => "#CCCCCC"]];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php include 'include/head.php' ?>
  <link href="https://fonts.googleapis.com/css2?family=Poppins&display=swap" rel="stylesheet">
  <title>RSDM</title>
</head>

<script>
let startDate = '<?= $start_date ?>';
let endDate   = '<?= $end_date ?>';

function updateDashboard() {
  fetch(`api_dashboard.php?start_date=${startDate}&end_date=${endDate}`)
    .then(response => response.json())
    .then(data => {
      // Update stat boxes
      const boxes = document.querySelectorAll('.info-box-number');
      if (boxes[0]) boxes[0].innerText = 'Rp ' + formatNumber(data.total_pemasukan);
      if (boxes[1]) boxes[1].innerText = data.jumlahPasien;
      if (boxes[2]) boxes[2].innerText = data.pasienBaru;
      if (boxes[3]) boxes[3].innerText = data.pasienLama;

      // Update stat ranap
      const elRanap = document.getElementById('stat-ranap');
      if (elRanap) elRanap.innerText = data.jumlahPasienRanap;

      // Update tabel poliklinik
      updateTabelPoli(data.data_poliklinik, data.total_baru, data.total_lama);

      updateCharts(data);
    })
    .catch(err => console.error('Gagal fetch data:', err));
}

function formatNumber(num) {
  return new Intl.NumberFormat('id-ID').format(num);
}

function updateTabelPoli(rows, totalBaru, totalLama) {
  const tbody = document.getElementById('tbody-poli');
  if (!tbody || !rows) return;

  let html = '';
  rows.forEach((row, i) => {
    html += `<tr>
      <td>${i + 1}</td>
      <td>${row.nama_poliklinik}</td>
      <td>${row.pasien_baru}</td>
      <td>${row.pasien_lama}</td>
      <td>${row.jumlah_kunjungan}</td>
    </tr>`;
  });
  html += `<tr class="font-weight-bold bg-light">
    <td colspan="2">TOTAL</td>
    <td>${totalBaru}</td>
    <td>${totalLama}</td>
    <td>${totalBaru + totalLama}</td>
  </tr>`;
  tbody.innerHTML = html;
}

function updateCharts(data) {
  console.log("Data baru diterima:", data);
}

// Polling setiap 5 detik
setInterval(updateDashboard, 5000);
updateDashboard();
</script>

<body class="hold-transition sidebar-mini" style="font-family:'Poppins', sans-serif">
<div class="wrapper">

  <!-- Navbar -->
  <nav class="main-header navbar navbar-expand" style="background: #000000;">
    <ul class="navbar-nav">
      <li class="nav-item">
        <a class="nav-link" data-widget="pushmenu" href="#" role="button">
          <i class="fas fa-bars" style="color:#FFFFFF;"></i>
        </a>
      </li>
    </ul>
  </nav>

  <!-- Main Sidebar -->
  <aside class="main-sidebar elevation-4" style="background: #000000;">
    <nav class="navbar">
      <div class="container-fluid p-2">
        <img src="img/rsdm2.png" alt="Logo" width="200" class="d-inline-block align-text-top mt-2">
      </div>
    </nav>
    <div class="sidebar">
      <div class="user-panel mt-3 pb-3 mb-3 d-flex">
        <div class="image">
          <img src="dist/img/user2-160x160.jpg" class="img-circle elevation-2 mt-2" alt="User Image">
        </div>
        <div class="info">
          <p class="d-block text-white mb-0"><?php echo $_SESSION['user']; ?></p>
          <p class="d-block text-white mb-0"><?php echo $_SESSION['user_type']; ?></p>
        </div>
      </div>
      <?php include 'include/sidebar.php' ?>
    </div>
  </aside>

  <!-- Content Wrapper -->
  <div class="content-wrapper">
    <div class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-8">
            <h1 class="m-0 fw-bold">DASHBOARD KUNJUNGAN PASIEN RS DAAN MOGOT</h1>
          </div>
          <div class="col-sm-4">
            <ol class="breadcrumb float-sm-right">
              <li class="breadcrumb-item"><a href="#">Home</a></li>
              <li class="breadcrumb-item active">Dashboard RSDM</li>
            </ol>
          </div>
        </div>
      </div>
    </div>

    <!-- Main content -->
    <div class="content">
      <div class="container-fluid">

        <!-- ── Filter Form ──────────────────────────────────────────────── -->
        <div class="row">
          <div class="col-12 p-4">
            <form id="filter-form" class="form-inline" method="POST">
              <label class="mr-2 font-weight-bold">Periode:</label>
              <input
                type="date"
                id="start_date"
                name="start_date"
                class="form-control mr-2 shadow"
                value="<?php echo htmlspecialchars($start_date); ?>"
                max="<?php echo date('Y-m-d'); ?>">
              <span class="mr-2 font-weight-bold">s/d</span>
              <input
                type="date"
                id="end_date"
                name="end_date"
                class="form-control mr-2 shadow"
                value="<?php echo htmlspecialchars($end_date); ?>"
                max="<?php echo date('Y-m-d'); ?>">
              <button type="submit" class="btn btn-info shadow text-light">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor"
                  class="bi bi-arrow-right-circle" viewBox="0 0 16 16">
                  <path fill-rule="evenodd" d="M15 8a.5.5 0 0 0-.5-.5H2.707l3.147-3.146a.5.5 
                  1 0-.708-.708l-4 4a.5.5 0 0 0 0 .708l4 4a.5.5 0 0 0 .708-.708L2.707 
                  8.5H14.5A.5.5 0 0 0 15 8"/>
                </svg>
                Filter
              </button>
            </form>
            <small class="text-muted mt-1 d-block">
              Menampilkan data:
              <strong><?php echo date('d M Y', strtotime($start_date)); ?></strong>
              &mdash;
              <strong><?php echo date('d M Y', strtotime($end_date)); ?></strong>
            </small>
          </div>
        </div>

        <!-- ── Stat Boxes ───────────────────────────────────────────────── -->
        <div class="row mb-2">
          <div class="col-lg-4 col-6">
            <div class="small-box bg-info">
              <div class="inner text-center">
                <p class="text-bold">Pengunjung Poli</p>
                <h4><span><?= $jumlahPasien ?></span> Pasien</h4>
              </div>
            </div>
          </div>
          <div class="col-lg-4 col-6">
            <div class="small-box bg-success">
              <div class="inner text-center">
                <p class="text-bold">Rawat Inap</p>
                <h4><span id="stat-ranap"><?= $jumlahPasienRanap ?></span> Pasien</h4>
              </div>
            </div>
          </div>
          <div class="col-lg-4 col-6">
            <div class="small-box bg-danger">
              <div class="inner text-center">
                <p class="text-bold">BOR</p>
                <h4><span><?= $bor ?></span> %</h4>
              </div>
            </div>
          </div>
        
        <!-- ── Chart Row ─────────────────────────────────────────────────── -->
        <div class="row mt-3">
          <!-- Tambahkan chart di sini -->

            <div class="col-md-12">
              <div class="card shadow-sm">

                <div class="card-header">
                  <h5 class="card-title">
                    <i class="fas fa-chart-bar mr-2"></i>
                    Grafik Jenis Bayar Rawat Jalan & Rawat Inap
                  </h5>
                </div>

                <div class="card-body">
                  <canvas id="chartJenisBayar" height="350"></canvas>
                </div>
                <div class="row mt-4">

    <!-- TOP 5 RAWAT JALAN -->
    <div class="col-md-6">

        <div class="card border-primary shadow-sm">

            <div class="card-header bg-primary text-white">

                <h6 class="mb-0">
                    <i class="fas fa-trophy mr-2"></i>
                    5 Besar Jenis Bayar Rawat Jalan
                </h6>

            </div>

            <div class="card-body p-0">

                <table class="table table-striped mb-0">

                    <thead>

                        <tr>

                            <th width="50">#</th>
                            <th>Jenis Bayar</th>
                            <th>Total</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php
                        $no = 1;

                        while ($row = $queryTopRalan->fetch_assoc()):
                        ?>

                        <tr>

                            <td><?= $no++ ?></td>

                            <td>
                                <?= htmlspecialchars($row['jenis_bayar']) ?>
                            </td>

                            <td>
                                <?= number_format($row['total']) ?>
                            </td>

                        </tr>

                        <?php endwhile; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

    <!-- TOP 5 RAWAT INAP -->
    <div class="col-md-6">

        <div class="card border-danger shadow-sm">

            <div class="card-header bg-danger text-white">

                <h6 class="mb-0">
                    <i class="fas fa-bed mr-2"></i>
                    5 Besar Jenis Bayar Rawat Inap
                </h6>

            </div>

            <div class="card-body p-0">

                <table class="table table-striped mb-0">

                    <thead>

                        <tr>

                            <th width="50">#</th>
                            <th>Jenis Bayar</th>
                            <th>Total</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php
                        $no = 1;

                        while ($row = $queryTopRanap->fetch_assoc()):
                        ?>

                        <tr>

                            <td><?= $no++ ?></td>

                            <td>
                                <?= htmlspecialchars($row['jenis_bayar']) ?>
                            </td>

                            <td>
                                <?= number_format($row['total']) ?>
                            </td>

                        </tr>

                        <?php endwhile; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

              </div>
            </div>
        </div>
        <!-- ── Tabel Kunjungan Per Poliklinik ───────────────────────────── -->
        <!-- <div class="row">
          <div class="col-12">
            <div class="card shadow-sm">
              <div class="card-header">
                <h5 class="card-title mb-0">
                  <i class="fas fa-table mr-2"></i>Kunjungan Per Poliklinik
                </h5>
              </div>
              <div class="card-body p-0">
                <div class="table-responsive">
                  <table class="table table-bordered table-striped table-hover mb-0">
                    <thead class="thead-dark">
                      <tr>
                        <th width="50">#</th>
                        <th>Poliklinik</th>
                        <th>Pasien Baru</th>
                        <th>Pasien Lama</th>
                        <th>Total Kunjungan</th>
                      </tr>
                    </thead>
                    <tbody id="tbody-poli">
                      <?php if (!empty($data_poliklinik)): ?>
                        <?php foreach ($data_poliklinik as $i => $row): ?>
                        <tr>
                          <td><?= $i + 1 ?></td>
                          <td><?= htmlspecialchars($row['nama_poliklinik']) ?></td>
                          <td><?= (int) $row['pasien_baru'] ?></td>
                          <td><?= (int) $row['pasien_lama'] ?></td>
                          <td><?= (int) $row['jumlah_kunjungan'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr class="font-weight-bold bg-light">
                          <td colspan="2">TOTAL</td>
                          <td><?= $total_baru ?></td>
                          <td><?= $total_lama ?></td>
                          <td><?= $jumlahPasien ?></td>
                        </tr>
                      <?php else: ?>
                        <tr>
                          <td colspan="5" class="text-center text-muted">
                            Tidak ada data untuk periode ini.
                          </td>
                        </tr>
                      <?php endif; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        </div> -->


      </div>
    </div>
  </div>

  <aside class="control-sidebar control-sidebar-dark"></aside>
</div>

<?php include 'include/footer.php' ?>

<script src="plugins/jquery/jquery.min.js"></script>
<script src="plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="plugins/overlayScrollbars/js/jquery.overlayScrollbars.min.js"></script>
<script src="dist/js/adminlte.js"></script>
<script src="plugins/jquery-mousewheel/jquery.mousewheel.js"></script>
<script src="plugins/raphael/raphael.min.js"></script>
<script src="plugins/jquery-mapael/jquery.mapael.min.js"></script>
<script src="plugins/jquery-mapael/maps/usa_states.min.js"></script>
<script src="plugins/chart.js/Chart.min.js"></script>
<script src="dist/js/demo.js"></script>
<script src="dist/js/pages/dashboard2.js"></script>
<script>
const ctxJenisBayar = document.getElementById('chartJenisBayar');

new Chart(ctxJenisBayar, {
    type: 'bar',
    data: {
        labels: <?= json_encode($labelJenisBayar); ?>,
        datasets: [
            {
                label: 'Rawat Jalan',
                data: <?= json_encode($dataRalan); ?>,
                backgroundColor: '#36A2EB'
            },
            {
                label: 'Rawat Inap',
                data: <?= json_encode($dataRanap); ?>,
                backgroundColor: '#FF6384'
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                position: 'top'
            },
            title: {
                display: true,
                text: 'Grafik Jenis Bayar'
            }
        },

        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    precision: 0
                }
            }
        }
    }
});
</script>

<script>
document.getElementById('filter-form').addEventListener('submit', function(e) {
  const start = document.getElementById('start_date').value;
  const end   = document.getElementById('end_date').value;
  if (!start || !end) {
    e.preventDefault();
    alert('Harap isi tanggal awal dan tanggal akhir.');
    return;
  }
  if (start > end) {
    e.preventDefault();
    alert('Tanggal awal tidak boleh lebih besar dari tanggal akhir.');
  }
});
</script>

</body>
</html>