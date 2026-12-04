<?php
header("content-type: application/json; charset=UTF-8");
require_once __DIR__ . '/../Modelo/Catalogo.php';

try {
    $accion = $_GET['accion'] ?? '';
    $sesion = usuarioSesion();
    $idCliente = $sesion && $sesion['rol'] === ROL_CLIENTE ? $sesion['id'] : null;
    $catalogo = new catalogo($idCliente);

    switch ($accion) {
        case 'inicio':
            responder(200, true, '', $catalogo->inicio());
