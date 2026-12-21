<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

redirect(current_admin() !== null ? 'admin.php' : 'login.php');
