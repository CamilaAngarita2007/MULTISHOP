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

        case 'tiendas':
            responder(200, true, '', $catalogo->tiendas((int)($_GET['categoria'] ?? 0), mb_substr(trim($_GET['q'] ?? ''), 0, 60)));

        case 'buscar':
            responder(200, true, '', $catalogo->listarProductos($_GET));

        case 'tienda':
            responder(200, true, '', $catalogo->tienda((int)($_GET['id'] ?? 0), $_GET));

        case 'producto':
            responder(200, true, '', $catalogo->producto((int)($_GET['id'] ?? 0), (int)($_GET['paginaResenas'] ?? 1), $sesion['id'] ?? null));

        default:
            throw new Exception("Acción no válida", 400);
    }
} catch (Throwable $e) {
    manejarError($e);
}