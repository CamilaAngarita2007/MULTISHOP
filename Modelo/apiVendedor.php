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


                    case 'productos':
            responder(200, true, '', $vendedor->productos());

        case 'producto':
            responder(200, true, '', $vendedor->producto((int)($_GET['id'] ?? 0)));

        case 'guardarProducto':
            exigirPost();
            $id = $vendedor->guardarProducto(leerDatos(), $_FILES);
            responder(200, true, "Producto guardado.", ['idProducto' => $id]);

        case 'eliminarProducto':
            exigirPost();
            $vendedor->eliminarProducto(entero(leerDatos(), 'idProducto'));
            responder(200, true, "Producto eliminado.");

        case 'avisos':
            responder(200, true, '', $vendedor->avisos());

        case 'crearAviso':
            exigirPost();
            $datos = leerDatos();
            $vendedor->crearAviso(texto($datos, 'tipo', 20), texto($datos, 'texto', 1000), $_FILES['imagen'] ?? null);
            responder(201, true, "Aviso publicado.");

        case 'eliminarAviso':
            exigirPost();
            $vendedor->eliminarAviso(entero(leerDatos(), 'idAviso'));
            responder(200, true, "Aviso eliminado.");

        case 'pqrs':
            responder(200, true, '', $vendedor->pqrs());

        case 'responderPqrs':
            exigirPost();
            $datos = leerDatos();
            $vendedor->responderPqrs(entero($datos, 'idPqrs'), texto($datos, 'respuesta', 1000));
            responder(200, true, "Respuesta enviada al cliente.");

        case 'calificaciones':
            responder(200, true, '', $vendedor->calificaciones());
<<<<<<< HEAD

        case 'ventas':
            responder(200, true, '', $vendedor->ventas());

        case 'estadoEnvio':
            exigirPost();
            $datos = leerDatos();
            responder(200, true, $vendedor->cambiarEstadoEnvio(entero($datos, 'idVenta'), texto($datos, 'estado', 30)));

        case 'cancelarVenta':
            exigirPost();
            $datos = leerDatos();
            responder(200, true, $vendedor->cancelarVenta(entero($datos, 'idVenta'), texto($datos, 'motivo', 300)));
=======
>>>>>>> c6731e3daa64834ead433f7d93cb129798df638d
