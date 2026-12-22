<?php
declare(strict_types=1);
header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: no-store');
header('Service-Worker-Allowed: /');
readfile(__DIR__ . '/qcat/sw-retire.js');

