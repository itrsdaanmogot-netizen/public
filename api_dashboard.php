<?php
session_start();
include 'config/db_login.php';
include 'config/db_data.php';

$filter_bulan = isset($_GET['filter_month']) ? $_GET['filter_month'] : date('Y-m');
// ... (logika query sama seperti sebelumnya)

$response = [
  'total_pemasukan' => $total_pemasukan,
  'jumlahPasien' => $jumlahPasien,
  'pasienBaru' => $pasienBaru,
  'pasienLama' => $pasienLama,
  'data_poliklinik' => $data_poliklinik
];

header('Content-Type: application/json');
echo json_encode($response);
?>