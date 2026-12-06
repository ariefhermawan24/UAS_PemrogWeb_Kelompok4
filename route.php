<?php

$requestedPage = $_GET['page'] ?? 'dashboard';
$role = $_SESSION['role'] ?? ($userRole ?? 'Sales');

$routes = [
    'dashboard' => [
        'file' => 'modules/dashboard.php',
        'title' => 'Dashboard',
        'icon' => 'fa-chart-line',
        'roles' => ['Admin', 'Sales'],
    ],
    'products' => [
        'file' => 'modules/products.php',
        'title' => 'Komoditas & Patokan',
        'icon' => 'fa-boxes-stacked',
        'roles' => ['Admin', 'Sales'],
    ],
    'contacts' => [
        'file' => 'modules/contacts.php',
        'title' => 'Mitra Supplier',
        'icon' => 'fa-handshake',
        'roles' => ['Admin', 'Sales'],
    ],
    'leads' => [
        'file' => 'modules/leads.php',
        'title' => 'Negosiasi Harga',
        'icon' => 'fa-tags',
        'roles' => ['Admin', 'Sales'],
    ],
    'followup' => [
        'file' => 'modules/followup.php',
        'title' => 'Riwayat Follow-up',
        'icon' => 'fa-comments',
        'roles' => ['Admin', 'Sales'],
    ],
    'target_tim' => [
        'file' => 'modules/target_tim.php',
        'title' => 'Target & Tim Sales',
        'icon' => 'fa-users-gear',
        'roles' => ['Admin'],
    ],
    'profile' => [
        'file' => 'modules/profile.php',
        'title' => 'Detail Akun',
        'icon' => 'fa-user',
        'roles' => ['Admin', 'Sales'],
    ],
    'change_password' => [
        'file' => 'modules/change_password.php',
        'title' => 'Ganti Password',
        'icon' => 'fa-key',
        'roles' => ['Admin', 'Sales'],
    ],
];

if (!isset($routes[$requestedPage]) || !in_array($role, $routes[$requestedPage]['roles'], true)) {
    $activePage = 'dashboard';
} else {
    $activePage = $requestedPage;
}

$activeRoute = $routes[$activePage];