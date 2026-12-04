<?php
header("content-type: application/json; charset=UTF-8");
require_once __DIR__ . '/../Modelo/Vendedor.php';
require_once __DIR__ . '/../Modelo/Cupon.php';
require_once __DIR__ . '/../Modelo/Chat.php';

try {
    $accion = $_GET['accion'] ?? '';
    $usuario = requerirRol(ROL_VENDEDOR);
    $vendedor = new vendedor($usuario['id']);
    $cupones = new cupon();

    switch ($accion) {
        case 'resumen':
            responder(200, true, '', $vendedor->resumen());

        case 'tienda':
            responder(200, true, '', $vendedor->datosTienda());

        case 'editarTienda':
            exigirPost();
            $vendedor->editarTienda(leerDatos(), $_FILES);
            responder(200, true, "Tienda actualizada.");
