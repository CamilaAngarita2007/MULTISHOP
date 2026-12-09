<?php
header("content-type: application/json; charset=UTF-8");
require_once __DIR__ . '/../Modelo/Cliente.php';

try {
    $accion = $_GET['accion'] ?? '';
    $usuario = requerirRol(ROL_CLIENTE);
    $cliente = new cliente($usuario['id']);

    switch ($accion) {
        case 'favoritos':
            responder(200, true, '', $cliente->favoritos());

        case 'alternarFavorito':
            exigirPost();
            $agregado = $cliente->alternarFavorito(entero(leerDatos(), 'idProducto'));
            responder(200, true, $agregado ? "Agregado a tus favoritos." : "Quitado de tus favoritos.", ['favorito' => $agregado]);
     
        case 'guardarResena':
            exigirPost();
            $datos = leerDatos();
            $cliente->guardarResena(entero($datos, 'idProducto'), entero($datos, 'puntuacion'), texto($datos, 'comentario', 600));
            responder(200, true, "¡Gracias por tu opinión!");

        case 'eliminarResena':
            exigirPost();
            $cliente->eliminarResena(entero(leerDatos(), 'idProducto'));
            responder(200, true, "Tu opinión fue eliminada.");

        case 'calificarTienda':
            exigirPost();
            $datos = leerDatos();
            $cliente->calificarTienda(entero($datos, 'idTienda'), entero($datos, 'puntuacion'), texto($datos, 'comentario', 600));
            responder(200, true, "¡Gracias por tu calificación!");

        case 'eliminarCalificacion':
            exigirPost();
            $cliente->eliminarCalificacion(entero(leerDatos(), 'idTienda'));
            responder(200, true, "Tu calificación fue eliminada.");

        case 'pqrs':
            responder(200, true, '', ['pqrs' => $cliente->pqrs(), 'tiendas' => $cliente->tiendasParaPqrs()]);

        case 'crearPqrs':
            exigirPost();
            $datos = leerDatos();
            $cliente->crearPqrs(entero($datos, 'idTienda'), texto($datos, 'tipo', 20), texto($datos, 'descripcion', 1000));
            responder(201, true, "Tu PQRS fue enviada.");

        default:
            throw new Exception("Acción no válida", 400);
    }
} catch (Throwable $e) {
    manejarError($e);
}