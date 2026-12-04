<?php
header("content-type: application/json; charset=UTF-8");
require_once __DIR__ . '/../Modelo/Usuario.php';

try {
    $accion = $_GET['accion'] ?? '';
    $cuenta = new usuario();

    switch ($accion) {
        // Quién tiene la sesión abierta (null si nadie) y sus contadores.
        case 'sesion':
            $actual = usuarioSesion();
            responder(200, true, '', $actual ? $cuenta->resumenSesion($actual['id']) : null);

        case 'registro':
            exigirPost();
            $datos = leerDatos();
            $campos = ['nombre', 'apellido', 'correo', 'telefono', 'direccion', 'contrasena', 'confirmacion'];
            foreach ($campos as $campo) {
                if (!isset($datos[$campo]) || trim($datos[$campo]) === '') {
                    throw new Exception("El campo '$campo' es obligatorio", 400);
                }
            }
            $datos['correo'] = mb_strtolower(texto($datos, 'correo', 150));
            if (!filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
                throw new Exception("El correo electrónico no es válido", 400);
            }
            if ($datos['contrasena'] !== $datos['confirmacion']) {
                throw new Exception("Las contraseñas no coinciden", 400);
            }
            validarContrasenaNueva($datos['contrasena']);
            if ($cuenta->buscarPorCorreo($datos['correo'])) {
                throw new Exception("Ya existe una cuenta registrada con este correo.", 409);
            }
            $datos['nombre'] = texto($datos, 'nombre', 100);
            $datos['apellido'] = texto($datos, 'apellido', 100);
            $datos['telefono'] = texto($datos, 'telefono', 20);
            $datos['direccion'] = texto($datos, 'direccion', 250);
            $cuenta->registrar($datos);
            $cuenta->iniciarSesion($datos['correo'], $datos['contrasena']);
            responder(201, true, "¡Bienvenido a MultiShop! Tu cuenta fue creada.");

        case 'login':
            exigirPost();
            $datos = leerDatos();
            $correo = mb_strtolower(texto($datos, 'correo', 150));
            $contrasena = (string)($datos['contrasena'] ?? '');
            if ($correo === '' || $contrasena === '') {
                throw new Exception("Escribe tu correo y tu contraseña.", 400);
            }
            $sesion = $cuenta->iniciarSesion($correo, $contrasena);
            responder(200, true, "Hola, {$sesion['nombre']}.", $sesion);

        case 'logout':
            $_SESSION = [];
            session_destroy();
            responder(200, true, "Cerraste sesión.");

        case 'perfil':
            $usuario = requerirRol();
            responder(200, true, '', $cuenta->perfil($usuario['id']));

        case 'actualizarPerfil':
            exigirPost();
            $usuario = requerirRol();
            $datos = leerDatos();
            $datos['nombre'] = texto($datos, 'nombre', 100);
            $datos['apellido'] = texto($datos, 'apellido', 100);
            if ($datos['nombre'] === '' || $datos['apellido'] === '') {
                throw new Exception("El nombre y el apellido son obligatorios.", 400);
            }
            $datos['telefono'] = texto($datos, 'telefono', 20);
            $datos['direccion'] = texto($datos, 'direccion', 250);
            $foto = guardarArchivo($_FILES['foto'] ?? null, 'perfiles');
            $cuenta->actualizarPerfil($usuario['id'], $datos, $foto);
            responder(200, true, "Perfil actualizado.");

        case 'cambiarContrasena':
            exigirPost();
            $usuario = requerirRol();
            $datos = leerDatos();
            if (($datos['nueva'] ?? '') !== ($datos['confirmacion'] ?? '')) {
                throw new Exception("La confirmación no coincide con la contraseña nueva.", 400);
            }
            $cuenta->cambiarContrasena($usuario['id'], (string)($datos['actual'] ?? ''), (string)($datos['nueva'] ?? ''));
            responder(200, true, "Contraseña actualizada correctamente.");
