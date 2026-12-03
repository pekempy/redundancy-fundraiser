<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/auth.php';

start_admin_session();
$_SESSION = [];
session_destroy();
header('Location: login.php');
