<?php
header("content-type: application/json; charset=UTF-8");
require_once __DIR__ . '/../Modelo/Chat.php';

try {
    $accion = $_GET['accion'] ?? '';
    $usuario = requerirRol();
    $chat = new chat($usuario['id']);

    switch ($accion) {
        case 'contactos':
            responder(200, true, '', $chat->contactos());

        case 'conversacion':
            responder(200, true, '', $chat->conversacion((int)($_GET['con'] ?? 0)));

        case 'nuevos':
            responder(200, true, '', $chat->nuevos((int)($_GET['con'] ?? 0), (int)($_GET['desde'] ?? 0)));

        case 'enviar':
            exigirPost();
            $datos = leerDatos();
            $chat->enviar(entero($datos, 'idOtro'), (string)($datos['mensaje'] ?? ''));
            responder(201, true, "Mensaje enviado.");

        case 'reportar':
            exigirPost();
            $datos = leerDatos();
            responder(200, true, $chat->reportar(entero($datos, 'idOtro'), texto($datos, 'motivo', 300)));

        case 'bandeja':
            responder(200, true, '', $chat->bandeja());

        default:
            throw new Exception("Acción no válida", 400);
    }
} catch (Throwable $e) {
    manejarError($e);
}
