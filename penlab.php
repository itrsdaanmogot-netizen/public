<?php
session_start();

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

include 'config/db_login.php';
include 'config/db_data.php';

$start_date = isset($_POST['start_date']) ? $_POST['start_date'] : date('Y-m-d');
$end_date   = isset($_POST['end_date']) ? $_POST['end_date'] : date('Y-m-d');

function validateDate($date, $format = 'Y-m-d')
{
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

if (!validateDate($start_date) || !validateDate($end_date)) {
    $start_date = date('Y-m-d');
    $end_date   = date('Y-m-d');
}

$dataQuery = "
SELECT
    rp.status_lanjut,
    jpl.nm_perawatan,
    COUNT(*) AS total_pemeriksaan
FROM periksa_lab pl
INNER JOIN detail_periksa_lab dpl
    ON pl.no_rawat = dpl.no_rawat
    AND pl.tgl_periksa = dpl.tgl_periksa
    AND pl.jam = dpl.jam
INNER JOIN jns_perawatan_lab jpl
    ON dpl.kd_jenis_prw = jpl.kd_jenis_prw
INNER JOIN reg_periksa rp
    ON pl.no_rawat = rp.no_rawat
WHERE pl.tgl_periksa BETWEEN '$start_date' AND '$end_date'
  AND rp.kd_pj IS NOT NULL
GROUP BY
    rp.status_lanjut,
    jpl.kd_jenis_prw,
    jpl.nm_perawatan
ORDER BY
    rp.status_lanjut,
    total_pemeriksaan DESC
";

$queryDataTabel = mysqli_query($conn_sik, $dataQuery);

if (!$queryDataTabel) {
    die("Error Query : " . mysqli_error($conn_sik));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <?php include 'include/head.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Poppins&display=swap" rel="stylesheet">
    <title>Dashboard Laboratorium</title>
</head>

<body class="hold-transition sidebar-mini" style="font-family:'Poppins',sans-serif;">

    <div class="wrapper">

        <!-- Navbar -->
        <nav class="main-header navbar navbar-expand" style="background:#000000;">
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" data-widget="pushmenu" href="#" role="button">
                        <i class="fas fa-bars" style="color:#FFFFFF;"></i>
                    </a>
                </li>
            </ul>
        </nav>

        <!-- Sidebar -->
        <aside class="main-sidebar elevation-4" style="background:#000000;">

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
                        <p class="d-block text-white mb-0">
                            <?php echo $_SESSION['user']; ?>
                        </p>

                        <p class="d-block text-white mb-0">
                            <?php echo $_SESSION['user_type']; ?>
                        </p>
                    </div>

                </div>

                <?php include 'include/sidebar.php'; ?>

            </div>

        </aside>

        <!-- Content Wrapper -->
        <div class="content-wrapper">

            <div class="content-header">

                <div class="container-fluid">

                    <div class="row mb-2">

                        <div class="col-sm-8">
                            <h1 class="m-0 fw-bold">
                                DATA KUNJUNGAN LABORATORIUM
                            </h1>
                        </div>

                        <div class="col-sm-4">

                            <ol class="breadcrumb float-sm-right">

                                <li class="breadcrumb-item">
                                    <a href="#">Home</a>
                                </li>

                                 <li class="breadcrumb-item">
                                    <a href="#">Penunjang</a>
                                </li>

                                <li class="breadcrumb-item active">
                                    Kunjungan Laboratorium
                                </li>

                            </ol>

                        </div>

                    </div>

                </div>

            </div>

            <section class="content">

                <div class="container-fluid">

                    <!-- Filter -->
                    <div class="card">

                        <div class="card-header bg-body shadow-0">

                            <form id="filter-form" class="form-inline" method="POST">

                                <label class="mr-2 font-weight-bold">
                                    Periode :
                                </label>

                                <input type="date" id="start_date" name="start_date" class="form-control mr-2"
                                    value="<?php echo $start_date; ?>">

                                <span class="mr-2">
                                    s/d
                                </span>

                                <input type="date" id="end_date" name="end_date" class="form-control mr-2"
                                    value="<?php echo $end_date; ?>">

                                <button type="submit" class="btn btn-info">

                                    Filter

                                </button>

                            </form>

                        </div>

                    </div>

                    <!-- Tabel -->
                    <div class="card">

                        <div class="card-header bg-info">

                            <h3 class="card-title text-white">
                                Kunjungan Pasien Per Pemeriksaan Laboratorium
                            </h3>

                        </div>

                        <div class="card-body">

                            <table class="table table-hover table-striped text-black-50" id="chuakss">

                                <thead>

                                    <tr class="text-center">

                                        <th>NO</th>
                                        <th>STATUS PASIEN</th>
                                        <th>NAMA PEMERIKSAAN</th>
                                        <th>JUMLAH PEMERIKSAAN</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php
                            $no = 1;
                            $grandTotal = 0;

                            while ($row = mysqli_fetch_assoc($queryDataTabel)) {

                                $grandTotal += $row['total_pemeriksaan'];
                            ?>

                                    <tr>

                                        <td>
                                            <?= $no++; ?>
                                        </td>

                                        <td class="text-center">
                                            <?= htmlspecialchars($row['status_lanjut']); ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars($row['nm_perawatan']); ?>
                                        </td>

                                        <td class="text-center">
                                            <?= number_format($row['total_pemeriksaan']); ?>
                                        </td>

                                    </tr>

                                    <?php } ?>

                                </tbody>

                                <tfoot>

                                    <tr>

                                        <th colspan="3" class="text-right">
                                            TOTAL KUNJUNGAN
                                        </th>

                                        <th class="text-center">
                                            <?= number_format($grandTotal); ?>
                                        </th>

                                    </tr>

                                </tfoot>

                            </table>

                        </div>

                    </div>

                </div>

            </section>

        </div>

        <aside class="control-sidebar control-sidebar-dark"></aside>

    </div>

    <?php include 'include/footer.php'; ?>

    <script>
    document.getElementById('filter-form').addEventListener('submit', function(e) {

        const start = document.getElementById('start_date').value;
        const end = document.getElementById('end_date').value;

        if (!start || !end) {
            e.preventDefault();
            alert('Harap isi tanggal terlebih dahulu');
            return;
        }

        if (start > end) {
            e.preventDefault();
            alert('Tanggal mulai tidak boleh lebih besar dari tanggal akhir');
        }

    });
    </script>
    <script>
    $(document).ready(function() {
        $('#chuakss').DataTable({
            dom: 'Bfrtip',
            buttons: [{
                    extend: 'excel',
                    text: 'Export ke Excel',
                    className: 'custom-button'
                },
                {
                    extend: 'pdf',
                    text: 'Export ke PDF',
                    className: 'custom-button',
                }
                // {
                //     extend: 'csv',
                //     text: 'Export ke csv',
                //     className: 'custom-button',
                // }
            ]
        });
    });
    </script>

</body>

</html>