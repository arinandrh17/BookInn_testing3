<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) audit('logout', 'User', current_user()['staff_no'], 'Signed out');
logout_user();
session_start();
flash('success', 'You have been signed out.');
redirect('login.php');
