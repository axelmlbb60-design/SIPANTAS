<?php
require_once __DIR__ . '/../config/db.php';

responseJson(true, 'SIPANTAS API aktif dan siap digunakan.', [
    'service' => 'SIPANTAS Backend API',
    'endpoint' => 'https://sipantas.tkj3a.my.id',
    'status' => 'online'
], 200);
