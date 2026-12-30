<?php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden'); }
session_start();
$_SESSION["user_id"] = 1;
$_SESSION["role"] = "admin";
$_POST["task_number"] = 1;
$_POST["topic_category"] = "Data";
$_POST["jumlah"] = 1;
include "ajax_generate_writing.php";
