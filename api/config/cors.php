<?php

// Allow your frontend origin
header("Access-Control-Allow-Origin: http://localhost:5173");

// Allow methods
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");

// Allow headers
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Allow credentials (optional, keep if using auth)
header("Access-Control-Allow-Credentials: true");

// Handle preflight request (VERY IMPORTANT)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}