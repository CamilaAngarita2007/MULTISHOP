<?php
header("content-type: application/json; charset=UTF-8");
require_once __DIR__ . '/../Modelo/Admin.php';

try {
    $accion = $_GET['accion'] ?? '';
    $usuario = requerirRol(ROL_ADMIN);
    $admin = new admin($usuario['id']);

    switch ($accion) {
        case 'resumen':
            responder(200, true, '', $admin->resumen());

        case 'peticiones':
            responder(200, true, '', $admin->peticiones());

        case 'aprobarPeticion':
            exigirPost();
            $admin->aprobarPeticion(entero(leerDatos(), 'idPeticion'));
            responder(200, true, "Solicitud aprobada y tienda creada.");

        case 'rechazarPeticion':
            exigirPost();
            $admin->rechazarPeticion(entero(leerDatos(), 'idPeticion'));
            responder(200, true, "Solicitud rechazada.");

        case 'usuarios':
            responder(200, true, '', $admin->usuarios());

        case 'usuario':
            responder(200, true, '', $admin->detalleUsuario((int)($_GET['id'] ?? 0)));

        case 'bloquearUsuario':
            exigirPost();
            $datos = leerDatos();
            $admin->bloquearUsuario(entero($datos, 'idUsuario'), entero($datos, 'dias'), texto($datos, 'razon', 500));
            responder(200, true, "Usuario bloqueado.");

        case 'desbloquearUsuario':
            exigirPost();
            $admin->desbloquearUsuario(entero(leerDatos(), 'idUsuario'));
            responder(200, true, "Usuario desbloqueado.");

        case 'promoverAdmin':
            exigirPost();
            responder(200, true, $admin->cambiarAdmin(entero(leerDatos(), 'idUsuario'), true));

        case 'quitarAdmin':
            exigirPost();
            responder(200, true, $admin->cambiarAdmin(entero(leerDatos(), 'idUsuario'), false));

        case 'tiendas':
            responder(200, true, '', $admin->tiendas());

        case 'tienda':
            responder(200, true, '', $admin->detalleTienda((int)($_GET['id'] ?? 0)));

        case 'alternarTienda':
            exigirPost();
            responder(200, true, $admin->alternarBloqueoTienda(entero(leerDatos(), 'idTienda')));

        case 'pqrs':
            responder(200, true, '', $admin->pqrsApp());

        case 'responderPqrs':
            exigirPost();
            $datos = leerDatos();
            $admin->responderPqrs(entero($datos, 'idPqrs'), texto($datos, 'respuesta', 1000));
            responder(200, true, "Respuesta enviada.");

        case 'logs':
            responder(200, true, '', $admin->logs());

        default:
            throw new Exception("Acción no válida", 400);
    }
} catch (Throwable $e) {
    manejarError($e);
}
