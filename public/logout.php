<?php
	require_once dirname(__DIR__) . '/includes/session_policy.php';
	app_session_start();
	session_destroy();

	header("Location: login.php");
?>