<?php
require_once 'config.php';
redirect(current_user($pdo) ? 'dashboard.php' : 'login.php');
