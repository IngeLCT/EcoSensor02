<?php
header('Cache-Control: no-store');
sleep(4);
$_GET = ['caso' => 'lenta'];
require __DIR__ . '/index.php';
