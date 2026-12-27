<?php
require __DIR__ . '/includes/bootstrap.php';
if (!current_user()) redirect('login.php');
redirect(home_path());
