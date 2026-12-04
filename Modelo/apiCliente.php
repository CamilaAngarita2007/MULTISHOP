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
