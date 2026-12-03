<?php
session_start();

$servername = "Ciannate\SQLEXPRESS";
$connectionoptions = [
    "Database" => "pickledin",
    "Uid" => "",
    "PWD" => ""
];

$connect = sqlsrv_connect($servername, $connectionoptions);
if ($connect == false) {
    die(print_r(sqlsrv_errors(), true));
}
?>