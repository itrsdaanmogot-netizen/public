<?php
session_start();
if (!isset($_SESSION['user'])) {
    header("Location: login.php"); // otewe ke login jika user belum login
    exit();
}

// Koneksi database
include 'config/db_login.php';
include 'config/db_data.php'; 

// Filter Tanggal
$start_date = isset($_POST['start_date']) ? $_POST['start_date'] : '2024-05-01';
$end_date = isset($_POST['end_date']) ? $_POST['end_date'] : '2024-05-31';

// Pastikan tanggal valid
function validateDate($date, $format = 'Y-m-d') {
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

if (!validateDate($start_date) || !validateDate($end_date)) {
    $start_date = date('Y-m-d');
    $end_date = date('Y-m-d');
}

// Sanitasi input tanggal
$start_date = $conn_sik->real_escape_string($start_date);
$end_date = $conn_sik->real_escape_string($end_date);

function getData($conn, $table, $start_date, $end_date) {
    $query = "SELECT 
        COUNT(*) AS jumlah_data,
        COUNT(DISTINCT CASE WHEN grouped_data.no_rawat IN (SELECT no_rawat FROM $table) THEN grouped_data.no_rawat END) AS jumlah_lengkap,
        COUNT(DISTINCT CASE WHEN grouped_data.no_rawat NOT IN (SELECT no_rawat FROM $table) THEN grouped_data.no_rawat END) AS jumlah_tidak_lengkap
    FROM (
        SELECT 
            rp.no_rawat,
            MAX(CASE WHEN op.no_rawat IS NOT NULL THEN 'Bedah' ELSE 'Non Bedah' END) AS jenis,
            MAX(CASE WHEN p.umur > 13 THEN 'Dewasa' ELSE 'Anak' END) AS kategori
        FROM 
            reg_periksa rp
        INNER JOIN 
            pasien p ON rp.no_rkm_medis = p.no_rkm_medis
        INNER JOIN
            kamar_inap ki ON rp.no_rawat = ki.no_rawat
        LEFT JOIN
            operasi op ON rp.no_rawat = op.no_rawat
        WHERE 
            rp.tgl_registrasi BETWEEN '$start_date' AND '$end_date'
            AND rp.kd_poli = 'IGDK' 
            AND rp.status_lanjut = 'Ranap'
        GROUP BY 
            rp.no_rawat
        HAVING 
            jenis = 'Non Bedah' AND kategori = 'Dewasa'
    ) AS grouped_data";
    
    return $conn->query($query);
}

$resultPasienTriase = getData($conn_sik, 'data_triase_igd', $start_date, $end_date);
$resultPenilaianAwalKepIgd = getData($conn_sik, 'penilaian_awal_keperawatan_igd', $start_date, $end_date);
$resultPenilaianAwalMedIgd = getData($conn_sik, 'penilaian_medis_igd', $start_date, $end_date);
$resultPemeriksaanRalan = getData($conn_sik, 'pemeriksaan_ralan', $start_date, $end_date);
$resultpenilaianAwalRanap = getData($conn_sik, 'penilaian_awal_keperawatan_ranap', $start_date, $end_date);
$resultpenilaianMedRanap = getData($conn_sik, 'penilaian_medis_ranap', $start_date, $end_date);
$resultPemeriksaanRanap = getData($conn_sik, 'pemeriksaan_ranap', $start_date, $end_date);
$resultCatatanKepRanap = getData($conn_sik, 'catatan_keperawatan_ranap', $start_date, $end_date);
$resultPenilaianRjDewasa = getData($conn_sik, 'penilaian_lanjutan_resiko_jatuh_dewasa', $start_date, $end_date); 
$resultPemantauanEws = getData($conn_sik, 'pemantauan_pews_dewasa', $start_date, $end_date); 
$resultTfPasienAr = getData($conn_sik, 'transfer_pasien_antar_ruang', $start_date, $end_date);
$resultDiagnosaPenyakit =  getData($conn_sik, 'diagnosa_pasien', $start_date, $end_date);
$resultResume =  getData($conn_sik, 'resume_pasien_ranap', $start_date, $end_date);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php include 'include/head.php' ?>
  <title>Cek Rekam Medik Elektronik</title>
  <style type="text/css">
   table,th, td{
   border: 1px solid black;
   border-collapse: collapse; }
   table{ width: 30%; }
   th, td{ text-align:center; }
  </style>
</head>

<body class="hold-transition sidebar-mini" style="font-family:'Poppins', sans-serif">
<div class="wrapper">
  <!-- Navbar -->
  <nav class="main-header navbar navbar-expand" style="background: #BAD8B6;">
    <!-- Left navbar links -->
    <ul class="navbar-nav">
      <li class="nav-item">
        <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars" style="color:#092C4C;"></i></a>
      </li>
      <li class="nav-item d-none d-sm-inline-block">
        <a href="#" class="nav-link" style="color:#092C4C;">MENU</a>
      </li>
    </ul>
  </nav>
  <!-- /.navbar -->

  <!-- Main Sidebar Container -->
  <aside class="main-sidebar elevation-4" style="background: #0E2030;">
    <!-- Brand Logo -->
    <nav class="navbar">
      <div class="container-fluid p-2">
          <img src="img/RSDM.png" alt="Logo" width="220" class="d-inline-block align-text-top mt-2">
      </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar">
      <!-- Sidebar user panel -->
      <div class="user-panel mt-3 pb-3 mb-3 d-flex">
        <div class="image">
          <img src="dist/img/user2-160x160.jpg" class="img-circle elevation-2 mt-2" alt="User Image">
        </div>
        <div class="info">
          <p class="d-block text-white mb-0"><?php echo $_SESSION['user'];?></p>
          <p class="d-block text-white mb-0"><?php echo $_SESSION['user_type'];?></p>
        </div>
      </div>

      <!-- Sidebar Menu -->
      <?php include 'include/sidebar.php' ?>
      <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
  </aside>

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <div class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-8">
            <h1 class="m-0 fw-bold">REKAPITULASI KELENGKAPAN INDIKATOR ITEM DATA REKAM MEDIS ELEKTRONIK RAWAT INAP</h1>
            <h3 class="m-0 text-danger">Pasien Dewasa kategori Non Bedah</h3>
          </div><!-- /.col -->
          <div class="col-sm-2">
            <ol class="breadcrumb float-sm-right">
              <li class="breadcrumb-item"><a href="#">Home</a></li>
              <li class="breadcrumb-item active">Dashboard</li>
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
          <div class="col-8 p-4">
              <form id="filter-form" class="form-inline" method="POST">
                  <label for="start_date" class="mr-2">Tanggal Mulai:</label> <br>
                  <input type="date" id="start_date" class="form-control mr-2 shadow" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                  <label for="end_date" class="mr-2">Sampai Tanggal:</label>
                  <input type="date" id="end_date" class="form-control mr-2 shadow" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                  <button type="submit" class="btn btn-info shadow text-light">
                  <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-right-circle" viewBox="0 0 16 16">
                  <path fill-rule="evenodd" d="M15 8a.5.5 0 0 0-.5-.5H2.707l3.147-3.146a.5.5 0 1 0-.708-.708l-4 4a.5.5 0 0 0 0 .708l4 4a.5.5 0 0 0 .708-.708L2.707 8.5H14.5A.5.5 0 0 0 15 8"/>
                  </svg></button>
              </form>             
          </div>
        </div>

        <div class="row">
        <table class="table table-danger table-striped" id="mauexport">
          <thead>
          <tr class="text-center"> 
                <th rowspan="2">No</th> 
                <th rowspan="2">Indikator Item Analisis</th> 
                <th rowspan="2">Jumlah Pasien</th> 
                <th colspan="3">Jumlah Nilai Aspek Penilaian</th> 
                <th colspan="3">Presentase Nilai Aspek Penilaian</th> 
            </tr> 
            <tr class="text-center"> 
                <th>Identifikasi Pasien</th> 
                <th>Laporan Penting</th> 
                <th>Autentikasi</th> 
                <th>Identifikasi Pasien</th> 
                <th>Laporan Penting</th> 
                <th>Autentikasi</th> 
            </tr>
          </thead>
          <tbody>

          <tr> 
                <td class="text-center">1</td> 
                <td>Triase</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">200</td> 
                <td class="text-center">210</td> 
                <td class="text-center">100%</td> 
                <td class="text-center">95%</td> 
                <td class="text-center">100%</td> 
            </tr> 
            <tr> 
                <td class="text-center">2</td> 
                <td>Penilaian Awal Keperawatan IGD</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">203</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">97%</td> 
                <td class="text-center">100%</td> 
            </tr> 
            <tr> 
                <td class="text-center">3</td> 
                <td>Penilaian Awal Medis IGD</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">209</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">100%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">4</td> 
                <td>Pemeriksaan Rawat Jalan</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">205</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">98%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">5</td> 
                <td>Penilaian Awal Keperawatan Rawat Inap Umum</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">199</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">95%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">6</td> 
                <td>Penilaian Awal Medis Rawat Inap Umum</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">198</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">94%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">7</td> 
                <td>Pemeriksaan Rawat Inap</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">200</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">95%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">8</td> 
                <td>Catatan Keperawatab Rawat Inap</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">203</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">97%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">9</td> 
                <td>Penilaian Lanjutan Risiko Jatuh Dewasa</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">208</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">99%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">10</td> 
                <td>Pemantauan EWS Dewasa</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">206</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">98%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">11</td> 
                <td>Transfer Pasien Antar Ruangan</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">100%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">12</td> 
                <td>Diagnosa Penyakit</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">203</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">97%</td> 
                <td class="text-center">100%</td> 
            </tr>
            <tr> 
                <td class="text-center">13</td> 
                <td>Resume Pasien</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td> 
                <td class="text-center">210</td>
                <td class="text-center">100%</td> 
                <td class="text-center">100%</td> 
                <td class="text-center">100%</td> 
            </tr>
        </table>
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

<?php include 'include/footer.php'?>

</body>
</html>
