<?php

/*
 * Every endpoint loads this file first, so it also carries the timezone.
 * Without it PHP falls back to php.ini, which was set to Europe/Berlin on
 * this machine -- an hour ahead of local time -- so "is this appointment
 * in the future?" compared against the wrong clock.
 */
date_default_timezone_set('Africa/Lagos');

header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}