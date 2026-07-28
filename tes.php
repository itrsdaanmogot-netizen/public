<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

// Koneksi database
include 'config/db_login.php';
include 'config/db_data.php'; 

// Inisialisasi filter bulan
$filter_bulan = isset($_POST['filter_month']) ? $_POST['filter_month'] : date('Y-m');
$filter_bulan = $conn_sik->real_escape_string($filter_bulan);

// Set tanggal berdasarkan filter bulan
$start_date = date('Y-m-01', strtotime($filter_bulan));
$end_date = date('Y-m-t', strtotime($filter_bulan));

// Validasi tanggal
function validateDate($date, $format = 'Y-m-d') {
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

if (!validateDate($start_date) || !validateDate($end_date)) {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-t');
}

// Sanitasi input tanggal
$start_date = $conn_sik->real_escape_string($start_date);
$end_date = $conn_sik->real_escape_string($end_date);

function getData($conn, $filter_bulan) {
    $query ="SELECT 
        COUNT(*) AS total_pasien,
        SUM(CASE WHEN reg_periksa.stts_daftar = 'Baru' THEN 1 ELSE 0 END) AS pasien_baru,
        SUM(CASE WHEN reg_periksa.stts_daftar = 'Lama' THEN 1 ELSE 0 END) AS pasien_lama
    FROM 
        reg_periksa 
        INNER JOIN kamar_inap ON reg_periksa.no_rawat = kamar_inap.no_rawat
    WHERE 
        reg_periksa.status_lanjut = 'Ranap'
        AND reg_periksa.stts <> 'Batal' 
        AND kamar_inap.stts_pulang <> 'Pindah Kamar'
        -- AND reg_periksa.tgl_registrasi BETWEEN '2025-05-01' AND '2025-05-31'
    AND DATE_FORMAT(reg_periksa.tgl_registrasi, '%Y-%m') = '$filter_bulan'";
  
  return $conn->query($query);
}

function getTotalPemasukan($conn, $filter_bulan) {
    $query = "SELECT 
    SUM(detail_nota_inap.besar_bayar) AS total_pemasukan 
FROM 
    nota_inap 
    INNER JOIN reg_periksa ON nota_inap.no_rawat = reg_periksa.no_rawat 
    INNER JOIN pasien ON pasien.no_rkm_medis = reg_periksa.no_rkm_medis 
    INNER JOIN detail_nota_inap ON detail_nota_inap.no_rawat = nota_inap.no_rawat 
WHERE 
    DATE_FORMAT(nota_inap.tanggal, '%Y-%m') = '$filter_bulan'";
    $result = $conn->query($query);
    if ($result && $row = $result->fetch_assoc()) {
        return $row['total_pemasukan'] ?? 0;
    }
    return 0;
}

// Eksekusi query jumlah poli
$queryDataTabel = getData($conn_sik, $filter_bulan);
$total_pemasukan = getTotalPemasukan($conn_sik, $filter_bulan);

// Inisialisasi variabel

$jumlahPasien = 0;
$pasienBaru = 0;
$pasienLama = 0;
$data_poliklinik = [];
$total_baru = 0;
$total_lama = 0;

if ($queryDataTabel && $row = $queryDataTabel->fetch_assoc()) {
    $jumlahPasien = $row['total_pasien'];
    $pasienBaru = $row['pasien_baru'];
    $pasienLama = $row['pasien_lama'];
}


$query = "SELECT kamar.kelas, COUNT(*) AS jumlah
    FROM kamar_inap
    INNER JOIN reg_periksa ON kamar_inap.no_rawat = reg_periksa.no_rawat
    INNER JOIN pasien ON reg_periksa.no_rkm_medis = pasien.no_rkm_medis
    INNER JOIN kamar ON kamar_inap.kd_kamar = kamar.kd_kamar
    INNER JOIN bangsal ON kamar.kd_bangsal = bangsal.kd_bangsal
    WHERE DATE_FORMAT(kamar_inap.tgl_masuk, '%Y-%m') = '$filter_bulan'
    GROUP BY kamar.kelas";
$result = $conn_sik->query($query); 
$dataPoints = [];
while ($row = mysqli_fetch_assoc($result)) {
    $dataPoints[] = [
        "y" => (int)$row['jumlah'],
        "name" => $row['kelas']
    ];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php include 'include/head.php' ?>
  <title>RSDM</title>
</head>

<script>
let currentMonth = '<?= $filter_bulan ?>';

function updateDashboard() {
  fetch(`api_dashboard.php?filter_month=${currentMonth}`)
    .then(response => response.json())
    .then(data => {
      // Update info boxes
      document.querySelector('.info-box-number:nth-of-type(1)').innerText = `Rp ${formatNumber(data.total_pemasukan)}`;
      document.querySelector('.info-box-number:nth-of-type(2)').innerText = data.jumlahPasien;
      document.querySelector('.info-box-number:nth-of-type(3)').innerText = data.pasienBaru;
      document.querySelector('.info-box-number:nth-of-type(4)').innerText = data.pasienLama;

      // Update chart data
      updateCharts(data);
    });
}

// Format angka (10000 -> 10.000)
function formatNumber(num) {
  return new Intl.NumberFormat('id-ID').format(num);
}

// Update chart dan plotly
function updateCharts(data) {
  // Implementasi update chart disesuaikan library yang dipakai
  console.log("Data baru diterima:", data);
}

// Polling setiap 5 detik
setInterval(updateDashboard, 5000);

// Jangan lupa panggil pertama kali
updateDashboard();
</script>

<body class="hold-transition sidebar-mini" style="font-family:'Poppins', sans-serif">
<div class="wrapper">

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <div class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1 class="m-0 fw-bold">KUNJUNGAN PASIEN RAWAT INAP</h1>
          </div><!-- /.col -->
          <div class="col-sm-6">
            <ol class="breadcrumb float-sm-right">
              <li class="breadcrumb-item"><a href="#">Home</a></li>
              <li class="breadcrumb-item active">Dashboard Kunjungan Pasien Ranap</li>
            </ol>
          </div><!-- /.col -->
        </div><!-- /.row -->
      </div><!-- /.container-fluid -->
    </div>
    <!-- /.content-header -->

    <!-- Main content -->
    <div class="content">
      <div class="container-fluid">

            <div class="row">         
                    <?php
                   
    // 1. Hitung total hari rawat inap selama bulan tersebut
    $queryHari = "SELECT SUM(kamar_inap.lama) AS total_lama
        FROM kamar_inap 
        INNER JOIN kamar ON kamar_inap.kd_kamar = kamar.kd_kamar
        WHERE DATE_FORMAT(kamar_inap.tgl_masuk, '%Y-%m') = '$filter_bulan'";
    $resultHari = $conn_sik->query($queryHari);
    $total_lama_rawat = 0;
    if ($resultHari && $rowHari = $resultHari->fetch_assoc()) {
        $total_lama_rawat = (float) $rowHari['total_lama'];
    }

    // 2. Hitung jumlah kamar aktif (manual)
    $jumlah_kamar = 129;

    // 3. Hitung jumlah hari dalam bulan tersebut
    $jumlah_hari_periode = (int) date('t', strtotime($filter_bulan)); // contoh: 30 untuk Juni

    // 4. Hitung BOR
    $bor = ($total_lama_rawat / ($jumlah_kamar * $jumlah_hari_periode)) * 100;
    $bor = number_format($bor, 1); // 1 angka di belakang koma
                    ?>
                    
                     <div class="row">
                        <div class="col-md-4">
                        <!-- Info Boxes Style 2 -->
                        <div class="info-box mb-3 bg-warning">
                        <span class="info-box-icon"><i class="fas fa-tag"></i></span>

                        <div class="info-box-content">
                            <span class="info-box-text">Jumlah Hari Perawatan</span>
                            <span class="info-box-number"><?= $total_lama_rawat ?> Hari</span>
                        </div>
                        <!-- /.info-box-content -->
                        </div>
                        <!-- /.info-box -->
                        <div class="info-box mb-3 bg-success">
                        <span class="info-box-icon"><i class="far fa-heart"></i></span>

                        <div class="info-box-content">
                            <span class="info-box-text">Mentions</span>
                            <span class="info-box-number"><?= $jumlah_kamar ?> Kamar</span>
                        </div>
                        <!-- /.info-box-content -->
                        </div>
                        <!-- /.info-box -->
                        <div class="info-box mb-3 bg-danger">
                        <span class="info-box-icon"><i class="fas fa-cloud-download-alt"></i></span>

                        <div class="info-box-content">
                            <span class="info-box-text">Jumlah Hari dalam Periode</span>
                            <span class="info-box-number"><?= $jumlah_hari_periode ?> Hari</span>
                        </div>
                        <!-- /.info-box-content -->
                        </div>
                        <!-- /.info-box -->
                        <div class="info-box mb-3 bg-info">
                        <span class="info-box-icon"><i class="far fa-comment"></i></span>

                        <div class="info-box-content">
                            <span class="info-box-text">Persentase BOR</span>
                            <span class="info-box-number"><?= $bor ?> %</span>
                        </div>
                        <!-- /.info-box-content -->
                        </div>
                        <!-- /.info-box -->
                    </div>
                </div>
            </div>  
      </div>
      <!-- /.container-fluid -->
    </div>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

  <!-- Control Sidebar -->
  <aside class="control-sidebar control-sidebar-dark">
    <!-- Control sidebar content goes here -->
  </aside>
  <!-- /.control-sidebar -->
</div>
<!-- ./wrapper -->

</body>
</html>
