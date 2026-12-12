<?php
require_once "config.php";

responseJson(true, "Server SIPANTAS Aktif & Terhubung", [
    "status" => "online",
    "kelurahan" => "Kelurahan Laikang",
    "kecamatan" => "Kecamatan Biringkanaya",
    "kota" => "Kota Makassar",
    "server_time" => date('Y-m-d H:i:s'),
    "base_url" => getBaseUrl()
]);
