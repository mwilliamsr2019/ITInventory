<?php
require_once __DIR__ . '/includes/session.php';
require_once 'classes/User.php';

// Logout the user
User::logout();

// Redirect to login page
header('Location: login.php');
exit();
?>